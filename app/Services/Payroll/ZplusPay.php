<?php

namespace App\Services\Payroll;

use App\Models\AttendanceSheet;
use App\Models\WageExtra;
use App\Models\WageRule;
use App\Models\WageRulePost;
use App\Support\Money;
use App\Support\Statutory;
use Illuminate\Support\Collection;

/**
 * Pay of one attendance month under a Z Plus work order pay rule (owner, 9 Dec 2026). Man-day working, no work no pay,
 * everything pro rata. Per employee, amounts in paise; to the paisa as in the owner's wage sheets (pay_paise, the default),
 * or every amount rounded to the rupee:
 *
 *   days paid   = days present, at most days in month − 4 when the rule says so (26 / 27); duties above one a day
 *                 (codes 2 / 3) are added on top of the capped days (owner, 20 Dec 2026)
 *   basic       = rate × days paid (daily rate) or monthly rate ÷ days in month × days paid (monthly rate)
 *   extra hours = hours (at most the rule's maximum) × hourly rate                       CPWD BBSR ₹114.75, 50 h
 *                 or, at double rate, × day rate ÷ 4 (twice the rate of an 8-hour day)  ASI
 *   bonus       = days paid × bonus a day (CRPF ₹57.72), or the post's monthly bonus ÷ 26 × days paid (at most 26; OCC)
 *   allowance   = the post's monthly allowance ÷ 26 × days paid (at most 26; OCC)
 *   EPF 12%     = on basic (up to the EPF ceiling), on days paid × ₹ a day (CRPF ₹500) or on a fixed wage for 26 days,
 *                 pro rata (CPWD ₹15,000); if switched on
 *   ESIC 0.75%  = on basic + extra hours; if switched on (whole rupees: EPF to the nearest rupee, ESIC rounded up)
 *   TDS 2%      = on basic + extra hours, only when the rule has TDS on (owner: off) and the employee too
 *   recovery    = entered by the owner for the month; taken from the salary and kept by the agency (the bill is not changed)
 *   net paid    = basic + extra hours + bonus + allowance − EPF − ESIC − TDS − recovery
 */
