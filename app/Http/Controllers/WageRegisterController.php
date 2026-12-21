<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\AttendanceSheet;
use App\Models\GemContract;
use App\Models\Project;
use App\Services\Reports\WageRegister;
use App\Support\Activity\Activity;
use App\Support\Agency\AgencyContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Register of Wages, Form X (owner, 9 Dec 2026): agency + month + work order / project, page, PDF / Word (one page per
 * work order, landscape) and Excel. Locked months only; read only. Full bank account numbers only for logins that may
 * see bank details (Admin / Accounts), as on the payout sheet; others see ••••last4.
 */
class WageRegisterController extends Controller
{
    public function show(Request $request, WageRegister $register): View
    {
        Gate::authorize('billing');
        $f = $this->filters($request);
        $data = $f['agency'] ? $register->build($f['agency'], $f['month'], $f['contract']?->id, $f['project']?->id, $f['client']?->id, \App\Services\Masters\EmployeeFilters::ids($request)) : null;

        return view('reports.wage-register', $f + ['data' => $data]);
    }

    public function pdf(Request $request, WageRegister $register): Response
    {
        Gate::authorize('billing');
        [$f, $data] = $this->data($request, $register, 'PDF');

        return \App\Support\Documents\Document::respond('pdf.wage-register', $f + ['data' => $data, 'fullAccounts' => Gate::allows('view-bank-details')],
            $this->fileName($f).'.pdf', 'landscape');
    }

    /**
     * Wage slips, Form VIII-C (Rule 156), Section 50(3) Code on Wages 2019 (owner, 14 Dec 2026): one per employee, two to
     * an A4 page, for the agency and month (or a work order / project), as soon as the attendance is approved (the bank
     * letter data is ready). Once the salary is marked paid each slip carries the payment date and references; before,
     * it is dated today and says the salary is not yet marked paid. Same figures as the register, payout sheet and bank letter.
     */
    public function slips(Request $request, WageRegister $register): Response|\Illuminate\Http\RedirectResponse
    {
        Gate::authorize('billing');
        $f = $this->filters($request);
        abort_unless($f['agency'], 404);
        // One employee's slip (owner, 14 Dec 2026): from the employee page / Employee Management / Register of wages.
        $employee = $request->integer('employee') ? \App\Models\Employee::query()->findOrFail($request->integer('employee')) : null;
        abort_if($employee && (int) $employee->agency_id !== (int) $f['agency']->id, 404);
        [$f, $data] = $this->data($request, $register, $employee ? 'wage slip of '.$employee->emp_code : 'wage slips PDF');
        $full = Gate::allows('view-bank-details');
        $slips = [];
        $batches = [];
        foreach ($data['groups'] as $g) {
            foreach ($g['projects'] as $p) {
                // Paid projects carry their batch (date and references); before the salary is locked the slip says so (owner, 14 Dec 2026).
                $batch = $batches[$p['project']->id] ??= (\App\Services\Payroll\SalaryLock::batchFor($p['project']->id, $f['month']) ?? false);
                foreach ($p['rows'] as $r) {
                    $e = $r['employee'];
                    if ($employee && (int) $e->id !== (int) $employee->id) {
                        continue;
                    }
                    $daily = $g['contract']->isDaily() || $e->post?->man_day_rate;
                    $slips[] = $r + ['contract' => $g['contract'], 'project' => $p['project'], 'per' => $daily ? 'day' : 'month', 'batch' => $batch && $batch->isPaid() ? $batch : null,
                        'account' => $e->account_number ? ($full ? $e->account_number : '••••'.substr((string) $e->account_number, -4)) : '—'];
                }
            }
        }
        if ($employee && $slips === []) {
            return back()->withErrors(['salary_paid' => "No approved attendance for {$employee->emp_code} {$employee->name} in {$f['month']->format('F Y')}."]);
        }

        return \App\Support\Documents\Document::respond('pdf.wage-slips', $f + ['slips' => $slips],
            $employee ? 'wage-slip-'.preg_replace('/[^A-Za-z0-9-]+/', '-', $employee->emp_code).'-'.$f['month']->format('Y-m').'.pdf'
                : str_replace('register-of-wages', 'wage-slips', $this->fileName($f)).'.pdf');
    }

