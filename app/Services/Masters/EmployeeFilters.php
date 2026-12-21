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
    public const PEOPLE = ['status', 'client', 'bank', 'use', 'q'];

    public static function apply(Builder $q, Request $r, bool $withStatus = true): Builder
    {
        $q->when($r->integer('agency'), fn ($q, $id) => $q->where('agency_id', $id))
            ->when($r->integer('client'), fn ($q, $id) => $q->where('client_id', $id))
            ->when($r->string('q')->trim()->value(), fn ($q, $s) => $q->where(fn ($w) => $w
                ->where('name', 'like', "%{$s}%")->orWhere('emp_code', 'like', "%{$s}%")->orWhere('mobile', 'like', "%{$s}%")))
            ->when($r->integer('contract'), fn ($q, $id) => $q->whereHas('post.project', fn ($p) => $p->where('gem_contract_id', $id)))
            ->when($r->integer('project'), fn ($q, $id) => $q->whereHas('post', fn ($p) => $p->where('project_id', $id)))
            ->when($r->string('bank')->value() === 'problem', fn ($q) => $q->whereIn('id', EmployeeController::bankMissingIds(clone $q)))
            ->when($r->string('use')->value() === 'unused', fn ($q) => EmployeeUsage::onlyUnused($q))
            ->when($r->string('use')->value() === 'used', fn ($q) => EmployeeUsage::onlyUsed($q))
            ->when($r->string('use')->value() === 'duplicate', fn ($q) => EmployeeUsage::onlyDuplicateNames($q))
            ->when($r->string('use')->value() === 'same_account', fn ($q) => $q->whereIn('id', array_keys(SameAccount::sharedMap())));
        if ($withStatus) {
            $q->when($r->string('status')->value(), fn ($q, $s) => $q->where('status', $s));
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
        $only = new Request(array_intersect_key($r->query(), array_flip(['status', 'bank', 'use', 'q'])));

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
