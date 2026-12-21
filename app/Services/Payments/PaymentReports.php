<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use App\Models\PaymentReceipt;
use App\Models\PaymentReceiptLine;
use App\Support\Exact;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Registers of payments received (owner, 22 Nov 2026): receipts, outstanding sub-bills with ageing, and TDS / GST TDS. */
class PaymentReports
{
    public const AGES = ['0-30' => '0–30 days', '31-60' => '31–60 days', '61-90' => '61–90 days', '90+' => 'Over 90 days'];

    public function __construct(private Receipts $receipts) {}

    /** Project ids allowed (project / Project In-charge / post filters), null = all; UTR / cheque text, null = any (owner, 21 Dec 2026). */
    private ?array $projects = null;

    private ?string $ref = null;

    public function narrow(?array $projectIds, ?string $ref = null): static
    {
        $this->projects = $projectIds === null ? null : array_values(array_map('intval', $projectIds));
        $this->ref = ($ref = trim((string) $ref)) === '' ? null : $ref;

        return $this;
    }

    /** Sub-bill query narrowed to the chosen projects and to bills paid by a receipt with that UTR / cheque. */
    private function bills($q)
    {
        return $q->when($this->projects !== null, fn ($q) => $q->whereIn('project_id', $this->projects))
            ->when($this->ref, fn ($q, $r) => $q->whereIn('id', PaymentReceiptLine::query()->whereHas('receipt', fn ($x) => $this->refIs($x, $r))->select('invoice_id')));
    }

    private function refIs($q, string $r)
    {
        return $q->where(fn ($w) => $w->where('utr_no', 'like', '%'.$r.'%')->orWhere('cheque_no', 'like', '%'.$r.'%'));
    }

    /** Receipts credited in the period (all statuses), newest first. */
    public function receipts(CarbonImmutable $from, CarbonImmutable $to, ?int $contractId, ?int $clientId = null, ?string $month = null): Collection
    {
        return PaymentReceipt::query()->with(['lines.invoice:id,invoice_no', 'contract:id,contract_no', 'agency:id,code,name', 'client:id,name,short_code', 'enteredBy:id,name'])
            ->whereBetween('credit_date', [$from->toDateString(), $to->toDateString()])
            ->when($contractId, fn ($q, $id) => $q->where('gem_contract_id', $id))
            ->when($clientId, fn ($q, $id) => $q->where('client_id', $id))
            ->when($month, fn ($q, $m) => $q->whereHas('lines.invoice', fn ($i) => $i->where('month', $m.'-01')))
            ->when($this->projects !== null, fn ($q) => $q->whereHas('lines.invoice', fn ($i) => $i->whereIn('project_id', $this->projects)))
            ->when($this->ref, fn ($q, $r) => $this->refIs($q, $r))
            ->orderByDesc('credit_date')->orderByDesc('id')->get();
    }