    public function excel(Request $request, WageRegister $register): StreamedResponse
    {
        Gate::authorize('billing');
        [$f, $data] = $this->data($request, $register, 'Excel');
        $full = Gate::allows('view-bank-details');

        $book = new Spreadsheet;
        $ws = $book->getActiveSheet()->setTitle('Wages '.$f['month']->format('M Y'));
        $text = fn (int $c, int $r, $v) => $ws->setCellValueExplicit([$c, $r], (string) $v, DataType::TYPE_STRING);   // never a formula
        $text(1, 1, 'REGISTER OF WAGES (Form X, Rule 26(1) of the Central Minimum Wages Rules 1950)');
        $text(1, 2, 'Name of Establishment: '.$f['agency']->name.' · Wages for the month of '.$f['month']->format('F-Y'));
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $head = ['Sl', 'Contract no.', 'Project', 'Emp ID', 'Name of the employee', 'Designation', 'Minimum rate', 'Rate paid (basic)', 'D.A.', 'Attendance (days)',
            'Extra hours worked', 'Extra hours wages', 'Bonus', 'Allowance', 'Gross wages payable', 'Employee EPF', 'ESIC', 'Other deduction (TDS)', 'Recovery', 'Total deduction', 'Net wages paid',
            'A/c number', 'Bank', 'Remarks'];
        foreach ($head as $i => $h) {
            $text($i + 1, 4, $h);
        }
        $last = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($head));
        $ws->getStyle("A4:{$last}4")->getFont()->setBold(true);
        $ws->getStyle("A4:{$last}4")->getFill()->setFillType('solid')->getStartColor()->setRGB('DCE6F5');
        $money = fn (int $c, int $r, int $paise) => $ws->setCellValueExplicit([$c, $r], $paise / 100, DataType::TYPE_NUMERIC);
        $r = 5;
        $sl = 0;
        foreach ($data['groups'] as $g) {
            foreach ($g['projects'] as $p) {
                foreach ($p['rows'] as $row) {
                    $e = $row['employee'];
                    $ws->setCellValue([1, $r], ++$sl);
                    $text(2, $r, $g['contract']->contract_no);
                    $text(3, $r, $p['project']->code);
                    $text(4, $r, $e->emp_code);
                    $text(5, $r, $e->name);
                    $text(6, $r, $row['post']);
                    $ws->setCellValueExplicit([7, $r], (float) $row['min_rate'], DataType::TYPE_NUMERIC);
                    $money(8, $r, $row['basic']);
                    $money(9, $r, $row['da']);
                    $ws->setCellValue([10, $r], (float) $row['days']);
                    $ws->setCellValue([11, $r], (float) $row['ot_units']);
                    foreach (['overtime', 'bonus', 'allowance', 'gross', 'epf', 'esic', 'other', 'recovery', 'deductions', 'net'] as $i => $k) {
                        $money(12 + $i, $r, $row[$k]);
                    }
                    $text(22, $r, $full ? (string) $e->account_number : (string) $e->maskedAccount());
                    $text(23, $r, (string) $e->bank_name);
                    $text(24, $r, $row['recovery'] ? 'Recovery: '.$row['recovery_reason'] : '');
                    $r++;
                }
            }
        }
        $text(5, $r, 'Total ('.$data['people'].' employees)');
        $money(8, $r, $data['total']['basic']);
        $ws->setCellValue([10, $r], $data['total']['days']);
        foreach (['overtime', 'bonus', 'allowance', 'gross', 'epf', 'esic', 'other', 'recovery', 'deductions', 'net'] as $i => $k) {
            $money(12 + $i, $r, $data['total'][$k]);
        }
        $ws->getStyle("A{$r}:{$last}{$r}")->getFont()->setBold(true);
        $ws->getStyle("G5:I{$r}")->getNumberFormat()->setFormatCode('#,##0.00');
        $ws->getStyle("L5:U{$r}")->getNumberFormat()->setFormatCode('#,##0.00');
        foreach (range(1, count($head)) as $i) {
            $ws->getColumnDimensionByColumn($i)->setAutoSize(true);
        }

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, $this->fileName($f).'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** @return array{0: array, 1: array} */
    private function data(Request $request, WageRegister $register, string $format): array
    {
        $f = $this->filters($request);
        abort_unless($f['agency'], 404);
        $data = $register->build($f['agency'], $f['month'], $f['contract']?->id, $f['project']?->id, $f['client']?->id, \App\Services\Masters\EmployeeFilters::ids($request));
        abort_if($data['people'] === 0, 404, 'No locked attendance for this choice.');
        Activity::log('downloaded', $f['contract'] ?? $f['client'] ?? $f['agency'], [], 'Register of wages '.$f['month']->format('F Y').' ('.$format.')', section: 'Payroll',
            label: ($f['contract']?->contract_no ?? $f['agency']->code).' '.$f['month']->format('M Y'));

        return [$f, $data];
    }

