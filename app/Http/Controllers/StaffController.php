<?php

namespace App\Http\Controllers;

use App\Models\AttendanceEntry;
use App\Models\Employee;
use App\Models\GeneratedDocument;
use App\Models\InvoiceLine;
use App\Services\Payroll\SalaryPayoutSheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Employee Management: all employees in one list; pick one to see everything about them in one place:
 * profile, KYC and documents, month-wise attendance, and month-wise payments (earned, EPF, ESIC, net, bank, bill).
 */
class StaffController extends Controller
{
    public function index(Request $request, SalaryPayoutSheet $payouts): View
    {
        // "All employees" list: click Emp ID, Name or Post · project to sort A→Z, again for Z→A (natural order: SW-1002 before SW-1010).
        $sort = in_array($request->query('sort'), ['emp_code', 'name', 'pi', 'post', 'project'], true) ? $request->query('sort') : null;
        $dir = $request->query('dir') === 'desc' ? 'desc' : 'asc';
        $key = fn ($e) => match ($sort) {
            'emp_code' => (string) $e->emp_code,
            'name' => (string) $e->name,
            'post' => $e->post ? $e->post->designation.' · '.$e->post->project->code : "\u{FFFF}",   // no post: last
            'project' => $e->post ? $e->post->project->code.' · '.$e->post->designation : "\u{FFFF}",   // own column since 22 Nov 2026
            'pi' => self::inchargeName($e) ?? "\u{FFFF}",                                          // no PI: last
            default => ($e->agency?->name ?? 'zz').'|'.$e->name,
        };
        // The Employees page filters (owner, 21 Dec 2026): status, agency, client, work order, project, bank, used, search.
        $employees = \App\Services\Masters\EmployeeFilters::apply(Employee::query(), $request)->with('agency', 'client', 'post.project.incharge', 'leaves')->get()
            ->sort(function ($a, $b) use ($key, $sort, $dir) {
                [$ka, $kb] = [$key($a), $key($b)];
                if (($ka === "\u{FFFF}") !== ($kb === "\u{FFFF}")) {
                    return $ka === "\u{FFFF}" ? 1 : -1;   // no PI / no post: always at the bottom
                }

                return ($dir === 'desc' && $sort ? -1 : 1) * strnatcasecmp($ka, $kb);
            })->values();
        $employee = $request->integer('employee') ? Employee::query()->with('agency', 'client', 'post.project.contract', 'documents')->find($request->integer('employee')) : null;

        $months = collect();
        if ($employee) {
            $entries = AttendanceEntry::query()->with('sheet.project.contract')->where('employee_id', $employee->id)->get()->filter(fn ($e) => $e->sheet)
                ->sortByDesc(fn ($e) => $e->sheet->month->format('Y-m').'-'.$e->sheet->project->code)->values();
            $billLines = InvoiceLine::query()->with('invoice')->where('employee_id', $employee->id)->get()->keyBy(fn ($l) => $l->invoice->attendance_sheet_id);
            $months = $entries->map(function ($entry) use ($payouts, $employee, $billLines) {
                $sheet = $entry->sheet;
                $pay = $sheet->isLocked() ? $payouts->lines($sheet)->first(fn ($l) => $l['employee']->id === $employee->id) : null;

                return [
                    'sheet' => $sheet, 'entry' => $entry,
                    'codes' => collect($entry->codes ?? [])->filter()->countBy()->sortDesc(),
                    'pay' => $pay, 'bill' => $billLines[$sheet->id] ?? null,
                ];
            });
        }

        // Month pay for every employee in the list (owner, 7 Dec 2026): chosen month, else the pinned / last month.
        $payMonth = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('month'))
            ? \Carbon\CarbonImmutable::createFromFormat('!Y-m', $request->query('month')) : \App\Support\WorkingMonth::current();
        $monthPay = app(\App\Services\Payroll\MonthPayments::class)->rows($payMonth, $payMonth)->groupBy(fn ($r) => $r['employee']->id);

