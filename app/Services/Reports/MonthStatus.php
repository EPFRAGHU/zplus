<?php

namespace App\Services\Reports;

use App\Models\ActivityLog;
use App\Models\AttendanceSheet;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\TaxInvoice;
use Carbon\CarbonImmutable;

/**
 * Pin-month bar (owner, 7 Dec 2026): one colour per month from real data, for the agency being worked on (the agency
 * scope applies to every query here). No "overdue" state (owner's choice).
 *   none    grey   nothing entered and nothing expected (future month, or no running work order)
 *   draft   blue   something still being entered (attendance, sub-bill or tax invoice in draft)
 *   pending amber  waiting: attendance not started / waiting for approval, sub-bill not made, tax invoice not made
 *   done    green  every sub-bill and tax invoice submitted or paid
 */
final class MonthStatus
{
    public const LABELS = ['none' => 'No work', 'draft' => 'Draft', 'pending' => 'Pending', 'done' => 'Done'];

    /** @return list<array{key:string,label:string,status:string,text:string}> twelve months, April to March */
    public function year(CarbonImmutable $fyStart): array
    {
        $from = $fyStart->startOfMonth();
        $to = $from->addMonths(11)->endOfMonth();
        $sheets = AttendanceSheet::query()->whereBetween('month', [$from->toDateString(), $to->toDateString()])
            ->get(['id', 'project_id', 'month', 'status'])->groupBy(fn ($s) => $s->month->format('Y-m'));
        $bills = Invoice::query()->whereBetween('month', [$from->toDateString(), $to->toDateString()])
            ->get(['id', 'attendance_sheet_id', 'tax_invoice_id', 'month', 'status'])->groupBy(fn ($b) => $b->month->format('Y-m'));
        $taxes = TaxInvoice::query()->whereBetween('month', [$from->toDateString(), $to->toDateString()])
            ->get(['id', 'month', 'status'])->groupBy(fn ($t) => $t->month->format('Y-m'));
        $projects = $this->projects();

        $months = [];
        for ($m = $from; $m->lte($to); $m = $m->addMonth()) {
            $key = $m->format('Y-m');
            $figures = $this->figures($m, $sheets->get($key, collect()), $bills->get($key, collect()), $taxes->get($key, collect()), $projects);
            $months[] = ['key' => $key, 'label' => $m->format('M'), 'year' => $m->format('Y'), 'status' => $figures['status'],
                'short' => self::short($figures), 'text' => self::explain($figures)];
        }

        return $months;
    }

    /** Word under the month (owner, 10 Dec 2026): a finished month says Submitted, or Paid once every bill is paid. */
    public static function short(array $f): string
    {
        return match ($f['status']) {
            'done' => $f['bills'] && $f['paid'] === $f['bills'] ? 'Paid' : 'Submitted',
            default => self::LABELS[$f['status']],
        };
    }

    /** Hover text: what keeps the month from being finished. */
    public static function explain(array $f): string
    {
        $why = array_filter([
            $f['sheetDraft'] ? $f['sheetDraft'].' attendance being entered' : null,
            $f['billDraft'] ? $f['billDraft'].' sub-bill'.($f['billDraft'] > 1 ? 's' : '').' in draft' : null,
            $f['taxDraft'] ? $f['taxDraft'].' tax invoice'.($f['taxDraft'] > 1 ? 's' : '').' in draft' : null,
            $f['notStarted'] ? $f['notStarted'].' project'.($f['notStarted'] > 1 ? 's' : '').' not started' : null,
            $f['sheetWaiting'] ? $f['sheetWaiting'].' attendance waiting for approval' : null,
            $f['lockedNoBill'] ? $f['lockedNoBill'].' approved without a sub-bill' : null,
            $f['noTax'] ? $f['noTax'].' sub-bill'.($f['noTax'] > 1 ? 's' : '').' not in a tax invoice' : null,
        ]);

        return self::short($f).($why ? ': '.implode(', ', $why) : '');
    }

