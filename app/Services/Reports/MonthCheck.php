<?php

namespace App\Services\Reports;

use App\Models\Approval;
use App\Models\AttendanceSheet;
use App\Models\Employee;
use App\Models\GemContract;
use App\Models\Invoice;
use App\Models\PaymentReceipt;
use App\Models\PaymentReceiptLine;
use App\Models\TaxInvoice;
use App\Services\Billing\TaxInvoiceBuilder;
use App\Services\Payments\Receipts;
use App\Support\Exact;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Month Check (owner, 7 Dec 2026): for one work order and month, checks that every employee → attendance → sub-bill →
 * tax invoice → payment is complete and matches. Read only: it saves nothing and works no amount out again except to
 * compare the tax invoice total with its sub-bills. The agency scope applies to every query.
 *   Levels: ok (green), warn (amber: waiting / a step to do), bad (red: something missing or not matching),
 *   info (blue: worth knowing, not a problem, e.g. one NEFT paying several sub-bills).
 */
final class MonthCheck
{
    public function __construct(private readonly Receipts $receipts) {}

    public function build(GemContract $contract, CarbonImmutable $month): array
    {
        $month = $month->startOfMonth();
        $end = $month->endOfMonth();
        $past = $month->lt(CarbonImmutable::now('Asia/Kolkata')->startOfMonth());
        $contract->loadMissing(['agency', 'client', 'projects' => fn ($q) => $q->orderBy('code')]);
        $projects = $contract->projects;
        $sheets = AttendanceSheet::query()->with('entries.employee.post')->whereIn('project_id', $projects->pluck('id'))->where('month', $month->toDateString())->get()->keyBy('project_id');
        $bills = Invoice::query()->with('lines', 'taxInvoice')->where('gem_contract_id', $contract->id)->where('month', $month->toDateString())->get();
        $billBySheet = $bills->keyBy('attendance_sheet_id');
        $taxes = TaxInvoice::query()->where('gem_contract_id', $contract->id)->where('month', $month->toDateString())->orderBy('number')->get();
        $approvals = Approval::query()->where('type', 'attendance')->whereIn('attendance_sheet_id', $sheets->pluck('id'))->latest('id')->get()->groupBy('attendance_sheet_id');

        $att = [];
        $sub = [];
        $people = [];
        $taxRows = [];
        foreach ($projects as $p) {
            $sheet = $sheets->get($p->id);
            $bill = $sheet ? $billBySheet->get($sheet->id) : null;
            $expected = $this->expected($p, $month, $end);
            $code = $p->code;

            // ---- 1 Attendance
            if (! $sheet) {
                if ($expected->isNotEmpty()) {
                    $att[] = [$past ? 'bad' : 'warn', "{$code}: no attendance sheet for ".$month->format('F Y'), $expected->count().' staff on its posts', route('attendance.index', ['month' => $month->format('Y-m'), 'contract' => $contract->id, 'project' => $p->id]), 'Start attendance'];
                }
            } else {
                $inSheet = $sheet->entries->pluck('employee_id');
                $missing = $expected->reject(fn ($e) => $inSheet->contains($e->id));
                foreach ($missing as $e) {
                    $att[] = [$sheet->isLocked() ? 'bad' : 'warn', "{$code}: {$e->emp_code} {$e->name} is on a post this month but not in the sheet",
                        ($e->post?->designation ?? '').($e->joining_date ? ' · joined '.$e->joining_date->format('d M Y') : '').($sheet->isLocked() ? ' · unlock the month to add' : ' · add to the sheet'), route('attendance.show', $sheet), 'Open sheet'];
                }
                $latest = $approvals->get($sheet->id)?->first();
                $att[] = match (true) {
                    $sheet->status === 'draft' => ['warn', "{$code}: attendance being entered (Draft)", $sheet->entries->count().' staff', route('attendance.show', $sheet), 'Open sheet'],
                    $sheet->status === 'submitted' => ['warn', "{$code}: submitted by the PI, waiting to be checked and locked", '', route('attendance.show', $sheet), 'Open sheet'],
                    $latest?->status === 'pending' => ['warn', "{$code}: locked, waiting for the owner's approval", 'sent by '.($latest->submitter?->name ?? '—'), route('approvals.index'), 'Approvals'],
                    default => ['ok', "{$code}: attendance locked".($bill ? '' : ' (no sub-bill yet)'), $sheet->entries->count().' staff', route('attendance.show', $sheet), 'Open sheet'],
                };
                if ($missing->isEmpty() && $expected->isNotEmpty()) {
                    $att[] = ['ok', "{$code}: every employee on its posts is in the sheet", $expected->count().' staff', null, null];
                }
            }

            // ---- 2 Sub-bill: employee by employee
            $rows = [];
            $lines = $bill ? $bill->lines->keyBy('employee_id') : collect();
            foreach ($sheet?->entries ?? [] as $entry) {
                $e = $entry->employee;
                $line = $lines->get($entry->employee_id);
                $days = number_format((float) $entry->paid_days, 1, '.', '');
                $result = match (true) {
                    ! $sheet->isLocked() => 'waiting',
                    ! $bill => 'no_bill',
                    ! $line => 'not_billed',
                    Exact::of((string) $line->paid_days)->compareTo(Exact::of((string) $entry->paid_days)) !== 0 => 'days_differ',
                    default => 'match',
                };
                $rows[] = ['code' => $e?->emp_code, 'name' => $e?->name ?? $line?->employee_name, 'post' => $e?->post?->designation ?? $line?->designation,
                    'att' => $days, 'billed' => $line ? number_format((float) $line->paid_days, 1, '.', '') : null, 'amount' => $line?->amount, 'result' => $result];
            }
            foreach ($lines as $empId => $line) {
                if (! $sheet || ! $sheet->entries->contains('employee_id', $empId)) {
                    $rows[] = ['code' => null, 'name' => $line->employee_name, 'post' => $line->designation, 'att' => null,
                        'billed' => number_format((float) $line->paid_days, 1, '.', ''), 'amount' => $line->amount, 'result' => 'not_in_sheet'];
                }
            }
            foreach ($missing ?? [] as $e) {
                if ($sheet) {
                    $rows[] = ['code' => $e->emp_code, 'name' => $e->name, 'post' => $e->post?->designation, 'att' => null, 'billed' => null, 'amount' => null, 'result' => 'missing_att'];
                }
            }
            $missing = null;
            $people[] = ['project' => $p, 'sheet' => $sheet, 'bill' => $bill, 'rows' => $rows];

            if ($sheet?->isLocked()) {
                $wrong = collect($rows)->whereIn('result', ['not_billed', 'not_in_sheet', 'days_differ']);
                if (! $bill) {
                    $sub[] = [$approvals->get($sheet->id)?->first()?->status === 'pending' ? 'warn' : 'bad', "{$code}: no sub-bill yet",
                        'it is made when the owner approves the attendance', route('attendance.show', $sheet), 'Open attendance'];
                } elseif ($wrong->isNotEmpty()) {
                    $sub[] = ['bad', "{$code}: ".$wrong->count().' employee(s) do not match between attendance and sub-bill '.$bill->invoice_no,
                        $wrong->map(fn ($r) => trim(($r['code'] ?? '').' '.$r['name']).' ('.['not_billed' => 'not billed', 'not_in_sheet' => 'billed but not in the attendance', 'days_differ' => "attendance {$r['att']} / billed {$r['billed']} days"][$r['result']].')')->implode('; ').'. Recalculate the sub-bill (or unlock the month) to bring it in line',
                        route('invoices.show', $bill), 'Open sub-bill'];
                } else {
                    $sub[] = ['ok', "{$code}: all ".count($rows)." employees billed, days match", $bill->invoice_no, route('invoices.show', $bill), 'Open sub-bill'];
                }
                if ($bill && in_array($bill->status, ['draft', 'approved'], true)) {
                    $sub[] = ['warn', "{$code}: sub-bill {$bill->invoice_no} is still Draft", 'submit it with its tax invoice', route('invoices.show', $bill), 'Open sub-bill'];
                }
            }
            $taxRows[] = ['project' => $p, 'bill' => $bill, 'expected' => $sheet !== null || $expected->isNotEmpty()];
        }
        // Sub-bills of this work order and month with no sheet of its projects (e.g. moved project): still listed.
        foreach ($bills->reject(fn ($b) => $projects->contains('id', $b->project_id)) as $b) {
            $taxRows[] = ['project' => $b->project, 'bill' => $b, 'expected' => true];
        }

        // ---- 3 Tax invoice
        $tax = [];
        $billsAll = $bills;
        if ($billsAll->isEmpty()) {
            $tax[] = ['warn', 'No sub-bills yet, so no tax invoice', 'it is made by itself once every project has its sub-bill', null, null];
        }
        if ($taxes->count() > 1) {
            $tax[] = ['warn', $taxes->count().' tax invoices for this work order and month: '.$taxes->pluck('number')->implode(', '), 'usually one per work order per month', null, null];
        }
        foreach ($taxRows as $r) {
            if ($r['expected'] && ! $r['bill'] && $billsAll->isNotEmpty()) {
                $tax[] = ['bad', "{$r['project']->code}: sub-bill missing, so the tax invoice does not cover this project", 'after it is billed, the tax invoice must include it (Recalculate the tax invoice)', null, null];
            } elseif ($r['bill'] && ! $r['bill']->tax_invoice_id) {
                $tax[] = [$taxes->isEmpty() ? 'warn' : 'bad', "{$r['project']->code}: sub-bill {$r['bill']->invoice_no} is not in a tax invoice", '', route('tax-invoices.index', ['month' => $month->format('Y-m'), 'contract' => $contract->id]), 'Tax invoices'];
            }
        }
        $payLines = PaymentReceiptLine::query()->with('receipt')->whereIn('invoice_id', $billsAll->pluck('id'))->get();
        foreach ($taxes as $t) {
            $subs = $billsAll->where('tax_invoice_id', $t->id);
            $sum = $subs->isEmpty() ? '0' : (string) TaxInvoiceBuilder::totals($subs->values(), $contract)->roundedTotal;
            $same = $subs->isNotEmpty() && Exact::of((string) $sum)->compareTo(Exact::of((string) $t->rounded_total)) === 0;
            $tax[] = $same ? ['ok', "Tax invoice {$t->number}: total matches its ".$subs->count().' sub-bill(s)', inr($t->rounded_total), route('tax-invoices.show', $t), 'Open']
                : ['bad', "Tax invoice {$t->number}: total ".inr($t->rounded_total).' does not match its sub-bills ('.inr($sum).')', 'Recalculate the tax invoice', route('tax-invoices.show', $t), 'Open'];
            if ($t->status === 'draft') {
                $money = $subs->contains('status', 'paid') || $payLines->contains(fn ($l) => $subs->contains('id', $l->invoice_id));
                $tax[] = ['warn', "Tax invoice {$t->number} is still Draft".($money ? ' while money is already received' : ''), 'submit it once it is complete', route('tax-invoices.show', $t), 'Open'];
            } else {
                $tax[] = ['ok', "Tax invoice {$t->number} is ".strtolower(TaxInvoice::STATUSES[$t->status] ?? $t->status), $t->invoice_date?->format('d M Y') ?? '', route('tax-invoices.show', $t), 'Open'];
            }
        }

        // ---- 4 Payments
        $pay = [];
        $payRows = [];
        $utrs = $payLines->pluck('receipt')->filter()->unique('id');
        $dupes = $this->duplicateUtrs($utrs);
        $today = CarbonImmutable::today('Asia/Kolkata');
        foreach ($billsAll as $b) {
            $mine = $payLines->where('invoice_id', $b->id);
            $approved = $this->receipts->settled($b);
            $due = $this->receipts->outstanding($b);
            foreach ($mine as $l) {
                $r = $l->receipt;
                $flags = [];
                if ($r->credit_date && $r->credit_date->lt($month)) {
                    $flags[] = 'credit date before the bill month';
                    $pay[] = ['bad', "{$b->invoice_no}: credit date ".$r->credit_date->format('d M Y').' is before the bill month', 'probably a day / month mix-up: correct the payment', route('payments.show', $r), 'Open payment'];
                }
                if ($r->reference() !== '' && isset($dupes[strtoupper($r->reference())])) {
                    $flags[] = 'UTR entered twice';
                }
                if ($r->lines()->count() > 1) {
                    $flags[] = 'shared UTR';
                }
                $payRows[] = ['bill' => $b, 'line' => $l, 'receipt' => $r, 'flags' => $flags];
            }
            if ($mine->isEmpty()) {
                $payRows[] = ['bill' => $b, 'line' => null, 'receipt' => null, 'flags' => []];
            }
            if ($mine->contains(fn ($l) => $l->receipt?->status === 'pending')) {
                $p = $mine->first(fn ($l) => $l->receipt?->status === 'pending')->receipt;
                $pay[] = ['warn', "{$b->invoice_no}: payment entered, waiting for Super Admin approval", 'entered by '.($p->enteredBy?->name ?? '—'), route('payments.show', $p), 'Open payment'];
            }
            if ($b->status === 'paid' || $due->compareTo(Exact::of(Receipts::TOLERANCE)) <= 0 && $approved->isPositive()) {
                $pay[] = ['ok', "{$b->invoice_no}: fully paid", inr((string) Exact::money($approved)).' settled', null, null];
            } elseif ($b->status !== 'draft' && ($b->taxInvoice?->status ?? 'draft') !== 'draft') {
                $from = $b->taxInvoice?->invoice_date ?? $b->invoice_date;
                $days = $from ? (int) CarbonImmutable::parse($from)->diffInDays($today, false) : null;
                $pay[] = [$days !== null && $days > MonthTracker::PAYMENT_DAYS ? 'bad' : 'warn', "{$b->invoice_no}: ".inr((string) Exact::money($due)).' still due'.($days !== null ? " · {$days} days since the bill" : ''), '', route('payments.create', ['contract' => $contract->id, 'bills' => [$b->id]]), 'Enter payment'];
            }
        }
        foreach ($dupes as $ref => $n) {
            $pay[] = ['bad', "UTR / cheque {$ref} is entered on {$n} different payments", 'one bank credit = one payment entry: delete the extra one', route('payments.index'), 'Payments'];
        }
        $shared = $utrs->filter(fn ($r) => $r->lines()->count() > 1);
        foreach ($shared as $r) {
            $pay[] = ['info', 'One payment ('.($r->reference() ?: 'no UTR').') covers '.$r->lines()->count().' sub-bills', 'allowed: one NEFT paying several sub-bills', route('payments.show', $r), 'Open payment'];
        }
        if ($billsAll->isNotEmpty() && $payLines->isEmpty()) {
            $pay[] = ['warn', 'No payment entered yet for this month', '', null, null];
        }

        $sections = ['attendance' => $att, 'sub' => $sub, 'tax' => $tax, 'pay' => $pay];
        $state = fn (array $c) => collect($c)->contains(fn ($x) => $x[0] === 'bad') ? 'bad' : (collect($c)->contains(fn ($x) => $x[0] === 'warn') ? 'warn' : 'ok');

        return [
            'contract' => $contract, 'month' => $month, 'sections' => $sections,
            'states' => array_map($state, $sections),
            'problems' => collect($sections)->flatten(1)->whereIn(0, ['bad'])->count(),
            'waiting' => collect($sections)->flatten(1)->whereIn(0, ['warn'])->count(),
            'people' => $people, 'taxes' => $taxes, 'taxRows' => $taxRows, 'payRows' => $payRows,
            'figures' => [
                'staff' => collect($people)->sum(fn ($p) => count($p['rows'])),
                'staffOk' => collect($people)->sum(fn ($p) => collect($p['rows'])->where('result', 'match')->count()),
                'projects' => $projects->count(), 'billed' => $bills->count(),
                'inTax' => $bills->whereNotNull('tax_invoice_id')->count(),
                'billTotal' => Exact::money($bills->reduce(fn ($c, $b) => $c->plus(Exact::of((string) $b->rounded_total)), Exact::zero())),
                'settled' => Exact::money($bills->reduce(fn ($c, $b) => $c->plus($this->receipts->settled($b)), Exact::zero())),
            ],
        ];
    }

