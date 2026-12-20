<?php

namespace App\Services\Payroll;

use App\Models\AttendanceSheet;
use App\Services\Billing\BillLine;
use App\Services\Billing\GemBillCalculator;
use App\Support\Money;
use App\Support\Statutory;
use Illuminate\Support\Collection;

/**
 * Salary payout (bank transfer) sheet for a locked attendance month.
 *
 * Earned salary is worked out exactly as on the sub-bill (rate x paid days / days in month, or rate x paid days
 * for daily posts, rounded to whole rupees). Employee deductions apply only when switched on for the employee:
 *   EPF 12%    on earned wages up to the EPF wage ceiling of the month (Statutory::epfCeiling), rounded to the nearest rupee
 *   ESIC 0.75% on earned wages, rounded up to the next rupee
 * and, when TDS is switched on for the employee (on by default; owner, 17 Nov 2026):
 *   TDS 2%     on earned wages, rounded to the nearest rupee
 * Net pay = earned − EPF − ESIC − TDS.
 * Work orders with a Z Plus pay rule are worked out by ZplusPay instead (same keys, plus bonus, allowance, recovery …).
 */
final class SalaryPayoutSheet
{
    /** @return Collection<int, array{entry: mixed, employee: mixed, paid_days: string, rate: string, earned: int, epf: int, esic: int, net: int}> amounts in paise */
    public function lines(AttendanceSheet $sheet): Collection
    {
        $sheet->loadMissing('entries.employee.post.project.contract', 'project.contract.wageRule');
        // Z Plus work orders with a pay rule (ASI, CPWD, CRPF, OCC, TBPM …; owner, 9 Dec 2026): day cap, extra hours,
        // bonus, allowance and recovery. Without a rule nothing changes.
        if ($rule = $sheet->project->contract->wageRule) {
            return self::relievers(app(ZplusPay::class)->lines($sheet, $rule), $sheet);
        }
        $daily = $sheet->project->contract->isDaily();
        $days = $sheet->month->daysInMonth;

        $billLines = $sheet->entries->sortBy('employee.name')->values()->map(function ($entry) use ($daily, $days) {
            $paid = number_format((float) $entry->paid_days, 1, '.', '');

            return ($daily || $entry->employee->post?->man_day_rate ? BillLine::daily($entry->employee->name, $entry->employee->rate(), $paid, $entry)
                : BillLine::monthly($entry->employee->name, $entry->employee->rate(), $days, $paid, $entry))
                ->withOvertime(\App\Services\Billing\InvoiceGenerator::otHours($entry), $entry->employee->post?->otRate());   // owner, 21 Dec 2026
        })->all();
        $calc = new GemBillCalculator('0', '0', roundEachPerson: true);   // salaries in whole rupees
        $totals = $daily ? $calc->daily($billLines) : $calc->monthly($billLines);

        $ceiling = Statutory::epfCeiling($sheet->month);   // live: the rule for that month (owner, 2 Dec 2026: from Sept 2026 too)

        return self::relievers(collect($totals->lines)->map(function (BillLine $line) use ($ceiling) {
            $employee = $line->ref->employee;
            $earned = Money::toPaise($line->amount);

            return [
                'entry' => $line->ref, 'employee' => $employee, 'paid_days' => $line->paidDays, 'rate' => $line->rate,
                'ot_hours' => $line->otHours, 'ot_amount' => \App\Support\Money::toPaise(\App\Support\Exact::money($line->otAmount())),
                'earned' => $earned, ...$this->deductions($earned, (bool) $employee->pf_applicable, (bool) $employee->esic_applicable, (bool) ($employee->tds_applicable ?? true), $ceiling),
            ];
        }), $sheet);
    }

    /**
     * Reliever on a guard / housekeeping post (owner, 20 Dec 2026): worked out and shown in the sheet, not paid. The
     * worked-out amounts stay under reliever_earned / reliever_net; earned, deductions and net are 0, so totals, the bank
     * letter, NEFT / DCR files and statutory returns leave the reliever out.
     */
    public static function relievers(Collection $lines, ?AttendanceSheet $sheet = null): Collection
    {
        return self::adminCharges($lines->map(function (array $l) {
            $l['reliever'] = (bool) ($l['employee']->is_reliever ?? false);
            if ($l['reliever']) {
                $l['reliever_earned'] = $l['earned'];
                $l['reliever_net'] = $l['net'];
                foreach (['earned', 'epf', 'esic', 'tds', 'net', 'basic', 'extra', 'bonus', 'allowance', 'recovery'] as $k) {
                    if (array_key_exists($k, $l)) {
                        $l[$k] = 0;
                    }
                }
            }

            return $l;
        }), $sheet);
    }

    /**
     * Admin charges (owner, 21 Dec 2026): the employee's ₹ a month taken from the net salary (never more than the net);
     * the bill is not changed. Key 'admin' in paise. Months whose salary is already marked paid keep what was paid
     * (no admin charges added afterwards).
     */
    public static function adminCharges(Collection $lines, ?AttendanceSheet $sheet = null): Collection
    {
        $paid = $sheet && SalaryLock::isProjectPaid($sheet->project_id, $sheet->month);

        return $lines->map(function (array $l) use ($paid) {
            $want = $paid ? 0 : \App\Support\Money::toPaise(number_format((float) ($l['employee']->admin_charges ?? 0), 2, '.', ''));
            $l['admin'] = min($want, max((int) $l['net'], 0));
            $l['net'] -= $l['admin'];

            return $l;
        });
    }

    /** @return array{epf: int, esic: int, tds: int, net: int} in paise */
    public function deductions(int $earned, bool $epfOn, bool $esicOn, bool $tdsOn = true, ?\Brick\Math\BigRational $epfCeiling = null): array
    {
        $epf = $epfOn ? $this->roundNearest(Money::percent(Statutory::epfBase($earned, $epfCeiling), Statutory::EMPLOYEE_EPF_PERCENT)) : 0;
        $esic = $esicOn ? $this->roundUp(Money::percent($earned, Statutory::EMPLOYEE_ESIC_PERCENT)) : 0;

        $tds = $tdsOn ? $this->roundNearest(Money::percent($earned, Statutory::TDS_PERCENT)) : 0;

        return ['epf' => $epf, 'esic' => $esic, 'tds' => $tds, 'net' => $earned - $epf - $esic - $tds];
    }

    private function roundNearest(int $paise): int
    {
        return intdiv($paise + 50, 100) * 100;
    }

    private function roundUp(int $paise): int
    {
        return intdiv($paise + 99, 100) * 100;
    }
}
