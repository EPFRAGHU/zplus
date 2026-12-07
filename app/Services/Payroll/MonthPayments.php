<?php

namespace App\Services\Payroll;

use App\Models\AttendanceEntry;
use App\Models\AttendanceSheet;
use App\Models\InvoiceLine;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Month-wise attendance and pay for many employees at once (owner, 7 Dec 2026): the same figures as the employee's
 * page, the salary payout sheet and the bank letter (net = earned − EPF − ESIC − TDS, whole rupees). Display only;
 * agency-scoped through the sheets.
 */
final class MonthPayments
{
    public function __construct(private readonly SalaryPayoutSheet $payouts) {}

    /**
     * @param  array{contract?:?int,project?:?int,employee?:?int}  $filters
     * @return Collection<int, array{sheet:AttendanceSheet,entry:AttendanceEntry,employee:mixed,codes:Collection,pay:?array,bill:?InvoiceLine}>
     */
    public function rows(CarbonImmutable $from, CarbonImmutable $to, array $filters = []): Collection
    {
        $sheets = AttendanceSheet::query()->with('project.contract', 'invoice')
            ->whereBetween('month', [$from->startOfMonth()->toDateString(), $to->startOfMonth()->toDateString()])
            ->when($filters['project'] ?? null, fn ($q, $id) => $q->where('project_id', $id))
            ->when($filters['contract'] ?? null, fn ($q, $id) => $q->whereHas('project', fn ($p) => $p->where('gem_contract_id', $id)))
            ->get();
        $entries = AttendanceEntry::query()->with('employee.post.project', 'employee.agency')->whereIn('attendance_sheet_id', $sheets->pluck('id'))
            ->when($filters['employee'] ?? null, fn ($q, $id) => $q->where('employee_id', $id))
            ->get()->filter(fn ($e) => $e->employee);
        $bills = InvoiceLine::query()->with('invoice:id,invoice_no,attendance_sheet_id')
            ->whereIn('invoice_id', $sheets->pluck('invoice.id')->filter())->get()
            ->keyBy(fn ($l) => $l->invoice->attendance_sheet_id.'-'.$l->employee_id);
        // Pay worked out once per locked sheet, exactly as on the salary payout sheet.
        $pay = $sheets->filter(fn ($s) => $s->isLocked())->mapWithKeys(fn ($s) => [$s->id => $this->payouts->lines($s)->keyBy(fn ($l) => $l['employee']->id)]);
        $byId = $sheets->keyBy('id');

        return $entries->map(function ($entry) use ($byId, $pay, $bills) {
            $sheet = $byId[$entry->attendance_sheet_id];

            return ['sheet' => $sheet, 'entry' => $entry, 'employee' => $entry->employee,
                'codes' => collect($entry->codes ?? [])->filter()->countBy()->sortDesc(),
                'pay' => $pay[$sheet->id][$entry->employee_id] ?? null,
                'bill' => $bills[$sheet->id.'-'.$entry->employee_id] ?? null];
        })->sortBy([fn ($a, $b) => strcmp($b['sheet']->month->format('Y-m'), $a['sheet']->month->format('Y-m')),
            fn ($a, $b) => strnatcasecmp((string) $a['employee']->emp_code, (string) $b['employee']->emp_code)])->values();
    }

    /** Totals in paise over the rows that have pay (locked months). */
    public static function totals(Collection $rows): array
    {
        return collect(['earned', 'epf', 'esic', 'tds', 'net'])->mapWithKeys(fn ($k) => [$k => $rows->sum(fn ($r) => $r['pay'][$k] ?? 0)])->all();
    }
}