    /** Staff who were on one of the project's posts during the month (as the attendance sheet takes them), not new staff still waiting for approval. */
    private function expected($project, CarbonImmutable $month, CarbonImmutable $end): Collection
    {
        return Employee::query()->with('post')->whereIn('post_id', $project->posts()->pluck('id'))
            ->where(fn ($q) => $q->whereIn('status', ['active', 'notice'])->orWhere(fn ($w) => $w->where('status', 'inactive')->whereNotNull('exit_date')))
            ->where(fn ($q) => $q->whereNull('exit_date')->orWhere('exit_date', '>=', $month->toDateString()))
            ->where(fn ($q) => $q->whereNull('joining_date')->orWhere('joining_date', '<=', $end->toDateString()))
            ->orderBy('emp_code')->get();
    }

    /** UTR / cheque numbers of these receipts that appear on more than one payment of the agency. @return array<string,int> */
    private function duplicateUtrs(Collection $receipts): array
    {
        $refs = $receipts->map(fn ($r) => strtoupper(trim($r->reference())))->filter()->unique()->values();
        if ($refs->isEmpty()) {
            return [];
        }
        $all = PaymentReceipt::query()->where(fn ($q) => $q->whereIn('utr_no', $refs)->orWhereIn('cheque_no', $refs))->get()
            ->groupBy(fn ($r) => strtoupper(trim($r->reference())));

        return $all->filter(fn ($g, $k) => $refs->contains($k) && $g->count() > 1)->map->count()->all();
    }

