<?php

namespace App\Support;

use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** EPF and ESIC rules shared by bills (employer share) and the salary payout sheet (employee share). */
final class Statutory
{
    public const EMPLOYEE_EPF_PERCENT = '12';
    public const EMPLOYEE_ESIC_PERCENT = '0.75';
    public const TDS_PERCENT = '2';          // TDS on earned salary for staff with TDS switched on; off by default for new staff (owner, 22 Nov 2026)
    public const EPF_WAGE_CEILING = 15000;   // EPF is worked out on wages up to this amount a month (before the change below)
    /** Changes of the EPF wage ceiling: date from which => new ceiling (owner, 2 Dec 2026: Rs 25,000 from 17.09.2026). */
    public const EPF_CEILING_CHANGES = ['2026-09-17' => 25000];
    public const ESIC_WAGE_LIMIT = 21000;    // ESIC covers staff earning up to this amount a month

    /** Ceiling in force on one day. */
    public static function epfCeilingOn(CarbonInterface $day): int
    {
        $ceiling = self::EPF_WAGE_CEILING;
        foreach (self::EPF_CEILING_CHANGES as $from => $value) {
            if ($day->toDateString() >= $from) {
                $ceiling = $value;
            }
        }

        return $ceiling;
    }

    /**
     * EPF wage ceiling for a month, exact. In the month of a change it is split by days (owner, 2 Dec 2026):
     * September 2026 = 15,000 x 16/30 + 25,000 x 14/30. Without a month: the ceiling in force today.
     */
    public static function epfCeiling(?CarbonInterface $month = null): BigRational
    {
        if (! $month) {
            return BigRational::of(self::epfCeilingOn(CarbonImmutable::now('Asia/Kolkata')));
        }
        $start = CarbonImmutable::parse($month->format('Y-m-01'));
        $days = $start->daysInMonth;
        $sum = 0;
        for ($d = 0; $d < $days; $d++) {
            $sum += self::epfCeilingOn($start->addDays($d));
        }

        return BigRational::of($sum)->dividedBy($days);
    }

    /** The ceiling a stored bill was made with (null = bills made before 2 Dec 2026: Rs 15,000). */
    public static function storedCeiling(?string $value): BigRational
    {
        return BigRational::of($value ?: (string) self::EPF_WAGE_CEILING);
    }

    /** "₹25,000" or, for a month split by days, "₹19,666.67 (₹15,000 to 16.09.2026, ₹25,000 from 17.09.2026, by days)". */
    public static function ceilingLabel(BigRational $ceiling, ?CarbonInterface $month = null): string
    {
        $two = (string) $ceiling->toScale(2, RoundingMode::HalfUp);
        $text = '₹'.(str_ends_with($two, '.00') ? number_format((int) $two) : number_format((float) $two, 2));
        if ($month && $ceiling->getDenominator()->isGreaterThan(1)) {
            $start = CarbonImmutable::parse($month->format('Y-m-01'));
            foreach (self::EPF_CEILING_CHANGES as $from => $value) {
                $f = CarbonImmutable::parse($from);
                if ($f->format('Y-m') === $start->format('Y-m')) {
                    $text .= ' (₹'.number_format(self::epfCeilingOn($f->subDay())).' to '.$f->subDay()->format('d.m.Y').', ₹'.number_format($value).' from '.$f->format('d.m.Y').', by days)';
                }
            }
        }

        return $text;
    }

    /** EPF base in paise: earned wages up to the ceiling (the ceiling in force today when none is given). */
    public static function epfBase(int $earnedPaise, ?BigRational $ceiling = null): int
    {
        $ceilingPaise = (int) (string) ($ceiling ?? self::epfCeiling())->multipliedBy(100)->toScale(0, RoundingMode::HalfUp);

        return min($earnedPaise, $ceilingPaise);
    }
}