    /**
     * Unpaid sub-bills (submitted / approved) with what approved receipts settled and what is still due, by work order.
     *
     * @return array{rows: Collection, total: array<string, string>, ages: array<string, string>}
     */
    public function outstanding(?int $contractId, ?int $clientId = null, ?string $month = null): array
    {
        $today = CarbonImmutable::today();
        $rows = Invoice::query()->with(['contract:id,contract_no,agency_id,client_id', 'contract.agency:id,code', 'contract.client:id,name,short_code', 'project:id,code'])
            ->whereIn('status', ['approved', 'submitted'])->tap(fn ($q) => $this->bills($q))
            ->when($contractId, fn ($q, $id) => $q->where('gem_contract_id', $id))
            ->when($clientId, fn ($q, $id) => $q->whereHas('contract', fn ($c) => $c->where('client_id', $id)))
            ->when($month, fn ($q, $m) => $q->where('month', $m.'-01'))
            ->orderBy('gem_contract_id')->orderBy('month')->orderBy('invoice_no')->get();
        // What approved receipts settled per sub-bill, in one query (received + every deduction).
        $paid = PaymentReceiptLine::query()->whereIn('invoice_id', $rows->pluck('id'))->whereHas('receipt', fn ($q) => $q->where('status', 'approved'))
            ->get()->groupBy('invoice_id')->map(fn ($ls) => $ls->reduce(fn ($c, $l) => $c->plus(Exact::of($l->settled())), Exact::zero()));
        // Payments already entered but still waiting for a Super Admin (owner, 4 Dec 2026): shown on the row, not counted as paid.
        $waiting = PaymentReceiptLine::query()->whereIn('invoice_id', $rows->pluck('id'))->whereHas('receipt', fn ($q) => $q->where('status', 'pending'))
            ->get()->groupBy('invoice_id');
        $rows = $rows
            ->map(function (Invoice $b) use ($today, $paid, $waiting) {
                $settled = $paid->get($b->id) ?? Exact::zero();
                $due = Exact::of((string) $b->rounded_total)->minus($settled);
                $days = $b->invoice_date ? (int) CarbonImmutable::parse($b->invoice_date)->diffInDays($today) : 0;
                $wait = ($waiting->get($b->id) ?? collect());
                $waitSum = $wait->reduce(fn ($c, $l) => $c->plus(Exact::of($l->settled())), Exact::zero());

                return ['bill' => $b, 'billed' => (string) $b->rounded_total, 'settled' => Exact::money($settled), 'due' => Exact::money($due), 'days' => $days,
                    'waiting' => Exact::money($waitSum), 'waiting_receipt_id' => $wait->first()?->payment_receipt_id,
                    'fully_entered' => $wait->isNotEmpty() && $due->minus($waitSum)->isLessThanOrEqualTo(Exact::of(Receipts::TOLERANCE)),
                    'age' => match (true) { $days <= 30 => '0-30', $days <= 60 => '31-60', $days <= 90 => '61-90', default => '90+' }];
            })
            ->filter(fn ($r) => (float) $r['due'] > (float) Receipts::TOLERANCE)->values();

        $sum = fn (Collection $c, string $k) => Exact::money($c->reduce(fn ($t, $r) => $t->plus(Exact::of($r[$k])), Exact::zero()));
        $ages = [];
        foreach (array_keys(self::AGES) as $a) {
            $ages[$a] = $sum($rows->where('age', $a), 'due');
        }

        return ['rows' => $rows, 'total' => ['billed' => $sum($rows, 'billed'), 'settled' => $sum($rows, 'settled'), 'due' => $sum($rows, 'due')], 'ages' => $ages];
    }

    /** Deductions on approved receipts credited in the period, one row per sub-bill paid. */
    /**
     * Paid / pending by month (owner, 8 Dec 2026): every sub-bill sent to the client (not drafts) of the month, client by
     * client, with what approved payments settled, what is entered and waiting, and what is still due.
     *
     * @return array{rows: Collection, clients: Collection, total: array{billed: string, settled: string, due: string}, counts: array<string, int>}
     */
    public function monthStatus(?string $month, ?int $clientId = null, ?int $contractId = null): array
    {
        $bills = Invoice::query()->with(['contract:id,contract_no,agency_id,client_id', 'contract.agency:id,code', 'contract.client:id,name,short_code', 'project:id,code', 'taxInvoice:id,number,status'])
            ->whereIn('status', ['approved', 'submitted', 'paid'])->tap(fn ($q) => $this->bills($q))
            ->when($month, fn ($q, $m) => $q->where('month', $m.'-01'))
            ->when($contractId, fn ($q, $id) => $q->where('gem_contract_id', $id))
            ->when($clientId, fn ($q, $id) => $q->whereHas('contract', fn ($c) => $c->where('client_id', $id)))
            ->orderBy('month')->orderBy('invoice_no')->get();
        $lines = PaymentReceiptLine::query()->with('receipt:id,status,credit_date')->whereIn('invoice_id', $bills->pluck('id'))
            ->whereHas('receipt', fn ($q) => $q->whereIn('status', ['approved', 'pending']))->get()->groupBy('invoice_id');
        $sumOf = fn (Collection $ls) => $ls->reduce(fn ($c, $l) => $c->plus(Exact::of($l->settled())), Exact::zero());

        $rows = $bills->map(function (Invoice $b) use ($lines, $sumOf) {
            $mine = $lines->get($b->id) ?? collect();
            $approved = $mine->filter(fn ($l) => $l->receipt->status === 'approved');
            $settled = $sumOf($approved);
            $due = $b->status === 'paid' ? Exact::zero() : Exact::of((string) $b->rounded_total)->minus($settled);
            $dueOpen = $due->isGreaterThan(Exact::of(Receipts::TOLERANCE));
            $waiting = $sumOf($mine->filter(fn ($l) => $l->receipt->status === 'pending'));
            $state = match (true) {
                ! $dueOpen => 'paid',
                $waiting->isGreaterThan(Exact::zero()) => 'waiting',
                $settled->isGreaterThan(Exact::zero()) => 'part',
                default => 'pending',
            };

            return ['bill' => $b, 'client_id' => $b->contract?->client_id, 'billed' => (string) $b->rounded_total, 'settled' => Exact::money($settled),
                'due' => Exact::money($dueOpen ? $due : Exact::zero()), 'waiting' => Exact::money($waiting), 'state' => $state,
                'last_credit' => $approved->map(fn ($l) => $l->receipt->credit_date)->filter()->max()];
        })->values();

        $sum = fn (Collection $c, string $k) => Exact::money($c->reduce(fn ($t, $r) => $t->plus(Exact::of($r[$k])), Exact::zero()));
        $clients = $rows->groupBy('client_id')->map(fn (Collection $c) => ['client' => $c->first()['bill']->contract?->client, 'rows' => $c,
            'billed' => $sum($c, 'billed'), 'settled' => $sum($c, 'settled'), 'due' => $sum($c, 'due'),
            'paid' => $c->where('state', 'paid')->count(), 'open' => $c->where('state', '!=', 'paid')->count()])
            ->sortBy(fn ($g) => $g['client']?->name)->values();

        return ['rows' => $rows, 'clients' => $clients, 'total' => ['billed' => $sum($rows, 'billed'), 'settled' => $sum($rows, 'settled'), 'due' => $sum($rows, 'due')],
            'counts' => collect(self::STATES)->map(fn ($l, $k) => $rows->where('state', $k)->count())->all()];
    }

