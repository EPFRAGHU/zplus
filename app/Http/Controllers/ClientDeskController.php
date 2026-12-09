<?php

namespace App\Http\Controllers;

use App\Models\AttendanceSheet;
use App\Models\Client;
use App\Models\GemContract;
use App\Models\Invoice;
use App\Models\TaxInvoice;
use App\Support\WorkingMonth;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Client desk (owner, 9 Dec 2026): choose a client (ASI, BJB College, CPWD …) and a month, and see everything for that
 * client in one place and in the order the work is done: work orders → employees and attendance → register of wages →
 * sub-bills → tax invoice and payment. Each step shows where it stands and links to the page where it is done.
 * Display only: nothing is changed here.
 */
class ClientDeskController extends Controller
{
    public function show(Request $request): View
    {
        Gate::authorize('billing');
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->input('month'))
            ? CarbonImmutable::createFromFormat('!Y-m', $request->input('month'))->startOfMonth()
            : WorkingMonth::current();

        $clients = Client::query()->with('agency:id,code')->withCount('contracts')->orderBy('name')->get();
        $client = $request->integer('client') ? Client::query()->findOrFail($request->integer('client')) : null;

        $orders = collect();
        $totals = null;
        if ($client) {
            $contracts = GemContract::query()->where('client_id', $client->id)
                ->with(['wageRule', 'projects' => fn ($q) => $q->orderBy('code'), 'projects.posts',
                    'projects.employees' => fn ($q) => $q->whereIn('employees.status', ['active', 'notice'])->orderBy('employees.name')])
                ->get()
                // active first, then by project code in natural order (US-I, US-II … US-VII; the same order as the client's own files)
                ->sortBy(fn ($c) => ($c->status === 'active' ? '0' : '1').'|'.($c->projects->first()?->code ?? '~').'|'.$c->contract_no, SORT_NATURAL)->values();
            $projectIds = $contracts->flatMap->projects->pluck('id');
            $sheets = AttendanceSheet::query()->whereIn('project_id', $projectIds)->where('month', $month->toDateString())->get()->keyBy('project_id');
            $bills = Invoice::query()->whereIn('project_id', $projectIds)->where('month', $month->toDateString())->get()->keyBy('project_id');
            $taxes = TaxInvoice::query()->whereIn('gem_contract_id', $contracts->pluck('id'))->where('month', $month->toDateString())->get()->groupBy('gem_contract_id');

            foreach ($contracts as $c) {
                $projects = $c->projects->map(fn ($p) => [
                    'project' => $p,
                    'staff' => $p->employees->count(),
                    'capacity' => $p->posts->sum(fn ($post) => $post->capacity()),
                    'sheet' => $sheets->get($p->id),
                    'bill' => $bills->get($p->id),
                ]);
                $locked = $projects->filter(fn ($r) => $r['sheet']?->status === 'locked')->count();
                $made = $projects->filter(fn ($r) => $r['bill'])->count();
                $tax = $taxes->get($c->id, collect());
                $n = $projects->count();
                $direct = (bool) $c->wageRule;   // Z Plus work order with pay rules: the bill is the tax invoice (owner, 9 Dec 2026)
                $paid = $projects->filter(fn ($r) => $r['bill']?->status === 'paid')->count();
                $orders->push([
                    'direct' => $direct,
                    'contract' => $c, 'projects' => $projects, 'n' => $n, 'locked' => $locked, 'made' => $made, 'tax' => $tax,
                    'staff' => $projects->sum('staff'), 'capacity' => $projects->sum('capacity'),
                    'billed' => $projects->sum(fn ($r) => (float) ($r['bill']?->rounded_total ?? 0)),
                    'steps' => [
                        'order' => $n ? 'done' : 'todo',
                        'attendance' => $n && $locked === $n ? 'done' : ($projects->contains(fn ($r) => $r['sheet']) ? 'wait' : 'todo'),
                        'register' => $locked ? ($locked === $n ? 'done' : 'wait') : 'todo',
                        'bills' => $n && $made === $n ? 'done' : ($made ? 'wait' : 'todo'),
                        'tax' => $direct ? ($made && $paid === $made && $made === $n ? 'done' : ($made ? 'wait' : 'todo'))
                            : ($tax->isEmpty() ? 'todo' : ($tax->every(fn ($t) => $t->status === 'paid') ? 'done' : 'wait')),
                    ],
                ]);
            }
            $active = $orders->filter(fn ($o) => $o['contract']->status === 'active');
            $totals = ['orders' => $orders->count(), 'active' => $active->count(), 'projects' => $orders->sum('n'), 'staff' => $orders->sum('staff'),
                'capacity' => $orders->sum('capacity'), 'locked' => $orders->sum('locked'), 'made' => $orders->sum('made'), 'billed' => $orders->sum('billed')];
        }

        return view('client-desk.show', compact('month', 'clients', 'client', 'orders', 'totals'));
    }
}