    /** Everything the month panel shows. */
    public function detail(CarbonImmutable $month): array
    {
        $month = $month->startOfMonth();
        $sheets = AttendanceSheet::query()->where('month', $month->toDateString())->get(['id', 'project_id', 'month', 'status']);
        $bills = Invoice::query()->where('month', $month->toDateString())->get(['id', 'invoice_no', 'attendance_sheet_id', 'tax_invoice_id', 'month', 'status', 'rounded_total']);
        $taxes = TaxInvoice::query()->where('month', $month->toDateString())->orderBy('number')->get(['id', 'number', 'month', 'status', 'invoice_date', 'rounded_total']);
        $figures = $this->figures($month, $sheets, $bills, $taxes, $this->projects());
        // The items still in draft, by name, so the month can be finished (owner, 10 Dec 2026).
        $codes = Project::query()->whereIn('id', $sheets->pluck('project_id')->all() ?: [0])->pluck('code', 'id');
        $drafts = collect()
            ->merge($sheets->where('status', 'draft')->map(fn ($x) => ['what' => 'Attendance '.($codes[$x->project_id] ?? ''), 'url' => route('attendance.show', $x->id)]))
            ->merge($bills->whereIn('status', ['draft', 'approved'])->map(fn ($b) => ['what' => 'Sub-bill '.$b->invoice_no, 'url' => route('invoices.show', $b->id)]))
            ->merge($taxes->where('status', 'draft')->map(fn ($t) => ['what' => 'Tax invoice '.$t->number, 'url' => route('tax-invoices.show', $t->id)]))
            ->values();

        // History: the latest steps on this month's attendance, sub-bills and tax invoices (ids already agency-scoped).
        $history = ActivityLog::query()
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('subject_type', AttendanceSheet::class)->whereIn('subject_id', $sheets->pluck('id')->all() ?: [0]))
                ->orWhere(fn ($w) => $w->where('subject_type', Invoice::class)->whereIn('subject_id', $bills->pluck('id')->all() ?: [0]))
                ->orWhere(fn ($w) => $w->where('subject_type', TaxInvoice::class)->whereIn('subject_id', $taxes->pluck('id')->all() ?: [0])))
            ->whereIn('action', ['created', 'status', 'updated'])
            ->latest('created_at')->latest('id')->limit(8)->get(['action', 'section', 'subject_label', 'user_name', 'note', 'created_at']);

        return $figures + ['month' => $month, 'taxes' => $taxes, 'history' => $history, 'drafts' => $drafts,
            'billed' => $bills->sum(fn ($b) => (float) $b->rounded_total), 'taxTotal' => $taxes->sum(fn ($t) => (float) $t->rounded_total)];
    }

    private function figures(CarbonImmutable $month, $sheets, $bills, $taxes, $projects): array
    {
        $expected = $projects->filter(fn ($p) => $this->runs($p, $month))->count();
        $started = $sheets->pluck('project_id')->unique()->count();
        $notStarted = $month->lt(CarbonImmutable::now('Asia/Kolkata')->startOfMonth()) ? max(0, $expected - $started) : 0;
        $lockedNoBill = $sheets->where('status', 'locked')->pluck('id')->diff($bills->pluck('attendance_sheet_id'))->count();
        $f = [
            'expected' => $expected, 'notStarted' => $notStarted,
            'sheetDraft' => $sheets->where('status', 'draft')->count(), 'sheetWaiting' => $sheets->where('status', 'submitted')->count(),
            'sheetLocked' => $sheets->where('status', 'locked')->count(), 'lockedNoBill' => $lockedNoBill,
            'bills' => $bills->count(), 'billDraft' => $bills->whereIn('status', ['draft', 'approved'])->count(),
            'billSubmitted' => $bills->where('status', 'submitted')->count(), 'paid' => $bills->where('status', 'paid')->count(),
            'noTax' => $bills->whereNull('tax_invoice_id')->count(),
            'taxCount' => $taxes->count(), 'taxDraft' => $taxes->where('status', 'draft')->count(),
        ];
        $f['status'] = match (true) {
            $f['sheetDraft'] + $f['billDraft'] + $f['taxDraft'] > 0 => 'draft',
            $f['notStarted'] + $f['sheetWaiting'] + $f['lockedNoBill'] + $f['noTax'] > 0 => 'pending',
            $f['bills'] + $f['taxCount'] + $sheets->count() > 0 => 'done',
            default => 'none',
        };

        return $f;
    }

    /** Projects of running work orders, with their dates, to know which months need attendance. */
    private function projects()
    {
        return Project::query()->with('contract:id,start_date,end_date,status')->get(['id', 'gem_contract_id']);
    }

    private function runs(Project $p, CarbonImmutable $month): bool
    {
        $c = $p->contract;
        if (! $c || $c->status === 'closed' || ! $c->start_date) {
            return false;
        }

        return $c->start_date->lte($month->endOfMonth()) && (! $c->end_date || $c->end_date->gte($month));
    }
}