    /**
     * Work order-wise (owner, 10 Dec 2026): every sub-bill sent to the client (not drafts), grouped by work order like the
     * Sub-bills page, with each payment against it (approved and waiting), the deductions, what is received and what is
     * still due, so paid and pending are checked in one place.
     *
     * @return array{groups: Collection, total: array<string, string>, counts: array<string, int>}
     */
    public function workOrders(?string $month, ?int $clientId = null, ?int $contractId = null): array
    {
        $bills = Invoice::query()->with(['contract:id,contract_no,agency_id,client_id', 'contract.agency:id,code', 'contract.client:id,name,short_code',
            'project:id,code,name,project_incharge_id', 'project.incharge:id,name', 'taxInvoice:id,number,status'])
            ->whereIn('status', ['approved', 'submitted', 'paid'])->tap(fn ($q) => $this->bills($q))
            ->when($month, fn ($q, $m) => $q->where('month', $m.'-01'))
            ->when($contractId, fn ($q, $id) => $q->where('gem_contract_id', $id))
            ->when($clientId, fn ($q, $id) => $q->whereHas('contract', fn ($c) => $c->where('client_id', $id)))
            ->orderBy('month')->orderBy('invoice_no')->get();
        $lines = PaymentReceiptLine::query()->with('receipt:id,status,mode,utr_no,cheque_no,credit_date')->whereIn('invoice_id', $bills->pluck('id'))
            ->whereHas('receipt', fn ($q) => $q->whereIn('status', ['approved', 'pending']))->get()->groupBy('invoice_id');
        $add = fn (Collection $ls, callable $f) => Exact::money($ls->reduce(fn ($c, $l) => $c->plus(Exact::of((string) $f($l))), Exact::zero()));

        $rows = $bills->map(function (Invoice $b) use ($lines, $add) {
            $mine = $lines->get($b->id) ?? collect();
            $ok = $mine->filter(fn ($l) => $l->receipt->status === 'approved');
            $settled = Exact::of($add($ok, fn ($l) => $l->settled()));
            $due = $b->status === 'paid' ? Exact::zero() : Exact::of((string) $b->rounded_total)->minus($settled);
            $open = $due->isGreaterThan(Exact::of(Receipts::TOLERANCE));
            $waiting = $add($mine->filter(fn ($l) => $l->receipt->status === 'pending'), fn ($l) => $l->settled());

            return ['bill' => $b, 'billed' => (string) $b->rounded_total,
                'tds' => $add($ok, fn ($l) => $l->tds_it), 'gst_tds' => $add($ok, fn ($l) => Exact::of((string) $l->tds_cgst)->plus(Exact::of((string) $l->tds_sgst))->plus(Exact::of((string) $l->tds_igst))),
                'other' => $add($ok, fn ($l) => $l->other_deduction), 'received' => $add($ok, fn ($l) => $l->received),
                'settled' => Exact::money($settled), 'due' => Exact::money($open ? $due : Exact::zero()), 'waiting' => $waiting,
                'state' => match (true) { ! $open => 'paid', (float) $waiting > 0 => 'waiting', $settled->isGreaterThan(Exact::zero()) => 'part', default => 'pending' },
                'payments' => $mine->sortBy(fn ($l) => $l->receipt->credit_date)->map(fn ($l) => ['id' => $l->payment_receipt_id, 'date' => $l->receipt->credit_date,
                    'ref' => $l->receipt->reference(), 'mode' => $l->receipt->mode, 'received' => (string) $l->received, 'approved' => $l->receipt->status === 'approved'])->values()];
        })->values();

        $keys = ['billed', 'tds', 'gst_tds', 'other', 'received', 'settled', 'due'];
        $sum = fn (Collection $c) => collect($keys)->mapWithKeys(fn ($k) => [$k => Exact::money($c->reduce(fn ($t, $r) => $t->plus(Exact::of($r[$k])), Exact::zero()))])->all();
        $groups = $rows->groupBy(fn ($r) => $r['bill']->gem_contract_id)->map(fn (Collection $c) => ['contract' => $c->first()['bill']->contract, 'rows' => $c,
            'total' => $sum($c), 'paid' => $c->where('state', 'paid')->count(), 'open' => $c->where('state', '!=', 'paid')->count()])
            ->sortBy(fn ($g) => [$g['contract']?->agency?->code, $g['contract']?->client?->name, $g['contract']?->contract_no])->values();

        return ['groups' => $groups, 'total' => $sum($rows), 'counts' => collect(self::STATES)->map(fn ($l, $k) => $rows->where('state', $k)->count())->all()];
    }