        return view('staff.index', [
            'statusCounts' => \App\Services\Masters\EmployeeFilters::statusCounts($request),
            'leaveCounts' => \App\Services\Masters\EmployeeFilters::leaveCounts(\App\Services\Masters\EmployeeFilters::apply(Employee::query(), new Request($request->except(['status', 'leave'])))),
            'sharedAccounts' => \App\Services\Masters\SameAccount::sharedMap(),
            'adminWait' => \App\Services\Approvals\StaffChanges::pendingField(collect($employees instanceof \Illuminate\Pagination\AbstractPaginator ? $employees->items() : $employees)->pluck('id'), 'admin_charges'),
            'sort' => $sort, 'dir' => $dir, 'payMonth' => $payMonth, 'monthPay' => $monthPay,
            'sortLinks' => collect(['emp_code', 'name', 'pi', 'post', 'project'])->mapWithKeys(fn ($col) => [$col => [
                'url' => route('staff.index', array_filter($request->only(['status', 'leave', 'agency', 'client', 'contract', 'project', 'bank', 'use', 'q']) + ['employee' => $request->integer('employee') ?: null, 'month' => $request->query('month'), 'sort' => $col,
                    'dir' => $sort === $col && $dir === 'asc' ? 'desc' : 'asc'])),
                'icon' => $sort === $col ? ($dir === 'asc' ? 'bi-sort-alpha-down' : 'bi-sort-alpha-up-alt') : 'bi-arrow-down-up text-secondary',
                'title' => $sort === $col && $dir === 'asc' ? 'Sorted A→Z. Click for Z→A' : 'Click to sort A→Z',
            ]])->all(),
            'employees' => $employees, 'employee' => $employee, 'months' => $months,
            'letters' => $employee ? GeneratedDocument::query()->where('documentable_type', Employee::class)->where('documentable_id', $employee->id)->get() : collect(),
            'showBank' => Gate::allows('view-bank-details'),
        ]);
    }

    /** Month-wise payments of all employees (owner, 7 Dec 2026): one row per employee per month, with the usual filters. */
    public function payments(Request $request, \App\Services\Payroll\MonthPayments $payments): View
    {
        $month = fn (string $k, \Carbon\CarbonImmutable $d) => preg_match('/^\d{4}-\d{2}$/', (string) $request->query($k)) ? \Carbon\CarbonImmutable::createFromFormat('!Y-m', $request->query($k)) : $d;
        $to = $month('to', \App\Support\WorkingMonth::current());
        $from = $month('from', $to);
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diffInMonths($to) > 24) {
            $from = $to->subMonths(24);   // at most two years at a time
        }
        $agency = $request->integer('agency') ?: null;
        $filters = ['contract' => $request->integer('contract') ?: null, 'project' => $request->integer('project') ?: null];
        $q = trim((string) $request->query('q'));
        // Client and Project In-charge / post (owner, 21 Dec 2026): narrowed to the projects they allow.
        $client = $request->integer('client') ?: null;
        $allowed = \App\Support\Filters\ExtraFilters::projectIds($request);
        if ($client) {
            $ofClient = \App\Models\Project::query()->whereHas('contract', fn ($c) => $c->where('client_id', $client))->pluck('id')->map(fn ($id) => (int) $id)->all();
            $allowed = $allowed === null ? $ofClient : array_values(array_intersect($allowed, $ofClient));
        }
        $batchParam = (string) $request->query('batch', '');
        $batchIds = match (true) {
            str_starts_with($batchParam, 'ref:') => \App\Services\Payroll\SalaryLock::paymentIdsForReference($agency, substr($batchParam, 4)),
            ctype_digit($batchParam) && $batchParam !== '' => [(int) $batchParam],
            default => null,
        };
        $rows = $payments->rows($from, $to, $filters)
            ->when($allowed !== null, fn ($c) => $c->filter(fn ($r) => in_array((int) $r['sheet']->project_id, $allowed, true)))
            ->when($agency, fn ($c) => $c->filter(fn ($r) => $r['employee']->agency_id === $agency))
            ->when($request->query('state') === 'locked', fn ($c) => $c->filter(fn ($r) => $r['pay']))
            ->when($request->query('state') === 'open', fn ($c) => $c->reject(fn ($r) => $r['pay']))
            // one entry (#id) or every entry with the bank's batch number (ref:…), owner 21 Dec 2026
            ->when($batchIds !== null, fn ($c) => $c->filter(fn ($r) => $r['batch'] && in_array((int) $r['batch']->id, $batchIds, true)))
            ->when(array_key_exists((string) $request->query('channel'), \App\Services\Payroll\MonthPayments::CHANNELS), fn ($c) => $c->filter(fn ($r) => $r['channel'] === $request->query('channel')))
            ->when($q !== '', fn ($c) => $c->filter(fn ($r) => str_contains(mb_strtolower($r['employee']->emp_code.' '.$r['employee']->name.' '.$r['sheet']->project->code), mb_strtolower($q))))
            ->values();

        return view('staff.payments', [
            'rows' => $rows, 'totals' => \App\Services\Payroll\MonthPayments::totals($rows), 'from' => $from, 'to' => $to, 'q' => $q,
            'agency' => $agency, 'filters' => $filters, 'state' => $request->query('state'), 'client' => $client,
            'clients' => \App\Models\Client::query()->when($agency, fn ($c, $id) => $c->where('agency_id', $id))->orderBy('name')->get(['id', 'name']),
            'batch' => $batchParam !== '' ? $batchParam : null, 'channel' => $request->query('channel'),
            'batchRefs' => \App\Services\Payroll\SalaryLock::referenceGroups($agency, $from, $to),
            'agencies' => \App\Models\Agency::query()->orderBy('name')->get(['id', 'name']),
            'contracts' => \App\Models\GemContract::query()->when($agency, fn ($c, $id) => $c->where('agency_id', $id))->when($client, fn ($c, $id) => $c->where('client_id', $id))->orderBy('contract_no')->get(['id', 'contract_no']),
            'projects' => \App\Models\Project::query()->when($filters['contract'], fn ($p, $id) => $p->where('gem_contract_id', $id))
                ->when($agency, fn ($p, $id) => $p->whereHas('contract', fn ($c) => $c->where('agency_id', $id)))
                ->when($client, fn ($p, $id) => $p->whereHas('contract', fn ($c) => $c->where('client_id', $id)))->orderBy('code')->get(['id', 'code', 'name']),
            'showBank' => Gate::allows('view-bank-details'),
        ]);
    }

    /** Project In-charge of the employee's project: from the Project In-charge master, else the name typed on the project. */
    public static function inchargeName(Employee $e): ?string
    {
        $project = $e->post?->project;

        return $project ? ($project->incharge?->name ?: ($project->pi_name ?: null)) : null;
    }
}
