<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\GemContract;
use App\Models\Invoice;
use App\Services\Reports\MonthCheck;
use App\Support\WorkingMonth;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Month Check (owner, 7 Dec 2026): one work order + month, employee → attendance → sub-bill → tax invoice → payment. Read only. */
class MonthCheckController extends Controller
{
    public function index(Request $request, MonthCheck $check): View
    {
        Gate::authorize('billing');
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->input('month'))
            ? CarbonImmutable::createFromFormat('!Y-m', $request->input('month'))->startOfMonth() : WorkingMonth::current();
        $agency = $request->integer('agency') ?: null;
        $contracts = GemContract::query()->with('agency:id,code,name', 'client:id,name,short_code')
            ->when($agency, fn ($q, $id) => $q->where('agency_id', $id))->orderBy('contract_no')->get();
        $contract = $contracts->firstWhere('id', $request->integer('contract'))
            // Not chosen: the first work order with a sub-bill this month, else the first one.
            ?? $contracts->firstWhere('id', Invoice::query()->where('month', $month->toDateString())->whereIn('gem_contract_id', $contracts->pluck('id'))->orderBy('gem_contract_id')->value('gem_contract_id'))
            ?? $contracts->first();

        return view('month-check.index', [
            'month' => $month, 'agency' => $agency, 'contracts' => $contracts, 'contract' => $contract,
            'agencies' => Agency::query()->orderBy('name')->get(['id', 'name', 'code']),
            'data' => $contract ? $check->build($contract, $month) : null,
        ]);
    }
}