    /** Agency (working company), month (default the working month), work order and project of that agency. */
    private function filters(Request $request): array
    {
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->input('month'))
            ? CarbonImmutable::createFromFormat('!Y-m', $request->input('month'))->startOfMonth()
            : \App\Support\WorkingMonth::current();
        $agencies = Agency::query()->orderBy('name')->get();
        // From the Client desk only the client is sent: the register is then that client's agency
        $clientAgency = $request->integer('client') ? \App\Models\Client::query()->whereKey($request->integer('client'))->value('agency_id') : null;
        $agencyId = AgencyContext::id() ?? ($request->integer('agency') ?: ($clientAgency ?: $agencies->first()?->id));
        $agency = $agencyId ? $agencies->firstWhere('id', $agencyId) ?? abort(404) : null;
        $contract = $request->integer('contract') ? GemContract::query()->where('agency_id', $agency?->id)->findOrFail($request->integer('contract')) : null;
        // A client (Client desk): every work order of that client; a work order chosen as well narrows it further
        $client = $request->integer('client') ? \App\Models\Client::query()->where('agency_id', $agency?->id)->findOrFail($request->integer('client')) : null;
        if ($client && $contract && $contract->client_id !== $client->id) {
            $contract = null;   // another client chosen in the filters: its work orders apply (owner, 21 Dec 2026)
        }
        $project = $contract && $request->integer('project') ? Project::query()->where('gem_contract_id', $contract->id)->findOrFail($request->integer('project')) : null;

        $locked = AttendanceSheet::query()->where('status', 'locked')->where('month', $month->toDateString())->select('project_id');
        $contracts = $agency ? GemContract::query()->with('client:id,name')->where('agency_id', $agency->id)->when($client, fn ($q) => $q->where('client_id', $client->id))->whereHas('projects', fn ($q) => $q->whereIn('id', $locked))->orderBy('contract_no')->get() : collect();
        $projects = $contract ? Project::query()->where('gem_contract_id', $contract->id)->whereIn('id', $locked)->orderBy('code')->get() : collect();

        return ['month' => $month, 'agency' => $agency, 'client' => $client, 'agencies' => $agencies, 'contract' => $contract, 'project' => $project,
            'contracts' => $contracts, 'projects' => $projects, 'canPickAgency' => AgencyContext::id() === null && $agencies->count() > 1];
    }

    private function fileName(array $f): string
    {
        $name = 'register-of-wages-'.$f['agency']->code.'-'.$f['month']->format('Y-m').($f['client'] && ! $f['contract'] ? '-'.($f['client']->short_code ?: $f['client']->id) : '').($f['contract'] ? '-'.$f['contract']->contract_no : '').($f['project'] ? '-'.$f['project']->code : '');

        return trim(preg_replace('/[^A-Za-z0-9._-]+/', '-', $name), '-');
    }
}
