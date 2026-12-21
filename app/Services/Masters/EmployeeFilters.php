<?php

namespace App\Services\Masters;

use App\Http\Controllers\EmployeeController;
use App\Models\Agency;
use App\Models\Client;
use App\Models\Employee;
use App\Models\GemContract;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * The Employees page filters, shared (owner, 21 Dec 2026): status, agency, client, work order, project, bank details,
 * used in bills and search - also on Employee Management, Statutory deductions, Register of wages and Clients.
 */
final class EmployeeFilters
{
    /** Filters that pick employees (the reports narrow their rows to these people). */
    public const PEOPLE = ['status', 'client', 'bank', 'use', 'q', 'leave', 'pi', 'post'];

    /** Leave tabs (owner, 21 Dec 2026): on leave today, or back from a leave (rejoining date entered). */
    public const LEAVE = ['on_leave' => 'On leave', 'rejoined' => 'Rejoined'];

    public static function leaveScope(Builder $q, ?string $leave): Builder
    {
        $today = now()->toDateString();

        return match ($leave) {
            // same rule as EmployeeLeave::covers(): until the day before rejoining, else until the "to" date (open = still on leave)
            'on_leave' => $q->whereHas('leaves', fn ($l) => $l->where('from_date', '<=', $today)
                ->where(fn ($w) => $w->where(fn ($r) => $r->whereNotNull('rejoin_date')->where('rejoin_date', '>', $today))
                    ->orWhere(fn ($r) => $r->whereNull('rejoin_date')->where(fn ($t) => $t->whereNull('to_date')->orWhere('to_date', '>=', $today))))),
            'rejoined' => $q->whereHas('leaves', fn ($l) => $l->whereNotNull('rejoin_date')->where('rejoin_date', '<=', $today)),
            default => $q,
        };
    }

    /** @return array{on_leave: int, rejoined: int} counts for the tabs, with the other filters applied */
    public static function leaveCounts(Builder $base): array
    {
        return ['on_leave' => self::leaveScope(clone $base, 'on_leave')->count(), 'rejoined' => self::leaveScope(clone $base, 'rejoined')->count()];
    }

    public static function apply(Builder $q, Request $r, bool $withStatus = true): Builder
    {
        $q->when($r->integer('agency'), fn ($q, $id) => $q->where('agency_id', $id))
            ->when($r->integer('client'), fn ($q, $id) => $q->where('client_id', $id))
            ->when($r->string('q')->trim()->value(), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$s}%")->orWhere('emp_code', 'like', "%{$s}%")->orWhere('mobile', 'like', "%{$s}%")))
            ->when($r->integer('contract'), fn ($q, $id) => $q->whereHas('post.project', fn ($p) => $p->where('gem_contract_id', $id)))
            ->when($r->integer('project'), fn ($q, $id) => $q->whereHas('post', fn ($p) => $p->where('project_id', $id)))
            // Project In-charge / post (owner, 21 Dec 2026)
            ->when($r->integer('pi'), fn ($q, $id) => $q->whereHas('post.project', fn ($p) => $p->where('project_incharge_id', $id)))
            ->when(\App\Support\Filters\ExtraFilters::post($r), fn ($q, $d) => $q->whereHas('post', fn ($p) => \App\Support\Filters\ExtraFilters::designationIs($p, $d)))
            ->when($r->string('bank')->value() === 'problem', fn ($q) => $q->whereIn('id', EmployeeController::bankMissingIds(clone $q)))
            ->when($r->string('use')->value() === 'unused', fn ($q) => EmployeeUsage::onlyUnused($q))
            ->when($r->string('use')->value() === 'used', fn ($q) => EmployeeUsage::onlyUsed($q))
            ->when($r->string('use')->value() === 'duplicate', fn ($q) => EmployeeUsage::onlyDuplicateNames($q))
            ->when($r->string('use')->value() === 'same_account', fn ($q) => $q->whereIn('id', array_keys(SameAccount::sharedMap())));
        if ($withStatus) {
            $q->when($r->string('status')->value(), fn ($q, $s) => $q->where('status', $s));
            self::leaveScope($q, $r->query('leave'));
        }

        return $q;
    }

    /** Employee ids the people-filters allow, or null when none of them is set (reports then show everyone). */
    public static function ids(Request $r): ?array
    {
        if (! collect(self::PEOPLE)->contains(fn ($k) => filled($r->query($k)))) {
            return null;
        }
        $q = Employee::query();
        $q->when($r->integer('client'), fn ($q, $id) => $q->where('client_id', $id));
        $only = new Request(array_intersect_key($r->query(), array_flip(['status', 'bank', 'use', 'q', 'leave', 'pi', 'post'])));

        return self::apply($q, $only)->pluck('id')->all();
    }

    /** Counts per status for the tabs, with every other filter applied. */
    public static function statusCounts(Request $r): Collection
    {
        return self::apply(Employee::query(), $r, false)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
    }

    /** Drop-down lists (agency-scoped through the models). */
    public static function options(): array
    {
        return [
            'agencies' => Agency::query()->orderBy('name')->get(['id', 'name']),
            'clients' => Client::query()->orderBy('name')->get(['id', 'agency_id', 'name']),
            'contracts' => GemContract::query()->with('client:id,name,short_code')->orderBy('bid_no')->orderBy('contract_no')->get(['id', 'agency_id', 'client_id', 'bid_no', 'contract_no']),
            'projects' => Project::query()->with('contract:id,agency_id,client_id')->orderBy('name')->get(['id', 'gem_contract_id', 'code', 'name']),
        ];
    }
}