final class ZplusPay
{
    /** @return Collection<int, array> the SalaryPayoutSheet line keys plus basic, extra, bonus, allowance, recovery … */
    public function lines(AttendanceSheet $sheet, WageRule $rule): Collection
    {
        $sheet->loadMissing('entries.employee.post', 'project.contract');
        $month = $sheet->month;
        $daysInMonth = $month->daysInMonth;
        $maxH = $rule->day_cap ? WageRule::maxDays($month) * 100 : null;
        $contractDaily = $sheet->project->contract->isDaily();
        $ceiling = Statutory::epfCeiling($month);
        $postRules = WageRulePost::query()->whereIn('post_id', $sheet->entries->pluck('employee.post_id')->filter()->unique())->get()->keyBy('post_id');
        $extras = WageExtra::query()->where('attendance_sheet_id', $sheet->id)->get()->keyBy('employee_id');
        $paise = $rule->pay_paise ?? true;
        $r = fn (int $v) => $paise ? $v : Money::roundToRupee($v);
        $nearest = fn (int $v) => $paise ? $v : $this->nearest($v);
        $up = fn (int $v) => $paise ? $v : $this->up($v);

        return $sheet->entries->sortBy('employee.name')->values()->map(function ($entry) use ($rule, $maxH, $daysInMonth, $contractDaily, $ceiling, $postRules, $extras, $r, $nearest, $up) {
            $e = $entry->employee;
            $attendedH = Money::scaled(number_format((float) $entry->paid_days, 2, '.', ''), 2);
            // Cap on days (26 / 27), duties above one a day paid on top (owner, 20 Dec 2026: 26 days, 45 duties → 45)
            $duties = \App\Services\Attendance\AttendanceCodes::duties((array) $entry->codes);
            $extraH = min($duties['extra'] * 100, $attendedH);
            $daysH = $maxH === null ? $attendedH : min($attendedH - $extraH, $maxH) + $extraH;
            $rate = Money::toPaise($e->rate());
            $daily = $contractDaily || $e->post?->man_day_rate;
            $basic = $r($daily ? Money::mulDiv($rate, $daysH, 100) : Money::mulDiv($rate, $daysH, $daysInMonth * 100));

            $x = $extras->get($e->id);
            $hoursH = 0;
            $extra = 0;
            $double = $rule->extra_hour_mode === 'double';
            if (($double || $rule->extra_hour_rate !== null) && $x) {
                $hoursH = Money::scaled(number_format((float) $x->extra_hours, 2, '.', ''), 2);
                if ($rule->extra_hours_max !== null) {
                    $hoursH = min($hoursH, $rule->extra_hours_max * 100);
                }
                $hourRate = $double ? self::doubleHourRate($e->rate(), $daily, $daysInMonth) : Money::toPaise((string) $rule->extra_hour_rate);
                $extra = $r(Money::mulDiv($hourRate, $hoursH, 100));
            }

            $pr = $e->post_id ? $postRules->get($e->post_id) : null;
            $base26 = min($daysH, WageRulePost::BASE_DAYS * 100);
            $bonus = $rule->bonus_per_day !== null ? $r(Money::mulDiv(Money::toPaise((string) $rule->bonus_per_day), $daysH, 100)) : 0;
            if ($pr?->bonus_monthly !== null) {
                $bonus += $r(Money::mulDiv(Money::toPaise((string) $pr->bonus_monthly), $base26, WageRulePost::BASE_DAYS * 100));
            }
            $allowance = $pr?->allowance_monthly !== null ? $r(Money::mulDiv(Money::toPaise((string) $pr->allowance_monthly), $base26, WageRulePost::BASE_DAYS * 100)) : 0;

            $wages = $basic + $extra;
            $epfBase = self::epfBase($rule, $basic, $daysH, $ceiling);
            $epf = $e->pf_applicable ? $nearest(Money::percent($epfBase, Statutory::EMPLOYEE_EPF_PERCENT)) : 0;
            $esic = $e->esic_applicable ? $up(Money::percent($wages, Statutory::EMPLOYEE_ESIC_PERCENT)) : 0;
            $tds = ($rule->tds ?? false) && ($e->tds_applicable ?? true) ? $nearest(Money::percent($wages, Statutory::TDS_PERCENT)) : 0;
            $before = $wages + $bonus + $allowance - $epf - $esic - $tds;
            $recovery = min((int) ($x?->recovery ?? 0), max($before, 0));

            return [
                'entry' => $entry, 'employee' => $e, 'paid_days' => number_format($daysH / 100, 1, '.', ''), 'attended_days' => number_format($attendedH / 100, 1, '.', ''),
                'rate' => $e->rate(), 'daily' => $daily, 'basic' => $basic, 'extra_hours' => number_format($hoursH / 100, 2, '.', ''), 'extra' => $extra,
                'bonus' => $bonus, 'allowance' => $allowance, 'earned' => $wages, 'epf_base' => $epfBase,
                'epf' => $epf, 'esic' => $esic, 'tds' => $tds, 'recovery' => $recovery, 'recovery_reason' => $x?->recovery_reason,
                'net' => $before - $recovery,
            ];
        });
    }

    /** EPF wage of one person, in paise: wages up to the ceiling, days × ₹ a day (CRPF), or a fixed wage for 26 days pro rata (CPWD). */
    public static function epfBase(WageRule $rule, int $basic, int $daysH, \Brick\Math\BigRational $ceiling): int
    {
        return match (true) {
            $rule->epf_base === 'per_day' && $rule->epf_per_day !== null => Money::mulDiv(Money::toPaise((string) $rule->epf_per_day), $daysH, 100),
            $rule->epf_base === 'fixed' && $rule->epf_fixed !== null => Money::mulDiv(Money::toPaise((string) $rule->epf_fixed), min($daysH, WageRulePost::BASE_DAYS * 100), WageRulePost::BASE_DAYS * 100),
            default => Statutory::epfBase($basic, $ceiling),
        };
    }

    /** Double-rate hour, in paise: day rate ÷ 4 (= 2 × day rate ÷ 8 hours), as in the ASI wage sheet; a monthly rate is first made a day rate. */
    public static function doubleHourRate(string $rate, bool $daily, int $daysInMonth): int
    {
        $day = $daily ? Money::toPaise($rate) : Money::mulDiv(Money::toPaise($rate), 1, $daysInMonth);

        return Money::mulDiv($day, 1, 4);
    }

    private function nearest(int $paise): int
    {
        return intdiv($paise + 50, 100) * 100;
    }

    private function up(int $paise): int
    {
        return intdiv($paise + 99, 100) * 100;
    }
}