    /**
     * Client-wise dashboard (owner, 15 Dec 2026): per client the number of work orders and sub-bills sent, what was billed
     * (due), received in the bank, deducted (TDS, GST TDS, other), still pending and waiting for approval. Built from the
     * work order-wise figures, so both tabs always agree.
     *
     * @return array{clients: Collection, total: array<string, mixed>}
     */
    public function clients(?string $month, ?int $clientId = null, ?int $contractId = null): array
    {
        $wo = $this->workOrders($month, $clientId, $contractId);
        $add = fn (Collection $c, string $k) => Exact::money($c->reduce(fn ($t, $g) => $t->plus(Exact::of($g['total'][$k] ?? $g[$k])), Exact::zero()));
        $line = function (Collection $groups) use ($add) {
            $rows = $groups->flatMap(fn ($g) => $g['rows']);
            $billed = (float) $add($groups, 'billed');

            return ['work_orders' => $groups->count(), 'sub_bills' => $rows->count(),
                'billed' => $add($groups, 'billed'), 'received' => $add($groups, 'received'),
                'deducted' => Exact::money(Exact::of($add($groups, 'tds'))->plus(Exact::of($add($groups, 'gst_tds')))->plus(Exact::of($add($groups, 'other')))),
                'tds' => $add($groups, 'tds'), 'gst_tds' => $add($groups, 'gst_tds'), 'other' => $add($groups, 'other'),
                'due' => $add($groups, 'due'),
                'waiting' => Exact::money($rows->reduce(fn ($t, $r) => $t->plus(Exact::of($r['waiting'])), Exact::zero())),
                'paid' => $rows->where('state', 'paid')->count(), 'open' => $rows->where('state', '!=', 'paid')->count(),
                'oldest' => $rows->where('state', '!=', 'paid')->map(fn ($r) => $r['bill']->invoice_date)->filter()->min(),
                'percent' => $billed > 0 ? round(100 * ($billed - (float) $add($groups, 'due')) / $billed, 1) : 0.0];
        };
        $clients = $wo['groups']->groupBy(fn ($g) => $g['contract']?->client_id)
            ->map(fn (Collection $gs) => ['client' => $gs->first()['contract']?->client, 'agency' => $gs->first()['contract']?->agency] + $line($gs))
            ->sortByDesc(fn ($c) => (float) $c['due'])->values();

        // Drill down in the same style (owner, 15 Dec 2026): a client → one row per work order; a work order → one row per sub-bill.
        $level = $contractId ? 'subbills' : ($clientId ? 'workorders' : 'clients');
        $items = match ($level) {
            'clients' => $clients,
            'workorders' => $wo['groups']->map(fn ($g) => ['contract' => $g['contract'],
                'projects' => $g['rows']->map(fn ($r) => $r['bill']->project?->code)->filter()->unique()->values()->all()] + $line(collect([$g])))
                ->sortByDesc(fn ($c) => (float) $c['due'])->values(),
            'subbills' => $wo['groups']->flatMap(fn ($g) => $g['rows'])->map(function ($r) {
                $billed = (float) $r['billed'];

                return ['bill' => $r['bill'], 'state' => $r['state'], 'payments' => $r['payments'], 'billed' => $r['billed'], 'received' => $r['received'],
                    'tds' => $r['tds'], 'gst_tds' => $r['gst_tds'], 'other' => $r['other'],
                    'deducted' => Exact::money(Exact::of($r['tds'])->plus(Exact::of($r['gst_tds']))->plus(Exact::of($r['other']))),
                    'due' => $r['due'], 'waiting' => $r['waiting'], 'paid' => $r['state'] === 'paid' ? 1 : 0, 'open' => $r['state'] === 'paid' ? 0 : 1,
                    'percent' => $billed > 0 ? round(100 * ($billed - (float) $r['due']) / $billed, 1) : 0.0];
            })->sortBy(fn ($r) => [$r['bill']->month->format('Y-m'), $r['bill']->invoice_no])->values(),
        };

        return ['level' => $level, 'items' => $items, 'clients' => $clients, 'total' => $line($wo['groups']),
            'client' => $clientId ? \App\Models\Client::query()->find($clientId) : null,
            'contract' => $contractId ? \App\Models\GemContract::query()->find($contractId) : null];
    }

