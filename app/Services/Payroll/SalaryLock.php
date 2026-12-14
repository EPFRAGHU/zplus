<?php

namespace App\Services\Payroll;

use App\Models\SalaryPayment;
use App\Support\Agency\AgencyContext;
use Carbon\CarbonInterface;
use RuntimeException;

/**
 * Salary paid lock (owner, 14 Dec 2026): once a company's salary for a month is marked paid, that month's attendance,
 * sub-bills, tax invoices and direct bills can no longer be changed; payments received from the client stay open.
 * A Super Admin can reopen the month with a reason.
 */
final class SalaryLock
{
    /** The salary payment of the company and month, paid or reopened (whatever company is being worked on). */
    public static function record(?int $agencyId, CarbonInterface|string|null $month): ?SalaryPayment
    {
        if (! $agencyId || ! $month) {
            return null;
        }
        $day = ($month instanceof CarbonInterface ? $month : \Carbon\CarbonImmutable::parse($month))->startOfMonth()->toDateString();

        return AgencyContext::unscoped(fn () => SalaryPayment::query()->where('agency_id', $agencyId)->whereDate('month', $day)->first());
    }

    public static function isPaid(?int $agencyId, CarbonInterface|string|null $month): bool
    {
        return (bool) self::record($agencyId, $month)?->isPaid();
    }

    public static function message(CarbonInterface|string $month): string
    {
        $m = ($month instanceof CarbonInterface ? $month : \Carbon\CarbonImmutable::parse($month))->format('F Y');

        return "The salary for {$m} is marked paid, so this month is locked: attendance and bills cannot be changed (payments received can still be entered). A Super Admin can reopen the month on the Bank Letter page.";
    }

    /** @throws RuntimeException when the month is locked */
    public static function assertOpen(?int $agencyId, CarbonInterface|string|null $month): void
    {
        if (self::isPaid($agencyId, $month)) {
            throw new RuntimeException(self::message($month));
        }
    }
}
