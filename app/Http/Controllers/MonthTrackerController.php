<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\Client;
use App\Models\GemContract;
use App\Models\MonthlyPaper;
use App\Models\PaymentReceiptLine;
use App\Models\TaxInvoice;
use App\Services\Payments\PaymentReports;
use App\Services\Reports\MonthTracker;
use App\Support\WorkingMonth;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Month Tracker (owner, 7 Dec 2026): Attendance → Sub-bill → Tax invoice → Payment per project, with charts. Display only. */
class MonthTrackerController extends Controller
{
    public const SHOWS = ['attendance', 'bills', 'taxes', 'due', 'paid', 'late'];

    public function index(Request $request, MonthTracker $tracker, PaymentReports $reports): View
    {
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->input('month'))
            ? CarbonImmutable::createFromFormat('!Y-m', $request->input('month'))->startOfMonth() : WorkingMonth::current();
        $filters = ['agency' => $request->integer('agency') ?: null, 'client' => $request->integer('client') ?: null, 'contract' => $request->integer('contract') ?: null,
            'project' => $request->integer('project') ?: null, 'projects' => \App\Support\Filters\ExtraFilters::projectIds($request)];
        $data = $tracker->build($month, $filters, $request->user());
        $show = in_array($request->input('show'), self::SHOWS, true) ? $request->input('show') : null;
        $groups = $show ? $this->only($data['groups'], $show) : $data['groups'];

