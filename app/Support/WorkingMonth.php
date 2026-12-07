<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * The month every month page opens on (owner, 7 Dec 2026): the signed-in user's pinned month, else last month.
 * A month in the address (?month=) always wins; this is only the default.
 */
final class WorkingMonth
{
    public static function pinned(): ?CarbonImmutable
    {
        $value = auth()->user()?->pinned_month;

        return $value ? CarbonImmutable::parse($value)->startOfMonth() : null;
    }

    public static function current(): CarbonImmutable
    {
        return self::pinned() ?? CarbonImmutable::now('Asia/Kolkata')->subMonthNoOverflow()->startOfMonth();
    }

    public static function key(): string
    {
        return self::current()->format('Y-m');
    }

    /** First month (April) of the financial year the month falls in. */
    public static function fyStart(CarbonImmutable $month): CarbonImmutable
    {
        $year = $month->month >= 4 ? $month->year : $month->year - 1;

        return CarbonImmutable::create($year, 4, 1)->startOfMonth();
    }
}
