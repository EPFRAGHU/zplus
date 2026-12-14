<?php

namespace App\Services\Payroll;

use App\Models\SalaryPayment;
use App\Models\SalaryPaymentProject;
use App\Models\TaxInvoice;
use App\Support\Agency\AgencyContext;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use RuntimeException;

/**
 * Salary paid lock (owner, 14 Dec 2026), project by project: once a project's salary for a month is marked paid (alone,
 * with its work order, or with all the projects chosen on the Bank Letter page), that project's attendance, sub-bill,
 * direct bill and the tax invoice holding it can no longer be changed; payments received stay open. A Super Admin can
 * reopen the batch with a reason.
 */
final class SalaryLock
{
    private static function day(CarbonInterface|string $month): string
    {
        return ($month instanceof CarbonInterface ? $month : CarbonImmutable::parse($month))->startOfMonth()->toDateString();
    }

    /** The paid batch that covers this project's month, if any. */
    public static function batchFor(?int $projectId, CarbonInterface|string|null $month): ?SalaryPayment
    {
        if (! $projectId || ! $month) {
            return null;
        }

        return AgencyContext::unscoped(fn () => SalaryPaymentProject::query()->with('payment')->where('project_id', $projectId)
            ->whereDate('month', self::day($month))->first()?->payment);
    }

    public static function isProjectPaid(?int $projectId, CarbonInterface|string|null $month): bool
    {
        return (bool) self::batchFor($projectId, $month)?->isPaid();
    }

    /** @return array<int, int> project ids of the company whose salary of the month is marked paid */
    public static function paidProjectIds(?int $agencyId, CarbonInterface|string|null $month): array
    {
        if (! $agencyId || ! $month) {
            return [];
        }

        return AgencyContext::unscoped(fn () => SalaryPaymentProject::query()->where('agency_id', $agencyId)->whereDate('month', self::day($month))
            ->whereHas('payment', fn ($q) => $q->where('status', 'paid'))->pluck('project_id')->map(fn ($id) => (int) $id)->all());
    }

    /** Any project of the company paid for the month (wage slips can be issued for those). */
    public static function isPaid(?int $agencyId, CarbonInterface|string|null $month): bool
    {
        return self::paidProjectIds($agencyId, $month) !== [];
    }

    /** @return array<int, SalaryPayment> the company's batches of the month, newest first */
    public static function batches(?int $agencyId, CarbonInterface|string $month): array
    {
        return AgencyContext::unscoped(fn () => SalaryPayment::query()->with('projects.project:id,code,gem_contract_id', 'markedBy:id,name')
            ->where('agency_id', $agencyId)->whereDate('month', self::day($month))->latest('id')->get()->all());
    }

    public static function message(CarbonInterface|string $month, ?string $what = null): string
    {
        $m = ($month instanceof CarbonInterface ? $month : CarbonImmutable::parse($month))->format('F Y');

        return 'The salary for '.$m.($what ? ' of '.$what : '').' is marked paid, so it is locked: attendance and bills cannot be changed (payments received can still be entered). A Super Admin can reopen it on the Bank Letter page.';
    }

    /** @throws RuntimeException when one of the projects is locked for the month */
    public static function assertProjectsOpen(iterable $projectIds, CarbonInterface|string|null $month): void
    {
        foreach ($projectIds as $id) {
            if (self::isProjectPaid((int) $id, $month)) {
                throw new RuntimeException(self::message($month, \App\Models\Project::query()->withoutGlobalScopes()->whereKey($id)->value('code')));
            }
        }
    }

    /** @throws RuntimeException */
    public static function assertTaxOpen(TaxInvoice $tax): void
    {
        self::assertProjectsOpen($tax->subBills()->pluck('project_id')->all(), $tax->month);
    }
}