        return view('month-tracker.index', [
            'month' => $month, 'filters' => $filters, 'show' => $show, 'groups' => $groups, 'f' => $data['figures'],
            'agencies' => Agency::query()->orderBy('name')->get(['id', 'name', 'code']),
            'clients' => Client::query()->when($filters['agency'], fn ($q, $id) => $q->where('agency_id', $id))->orderBy('name')->get(['id', 'name', 'agency_id']),
            'contracts' => GemContract::query()->when($filters['agency'], fn ($q, $id) => $q->where('agency_id', $id))
                ->when($filters['client'], fn ($q, $id) => $q->where('client_id', $id))->orderBy('contract_no')->get(['id', 'contract_no']),
            'projectOptions' => \App\Models\Project::query()->with('contract:id,agency_id,client_id')
                ->whereHas('contract', fn ($q) => $q->when($filters['agency'], fn ($q, $id) => $q->where('agency_id', $id))->when($filters['client'], fn ($q, $id) => $q->where('client_id', $id)))
                ->when($filters['contract'], fn ($q, $id) => $q->where('gem_contract_id', $id))->orderBy('name')->get(['id', 'gem_contract_id', 'code', 'name', 'pi_name']),
            'trend' => $this->trend($month, $filters),
            'outstanding' => Gate::allows('billing') ? $this->outstanding($reports, $filters) : null,
            'calendar' => $this->calendar($month, $data),
        ]);
    }

    /** Rows matching a figure box. */
    private function only(array $groups, string $show): array
    {
        $keep = fn ($r) => match ($show) {
            'attendance' => $r['stages']['Attendance'][0] !== 'done',
            'bills' => $r['stages']['Sub-bill'][0] === 'wait',
            'taxes' => $r['stages']['Tax invoice'][0] === 'wait',
            'due' => $r['due'] > 0,
            'paid' => $r['stages']['Payment'][0] === 'done',
            'late' => collect($r['stages'])->contains(fn ($s) => $s[0] === 'late'),
        };

        return collect($groups)->map(fn ($g) => ['rows' => array_values(array_filter($g['rows'], $keep))] + $g)
            ->filter(fn ($g) => $g['rows'])->values()->all();
    }

    /** Billed (tax invoices by bill month) vs received (approved receipts by credit month), six months to the chosen one. */
    private function trend(CarbonImmutable $month, array $filters): array
    {
        $from = $month->subMonths(5)->startOfMonth();
        $to = $month->endOfMonth();
        $scope = fn ($q) => $q->when($filters['agency'], fn ($w, $id) => $w->where('agency_id', $id))
            ->when($filters['client'], fn ($w, $id) => $w->where('client_id', $id))
            ->when($filters['contract'], fn ($w, $id) => $w->where('gem_contract_id', $id));
        $billed = TaxInvoice::query()->tap($scope)->whereBetween('month', [$from->toDateString(), $to->toDateString()])->get(['month', 'rounded_total'])
            ->groupBy(fn ($t) => $t->month->format('Y-m'))->map(fn ($g) => $g->sum(fn ($t) => (float) $t->rounded_total));
        $received = PaymentReceiptLine::query()->with('receipt:id,credit_date')
            ->whereHas('receipt', fn ($q) => $q->tap($scope)->where('status', 'approved')->whereBetween('credit_date', [$from->toDateString(), $to->toDateString()]))
            ->get(['payment_receipt_id', 'received'])->groupBy(fn ($l) => $l->receipt->credit_date->format('Y-m'))->map(fn ($g) => $g->sum(fn ($l) => (float) $l->received));
        $out = [];
        for ($m = $from; $m->lte($month); $m = $m->addMonth()) {
            $out[] = ['label' => $m->format('M y'), 'billed' => (float) ($billed[$m->format('Y-m')] ?? 0), 'received' => (float) ($received[$m->format('Y-m')] ?? 0)];
        }

        return $out;
    }

    /** Outstanding per work order split by age (0-30 / 31-60 / 61-90 / 90+ days). */
    private function outstanding(PaymentReports $reports, array $filters): array
    {
        $rows = collect($reports->outstanding($filters['contract'])['rows'])
            ->filter(fn ($r) => (! $filters['agency'] || $r['bill']->contract?->agency_id === $filters['agency'])
                && (! $filters['client'] || $r['bill']->contract?->client_id === $filters['client']));

        return $rows->groupBy(fn ($r) => $r['bill']->contract?->contract_no ?? '—')
            ->map(fn ($g) => collect(['0-30', '31-60', '61-90', '90+'])->mapWithKeys(fn ($a) => [$a => $g->where('age', $a)->sum(fn ($r) => (float) $r['due'])])->all())
            ->sortByDesc(fn ($ages) => array_sum($ages))->take(12)->all();
    }

    /** Dates that matter for this month's work: attendance by the 5th, wages by the 7th, EPF/ESIC by the 15th of next month. */
    private function calendar(CarbonImmutable $month, array $data): array
    {
        $next = $month->addMonth();
        $contracts = collect($data['groups'])->pluck('contract');
        $papers = MonthlyPaper::query()->whereIn('gem_contract_id', $contracts->pluck('id'))->where('month', $month->toDateString())
            ->get(['gem_contract_id', 'kind'])->groupBy('gem_contract_id');
        $rows = collect($data['groups'])->flatMap(fn ($g) => $g['rows']);
        $count = fn (callable $done) => [$contracts->filter($done)->count(), $contracts->count()];
        $have = fn ($c, $kind) => ($papers[$c->id] ?? collect())->contains('kind', $kind);
        $items = [
            ['Attendance locked', $next->day(MonthTracker::ATTENDANCE_BY_DAY), [$rows->filter(fn ($r) => $r['stages']['Attendance'][0] === 'done')->count(), $rows->count()]],
            ['Wages paid (salary proof)', $next->day(7), $count(fn ($c) => $have($c, 'salary_proof'))],
            ['EPF / ESIC challans', $next->day(15), $count(function ($c) use ($have) {
                $needs = GemContractController::statutoryNeeds($c);

                return (! $needs['epf_challan'] || $have($c, 'epf_challan')) && (! $needs['esi_challan'] || $have($c, 'esi_challan'));
            })],
        ];
        $today = CarbonImmutable::today('Asia/Kolkata');

        return array_map(fn ($i) => ['label' => $i[0], 'date' => $i[1], 'done' => $i[2][0], 'of' => $i[2][1],
            'state' => $i[2][1] === 0 ? 'none' : ($i[2][0] >= $i[2][1] ? 'done' : ($today->gt($i[1]) ? 'late' : 'wait'))], $items);
    }
}
