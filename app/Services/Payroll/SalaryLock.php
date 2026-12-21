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

    /**
     * The bank's batch number (owner, 21 Dec 2026): SBI gives one DCR batch number for a transfer that may cover several
     * "Mark salary paid" entries (different projects, work orders, clients). References are compared trimmed and
     * without regard to capitals or spaces.
     */
    public static function normRef(?string $ref): ?string
    {
        $r = mb_strtoupper(preg_replace('/\s+/', '', (string) $ref));

        return $r === '' ? null : $r;
    }

    /**
     * Paid entries of the company between two months, grouped by bank reference (SBI and NEFT), largest first.
     *
     * @return \Illuminate\Support\Collection<string, array{ref: string, kinds: list<string>, payments: \Illuminate\Support\Collection, employees: int, total_paise: int, projects: int, months: list<string>}>
     */
    public static function referenceGroups(?int $agencyId, CarbonInterface|string $from, CarbonInterface|string|null $to = null): \Illuminate\Support\Collection
    {
        $from = self::day($from);
        $to = $to ? CarbonImmutable::parse(self::day($to))->endOfMonth()->toDateString() : CarbonImmutable::parse($from)->endOfMonth()->toDateString();
        $payments = AgencyContext::unscoped(fn () => SalaryPayment::query()->withCount('projects')->where('status', 'paid')
            ->when($agencyId, fn ($q, $id) => $q->where('agency_id', $id))->whereBetween('month', [$from, $to.' 23:59:59'])->orderBy('paid_on')->get());
        $groups = [];
        foreach ($payments as $p) {
            foreach (['SBI' => $p->sbi_reference, 'NEFT' => $p->neft_reference] as $kind => $raw) {
                if (! ($key = self::normRef($raw))) {
                    continue;
                }
                $g = $groups[$key] ?? ['ref' => trim((string) $raw), 'kinds' => [], 'payments' => collect()];
                $g['kinds'][$kind] = $kind;
                if (! $g['payments']->contains('id', $p->id)) {
                    $g['payments']->push($p);
                }
                $groups[$key] = $g;
            }
        }

        return collect($groups)->map(fn ($g) => $g + ['kinds' => array_values($g['kinds']),
            'employees' => (int) $g['payments']->sum('employees'), 'total_paise' => (int) $g['payments']->sum('total_paise'),
            'projects' => (int) $g['payments']->sum('projects_count'),
            'months' => $g['payments']->map(fn ($p) => $p->month->format('M Y'))->unique()->values()->all()])
            ->sortByDesc('total_paise');
    }

    /** Ids of the paid entries carrying this bank reference (SBI or NEFT). */
    public static function paymentIdsForReference(?int $agencyId, string $ref): array
    {
        $key = self::normRef($ref);
        if (! $key) {
            return [];
        }

        return AgencyContext::unscoped(fn () => SalaryPayment::query()->where('status', 'paid')->when($agencyId, fn ($q, $id) => $q->where('agency_id', $id))
            ->where(fn ($w) => $w->whereNotNull('sbi_reference')->orWhereNotNull('neft_reference'))->get(['id', 'sbi_reference', 'neft_reference'])
            ->filter(fn ($p) => self::normRef($p->sbi_reference) === $key || self::normRef($p->neft_reference) === $key)->pluck('id')->map(fn ($id) => (int) $id)->values()->all());
    }

    /** Earlier references of the company (newest first) to pick from when marking another entry paid. */
    public static function recentReferences(?int $agencyId, string $field, int $limit = 30): array
    {
        return AgencyContext::unscoped(fn () => SalaryPayment::query()->where('status', 'paid')->when($agencyId, fn ($q, $id) => $q->where('agency_id', $id))
            ->whereNotNull($field)->latest('id')->limit(200)->pluck($field)->map(fn ($r) => trim((string) $r))->filter()
            ->unique(fn ($r) => self::normRef($r))->take($limit)->values()->all());
    }
}