    public const STATES = ['paid' => 'Paid', 'part' => 'Part paid', 'waiting' => 'Entered, waiting for approval', 'pending' => 'Pending'];

    public function tds(CarbonImmutable $from, CarbonImmutable $to, ?int $contractId, bool $pendingOnly = false): Collection
    {
        return PaymentReceiptLine::query()->with(['receipt:id,agency_id,gem_contract_id,mode,utr_no,cheque_no,credit_date', 'receipt.contract:id,contract_no', 'receipt.agency:id,code', 'invoice:id,invoice_no,month'])
            ->whereHas('receipt', fn ($q) => $q->where('status', 'approved')->whereBetween('credit_date', [$from->toDateString(), $to->toDateString()])
                ->when($contractId, fn ($r, $id) => $r->where('gem_contract_id', $id))->when($this->ref, fn ($r, $t) => $this->refIs($r, $t)))
            ->when($this->projects !== null, fn ($q) => $q->whereHas('invoice', fn ($i) => $i->whereIn('project_id', $this->projects)))
            ->when($pendingOnly, fn ($q) => $q->where(fn ($w) => $w->where(fn ($a) => $a->where('tds_it', '>', 0)->where('form16a_seen', false))
                ->orWhere(fn ($b) => $b->whereRaw('(tds_cgst + tds_sgst + tds_igst) > 0')->where('gstr7a_accepted', false))))
            ->get()->sortBy([fn ($a, $b) => $a->receipt->credit_date <=> $b->receipt->credit_date, fn ($a, $b) => strnatcmp($a->invoice->invoice_no, $b->invoice->invoice_no)])->values();
    }

    /** Column totals of receipt lines. */
    public static function lineTotals(iterable $lines): array
    {
        $out = [];
        foreach (['bill_amount', 'taxable', 'tds_it', 'tds_cgst', 'tds_sgst', 'tds_igst', 'other_deduction', 'received'] as $f) {
            $t = Exact::zero();
            foreach ($lines as $l) {
                $t = $t->plus(Exact::of((string) $l->{$f}));
            }
            $out[$f] = Exact::money($t);
        }

        return $out;
    }

    /** Indian financial year (1 April – 31 March) holding $day. */
    public static function financialYear(CarbonImmutable $day): array
    {
        $start = $day->month >= 4 ? $day->setDate($day->year, 4, 1) : $day->setDate($day->year - 1, 4, 1);

        return [$start->startOfDay(), $start->addYear()->subDay()->startOfDay()];
    }
}
