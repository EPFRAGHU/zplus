<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\AttendanceSheet;
use App\Models\Client;
use App\Models\GemContract;
use App\Models\Project;
use App\Services\Attendance\AttendanceCodes;
use App\Services\Attendance\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class AttendanceController extends Controller
{
    public function __construct(private readonly AttendanceService $attendance) {}

    public function index(Request $request): View
    {
        $month = $this->month($request->input('month'));
        $sheets = AttendanceSheet::query()->where('month', $month->toDateString())->withCount('entries')->with('invoice')->get()->keyBy('project_id');
        $agencyId = $request->integer('agency') ?: null;
        $clientId = $request->integer('client') ?: null;
        $projects = Project::query()->with('contract.agency', 'contract.client')
            ->withCount(['employees' => fn ($q) => $q->whereIn('employees.status', ['active', 'notice'])])
            ->with(['employees' => fn ($q) => $q->whereIn('employees.status', ['active', 'notice'])->orderBy('employees.name')])   // names behind the staff count (22 Nov 2026)
            ->when($agencyId, fn ($q) => $q->whereHas('contract', fn ($c) => $c->where('agency_id', $agencyId)))
            ->when($clientId, fn ($q) => $q->whereHas('contract', fn ($c) => $c->where('client_id', $clientId)))
            ->when($request->integer('contract'), fn ($q, $id) => $q->where('gem_contract_id', $id))
            ->when($request->integer('project'), fn ($q, $id) => $q->whereKey($id))
            ->when(($extraIds = \App\Support\Filters\ExtraFilters::projectIds($request)) !== null, fn ($q) => $q->whereKey($extraIds))   // PI / post (21 Dec 2026)
            ->get()
            ->sortBy(fn ($p) => $p->contract->agency->name.'|'.$p->contract->client->name.'|'.$p->name)->values();

        // Tabs in the Work Orders style (owner, 23 Nov 2026): where each project's sheet stands this month.
        $state = fn ($p) => self::sheetState($sheets[$p->id] ?? null);
        $counts = ['all' => $projects->count()] + collect(['not_started', 'draft', 'submitted', 'locked'])
            ->mapWithKeys(fn ($t) => [$t => $projects->filter(fn ($p) => $state($p) === $t)->count()])->all();
        $listed = $sheets->only($projects->pluck('id')->all());
        $figures = ['projects' => $projects->count(), 'staff' => $projects->sum(fn ($p) => $sheets[$p->id]?->entries_count ?? $p->employees_count),
            'locked' => $listed->where('status', 'locked')->count(), 'billed' => $listed->filter(fn ($sh) => $sh->invoice)->count()];
        $tab = array_key_exists((string) $request->input('tab'), $counts) ? $request->input('tab') : 'all';
        $shown = $tab === 'all' ? $projects : $projects->filter(fn ($p) => $state($p) === $tab)->values();

        return view('attendance.index', [
            'month' => $month, 'sheets' => $sheets, 'projects' => $projects, 'shown' => $shown,
            'counts' => $counts, 'tab' => $tab, 'figures' => $figures, 'workingAgency' => \App\Support\Agency\AgencyContext::agency(),
            'agencies' => Agency::query()->orderBy('name')->get(),
            'clients' => Client::query()->with('agency')->orderBy('name')->get(),
            'agencyId' => $agencyId, 'clientId' => $clientId,
            'contracts' => GemContract::query()->with('client:id,name,short_code')->orderBy('bid_no')->orderBy('contract_no')->get(['id', 'agency_id', 'client_id', 'bid_no', 'contract_no']),
            'allProjects' => Project::query()->with('contract:id,agency_id,client_id')->orderBy('name')->get(['id', 'gem_contract_id', 'name', 'pi_name']),
        ]);
    }

    /** Where a project's sheet stands for the month: not_started, draft, submitted (by the PI) or locked (billed counts as locked). */
    public static function sheetState(?AttendanceSheet $sheet): string
    {
        return match (true) {
            ! $sheet => 'not_started',
            $sheet->isLocked() || (bool) $sheet->invoice => 'locked',
            $sheet->isSubmitted() => 'submitted',
            default => 'draft',
        };
    }

    public function open(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'project_id' => ['required', new \App\Rules\ExistsInMyAgency(\App\Models\Project::class)],
            'month' => ['required', 'date_format:Y-m'],
            'holidays' => ['nullable', 'regex:/^\s*\d{1,2}(\s*,\s*\d{1,2})*\s*$/'],
        ], ['holidays.regex' => 'List holiday dates as numbers separated by commas, e.g. 2, 19, 20.']);
        $holidays = array_values(array_filter(array_map('intval', explode(',', (string) ($data['holidays'] ?? '')))));
        $sheet = $this->attendance->open(Project::query()->findOrFail($data['project_id']), $this->month($data['month']), $holidays);

        return redirect()->route('attendance.show', $sheet);
    }

    public function show(AttendanceSheet $sheet): View
    {
        $sheet->load('entries.employee.post', 'entries.employee.leaves', 'project.contract.agency', 'project.contract.client', 'invoice', 'submitter', 'changes.user');

        return view('attendance.show', ['sheet' => $sheet, 'codes' => AttendanceCodes::LABELS]);
    }

    public function update(Request $request, AttendanceSheet $sheet): RedirectResponse
    {
        $data = $request->validate([
            'codes' => ['required', 'array'],
            'codes.*' => ['array'],
            'codes.*.*' => ['required', 'string', 'in:'.implode(',', array_keys(AttendanceCodes::LABELS))],
            'exit' => ['nullable', 'array'], 'exit.*' => ['nullable', 'date'],
            'ot' => ['nullable', 'array'], 'ot.*' => ['nullable', 'numeric', 'min:0', 'max:744'],
            'oth' => ['nullable', 'array'], 'oth.*' => ['array'], 'oth.*.*' => ['nullable', 'numeric', 'min:0', 'max:24'],
        ]);

        $changed = 0;
        $response = $this->attempt(function () use ($sheet, $data, $request, &$changed) {
            \Illuminate\Support\Facades\DB::transaction(function () use ($sheet, $data, $request, &$changed) {
                $this->attendance->setExits($sheet, $data['exit'] ?? []);
                $changed = $this->attendance->save($sheet, $data['codes'], $request->user());
                $this->saveDayOvertime($sheet, $data['oth'] ?? [], $request->user());
                $this->saveOvertime($sheet, $data['ot'] ?? [], $request->user());
            });
        }, 'Attendance saved.');

        return $changed ? $response->with('status', "Attendance saved. {$changed} ".\Illuminate\Support\Str::plural('change', $changed).' recorded as made by the agency after the PI submitted.') : $response;
    }

    /**
     * Overtime hours typed under each day's mark (owner, 21 Dec 2026; Z Plus security guard / sweeper / labourer). Kept per
     * day on the attendance entry; the month's total becomes the extra hours paid and billed when the work order has Pay
     * rules (at its ₹ an hour; nothing is paid until that rate is entered).
     *
     * @param  array<int|string, array<int|string, mixed>>  $byEntry  entry id => [day => hours]
     */
    private function saveDayOvertime(AttendanceSheet $sheet, array $byEntry, $user): void
    {
        if ($byEntry === []) {
            return;
        }
        $sheet->loadMissing('project.contract.agency', 'project.contract.wageRule', 'entries.employee.post', 'invoice');
        if (! $sheet->project->contract->agency?->isZplus()) {
            return;
        }
        $rule = $sheet->project->contract->wageRule;
        if ($rule && $sheet->invoice?->status === 'paid') {
            throw new RuntimeException('The bill of this month is paid; overtime can no longer be changed.');
        }
        $days = $sheet->month->daysInMonth;
        // fresh: the codes as just saved
        foreach ($sheet->entries()->with('employee.post')->whereIn('id', array_map('intval', array_keys($byEntry)))->get() as $entry) {
            if (! $entry->employee?->post?->allowsOvertime()) {
                continue;   // only security guard / sweeper / labourer rows
            }
            $hours = [];
            foreach ((array) $byEntry[$entry->id] as $d => $h) {
                $d = (int) $d;
                $v = round((float) ($h ?? 0), 2);
                if ($d >= 1 && $d <= $days && $v > 0) {
                    // overtime only on a day worked (owner, 21 Dec 2026): not on Sunday, holiday, leave, absent, OFF …
                    $code = strtoupper((string) ($entry->codes[$d] ?? $entry->codes[(string) $d] ?? 'A'));
                    if (! \App\Services\Attendance\AttendanceCodes::allowsOvertime($code)) {
                        throw new RuntimeException("{$entry->employee->name}, day {$d} ({$code}): overtime can be entered only on a day worked (P, 1, 2, 3 or HD). Remove the hours or change the code.");
                    }
                    $hours[$d] = $v;
                }
            }
            ksort($hours);
            if ($hours != (array) ($entry->ot_hours ?? [])) {
                $entry->update(['ot_hours' => $hours ?: null]);
            }
            if ($rule) {
                $total = number_format(array_sum($hours), 2, '.', '');
                $row = \App\Models\WageExtra::query()->firstOrNew(['attendance_sheet_id' => $sheet->id, 'employee_id' => $entry->employee_id]);
                if (($row->exists && (string) $row->extra_hours !== $total) || (! $row->exists && (float) $total > 0)) {
                    $row->fill(['agency_id' => $sheet->project->contract->agency_id, 'extra_hours' => $total, 'recovery' => $row->recovery ?? 0, 'updated_by' => $user?->id])->save();
                }
            }
        }
    }

    /**
     * Overtime hours typed in the attendance grid (Z Plus guard / housekeeping under a pay rule with a ₹ an hour or double
     * rate; owner, 20 Dec 2026). Stored as the month's extra hours, the same as the extras page: paid and billed.
     */
    private function saveOvertime(AttendanceSheet $sheet, array $ot, $user): void
    {
        if ($ot === []) {
            return;
        }
        $sheet->loadMissing('project.contract.wageRule', 'entries.employee.post', 'invoice');
        $rule = $sheet->project->contract->wageRule;
        if (! $rule || ! ($rule->extra_hour_rate !== null || $rule->extra_hour_mode === 'double')) {
            return;
        }
        if ($sheet->invoice?->status === 'paid') {
            throw new RuntimeException('The sub-bill of this month is paid; overtime can no longer be changed.');
        }
        $staff = $sheet->entries->keyBy('employee_id');
        foreach ($ot as $employeeId => $hours) {
            $entry = $staff->get((int) $employeeId);
            if (! $entry || ! \App\Services\Masters\SameAccount::allowedOn($entry->employee->post ?? new \App\Models\Post)) {
                continue;   // only staff of this month, on guard / housekeeping posts
            }
            $row = \App\Models\WageExtra::query()->firstOrNew(['attendance_sheet_id' => $sheet->id, 'employee_id' => (int) $employeeId]);
            $value = number_format((float) ($hours ?? 0), 2, '.', '');
            if ((float) $value === 0.0 && ! $row->exists) {
                continue;
            }
            if (! $row->exists || (string) $row->extra_hours !== $value) {
                $row->fill(['agency_id' => $sheet->project->contract->agency_id, 'extra_hours' => $value, 'recovery' => $row->recovery ?? 0, 'updated_by' => $user?->id])->save();
            }
        }
    }

    public function lock(Request $request, AttendanceSheet $sheet): RedirectResponse
    {
        $request->validate(['certificate' => [$sheet->certificate_path ? 'nullable' : 'required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240']],
            ['certificate.required' => 'Upload the certificate signed by the PI before locking the month.']);
        $path = $request->file('certificate')?->store("certificates/{$sheet->month->format('Y-m')}", 'local');
        try {
            $this->attendance->lock($sheet, $request->user(), $path);
        } catch (RuntimeException $e) {
            return back()->withErrors(['attendance' => $e->getMessage()]);
        }

        // From October 2026 (maker–checker): the locked month goes to the owner; the sub-bill is made when approved.
        $approvals = app(\App\Services\Approvals\Approvals::class);
        if (\App\Services\Approvals\Approvals::applies($sheet->month)) {
            try {
                $approvals->send('attendance', $sheet->fresh(), $request->user());
            } catch (RuntimeException $e) {
                return back()->with('status', 'Month locked.')->withErrors(['attendance' => $e->getMessage()]);
            }

            return redirect()->route('attendance.show', $sheet)->with('status', 'Month locked and sent to the owner for approval. The sub-bill is made once it is approved.');
        }

        // Before October 2026: the sub-bill for this project and month is made straight away (as a draft for Accounts).
        try {
            $invoice = app(\App\Services\Billing\InvoiceGenerator::class)->generate($sheet->fresh(), $request->user());
        } catch (\Throwable $e) {
            report($e);

            return back()->with('status', 'Month locked.')->withErrors(['attendance' => 'The sub-bill could not be made automatically: '.$e->getMessage().' Make it from the Sub-bills page.']);
        }

        return redirect()->route('invoices.show', $invoice)->with('status', "Month locked. Sub-bill {$invoice->invoice_no} made as a draft.");
    }

    /** Admin / Accounts (owner, 7 Dec 2026): opens a locked month for correction, with remarks; an unpaid sub-bill is removed. */
    public function unlock(Request $request, AttendanceSheet $sheet): RedirectResponse
    {
        Gate::authorize('unlock-attendance');
        $data = $request->validate(['remarks' => ['required', 'string', 'min:5', 'max:500']],
            ['remarks.required' => 'Write why the month is unlocked.', 'remarks.min' => 'Write why the month is unlocked.']);
        $sheet->load('project');
        $label = $sheet->project->name.' ('.$sheet->project->code.') '.$sheet->month->format('F Y');
        try {
            $summary = $this->attendance->unlock($sheet);
        } catch (RuntimeException $e) {
            return back()->withErrors(['attendance' => $e->getMessage()]);
        }
        \App\Support\Activity\Activity::log('status', $sheet, ['status' => ['locked', 'draft']], "Month unlocked: {$label}. Remarks: ".trim($data['remarks']).($summary ? " {$summary}" : ''), section: 'Attendance', label: $label);

        return back()->with('status', 'Month unlocked for correction.'.($summary ? " {$summary}" : ''));
    }

    /** Admin: deletes this project's month (sub-bill unless paid, attendance, corrections, scans) so it can be started afresh. */
    public function reset(Request $request, AttendanceSheet $sheet): RedirectResponse
    {
        Gate::authorize('reset-month');
        $request->validate(['confirm' => ['required', 'in:RESET'], 'reason' => [$request->user()->isSuperAdmin() ? 'nullable' : 'required', 'string', 'min:5', 'max:300']],
            ['confirm.required' => 'Type RESET to confirm.', 'confirm.in' => 'Type RESET (in capitals) to confirm.', 'reason.required' => 'Write why the month is reset.', 'reason.min' => 'Write why the month is reset.']);
        $sheet->load('project');
        $label = $sheet->project->name.' ('.$sheet->project->code.') '.$sheet->month->format('F Y');
        $month = $sheet->month->format('Y-m');
        try {
            $summary = $this->attendance->reset($sheet);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['reset' => $e->getMessage()]);
        }
        $why = trim((string) $request->input('reason'));
        \App\Support\Activity\Activity::log('deleted', null, [], "Month reset: {$label}. {$summary}".($why !== '' ? " Reason: {$why}" : ''), section: 'Attendance', label: $label);

        return redirect()->route('attendance.index', ['month' => $month])->with('status', "{$label} reset. {$summary} You can start the month again.");
    }

    /** Salary payout (bank transfer) sheet for a locked month: earned salary, employee EPF and ESIC, net pay and bank details. */
    public function payouts(AttendanceSheet $sheet, \App\Services\Payroll\SalaryPayoutSheet $payouts): Response
    {
        Gate::authorize('view-bank-details');
        abort_unless($sheet->isLocked(), 422, 'Lock the month before making the salary payout sheet.');
        $this->assertPayoutApproved($sheet);
        $sheet->load('entries.employee.post', 'project.contract.client', 'project.contract.agency');

        return \App\Support\Documents\Document::respond('pdf.salary-payouts', ['sheet' => $sheet, 'lines' => $payouts->lines($sheet), 'agency' => $sheet->project->contract->agency], "salary-payouts-".\App\Support\Codes::fileSafe($sheet->project->code)."-{$sheet->month->format('Y-m')}.pdf", 'landscape');
    }

    /**
     * Forwarding letter to the agency's bank for the month's salaries of one project: every employee, SBI accounts
     * (Emp ID, name, amount) and other banks by NEFT (account no., IFSC, amount). Net pay as on the salary payout sheet.
     */
    public function bankLetter(AttendanceSheet $sheet, \App\Services\Payroll\BankLetter $letters): Response
    {
        Gate::authorize('view-bank-details');
        abort_unless($sheet->isLocked(), 422, 'Lock the month before making the bank letter.');
        $this->assertPayoutApproved($sheet);
        $sheet->load('entries.employee.post', 'project.contract.client', 'project.contract.agency');
        $data = $letters->build($sheet->project->contract->agency, $sheet->month, collect([$sheet]), $sheet->project->code);

        return \App\Support\Documents\Document::respond('pdf.bank-letter', $data, 'bank-letter-'.\App\Support\Codes::fileSafe($sheet->project->code).'-'.$sheet->month->format('Y-m').'.pdf');
    }

    /** From October 2026 the month's salary payout must be approved by the owner (who may always look at it to approve). */
    private function assertPayoutApproved(AttendanceSheet $sheet): void
    {
        abort_unless(\App\Services\Approvals\Approvals::canApprove(auth()->user()) || app(\App\Services\Approvals\Approvals::class)->payoutClearedFor($sheet), 403,
            'The salary payout for this month is not approved by the owner yet. Send it for approval from the Bank Letter page.');
    }

    /** Printable "Monthly Attendance and Working Certificate" for the PI to sign. */
    public function certificate(AttendanceSheet $sheet): Response
    {
        $sheet->load('entries.employee.post', 'project.contract.client', 'project.contract.agency');
        $showBank = Gate::allows('view-bank-details');

        return \App\Support\Documents\Document::respond('pdf.attendance-certificate', compact('sheet', 'showBank'), "attendance-".\App\Support\Codes::fileSafe($sheet->project->code)."-{$sheet->month->format('Y-m')}.pdf", 'landscape');
    }

    /** The certificate exactly as the PI submitted it. */
    public function submittedPdf(AttendanceSheet $sheet): Response
    {
        abort_unless($sheet->submitted_pdf_path && Storage::disk('local')->exists($sheet->submitted_pdf_path), 404);

        return Storage::disk('local')->response($sheet->submitted_pdf_path, "attendance-".\App\Support\Codes::fileSafe($sheet->project->code)."-{$sheet->month->format('Y-m')}-as-submitted.pdf");
    }

    public function scan(AttendanceSheet $sheet): Response
    {
        abort_unless($sheet->certificate_path && Storage::disk('local')->exists($sheet->certificate_path), 404);

        return Storage::disk('local')->response($sheet->certificate_path);
    }

    private function month(?string $value): CarbonImmutable
    {
        return $value ? CarbonImmutable::createFromFormat('!Y-m', substr($value, 0, 7))->startOfMonth()   // '!': day 1, not today's day (on the 31st 'Y-m' of November rolled into December)
            : \App\Support\WorkingMonth::current();
    }

    private function attempt(callable $action, string $done): RedirectResponse
    {
        try {
            $action();
        } catch (RuntimeException $e) {
            return back()->withErrors(['attendance' => $e->getMessage()]);
        }

        return back()->with('status', $done);
    }
}