    /**
     * One line per project in a Month Check column (owner, 8 Dec 2026): checks whose text starts with the same
     * "CODE: " are joined, the worst colour shown, and the button of the first line that needs work (else the first).
     *
     * @param  array<int, array{0: string, 1: string, 2: ?string, 3: ?string, 4: ?string}>  $checks
     * @return array<int, array{lvl: string, label: ?string, parts: array<int, array{lvl: string, text: string, sub: ?string}>, link: ?string, linkText: ?string}>
     */
    public static function grouped(array $checks): array
    {
        $rank = ['ok' => 0, 'info' => 1, 'warn' => 2, 'bad' => 3];
        $groups = [];
        foreach ($checks as [$lvl, $text, $sub, $link, $linkText]) {
            $label = preg_match('/^([A-Z0-9][A-Za-z0-9\-\/&.() ]{0,30}): (.+)$/su', $text, $m) ? $m[1] : null;
            $key = $label ?? 'line'.count($groups);
            $g = $groups[$key] ?? ['lvl' => $lvl, 'label' => $label, 'parts' => [], 'link' => null, 'linkText' => null];
            $g['parts'][] = ['lvl' => $lvl, 'text' => $label ? $m[2] : $text, 'sub' => $sub];
            if ($rank[$lvl] > $rank[$g['lvl']]) {
                $g['lvl'] = $lvl;
            }
            if ($link && (! $g['link'] || ($rank[$lvl] >= 2 && ! $g['needsWork']))) {
                [$g['link'], $g['linkText']] = [$link, $linkText];
                $g['needsWork'] = $rank[$lvl] >= 2;
            }
            $g['needsWork'] ??= false;
            $groups[$key] = $g;
        }

        return array_values($groups);
    }
}
