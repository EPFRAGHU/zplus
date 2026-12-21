<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\Project;
use App\Models\ProjectIncharge;
use App\Models\User;
use App\Support\PiAllotment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * PI Allotment: the master of Project In-charges (name, mobile, e-mail), each mapped to one or more projects,
 * which may sit under different work orders. Projects, certificates, bills and the PI login read the PI from here.
 */
class ProjectInchargeController extends Controller
{
    public function index(Request $request): View
    {
        $agencyId = $request->integer('agency') ?: null;
        // Client / work order / project (owner, 21 Dec 2026): only PIs with such a project, and only those projects on the card.
        $scope = ['client' => $request->integer('client') ?: null, 'contract' => $request->integer('contract') ?: null, 'project' => $request->integer('project') ?: null];
        $narrow = fn ($q) => $q->when($scope['client'], fn ($q, $id) => $q->whereHas('contract', fn ($c) => $c->where('client_id', $id)))
            ->when($scope['contract'], fn ($q, $id) => $q->where('gem_contract_id', $id))
            ->when($scope['project'], fn ($q, $id) => $q->whereKey($id));
        $scoped = (bool) array_filter($scope);
        $incharges = ProjectIncharge::query()->with(['agency', 'user', 'projects' => fn ($q) => $narrow($q), 'projects.contract',
            'projects.posts.activeEmployees' => fn ($q) => $q->orderBy('name'),
            'projects.invoices' => fn ($q) => $q->latest('month')->orderBy('invoice_no')])
            ->when($agencyId, fn ($q) => $q->where('agency_id', $agencyId))
            ->when($request->integer('pi'), fn ($q, $id) => $q->whereKey($id))   // one Project In-charge only (owner, 23 Nov 2026)
            ->when($scoped, fn ($q) => $q->whereHas('projects', $narrow))
            ->when($request->string('q')->trim()->value(), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")
                ->orWhere('mobile', 'like', "%{$s}%")->orWhere('email', 'like', "%{$s}%")))
            ->get()->sortBy(fn ($i) => $i->agency->name.'|'.$i->name)->values();
        $counts = ['all' => $incharges->count(), 'active' => $incharges->where('status', 'active')->count(), 'inactive' => $incharges->where('status', '!=', 'active')->count()];
        $tab = in_array($request->input('tab'), ['active', 'inactive'], true) ? $request->input('tab') : 'all';
        if ($tab !== 'all') {
            $incharges = $incharges->filter(fn ($i) => ($i->status === 'active') === ($tab === 'active'))->values();
        }
        // Month picker (owner, 3 Dec 2026): the latest month with a sub-bill of these projects, else last month.
        $projectIds = $incharges->flatMap->projects->pluck('id');
        $latest = $incharges->flatMap->projects->flatMap->invoices->max(fn ($b) => $b->month->format('Y-m'));
        $month = preg_match('/^\d{4}-\d{2}$/', (string) $request->input('month')) ? $request->input('month') : (\App\Support\WorkingMonth::pinned()?->format('Y-m') ?: $latest ?: \App\Support\WorkingMonth::key());
        $monthStart = \Carbon\CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();
        $sheets = \App\Models\AttendanceSheet::query()->whereIn('project_id', $projectIds)->where('month', $monthStart->toDateString())->get()->keyBy('project_id');
        $stats = $incharges->mapWithKeys(fn ($i) => [$i->id => $this->monthStats($i, $monthStart, $sheets)]);
        $unallotted = Project::query()->with('contract.agency')->whereNull('project_incharge_id')->tap($narrow)
            ->when($agencyId, fn ($q) => $q->whereHas('contract', fn ($c) => $c->where('agency_id', $agencyId)))->get();

        return view('incharges.index', ['stats' => $stats, 'month' => $monthStart, 'incharges' => $incharges, 'unallotted' => $request->integer('pi') ? collect() : $unallotted, 'agencyId' => $agencyId,
            'counts' => $counts, 'tab' => $tab, 'workingAgency' => \App\Support\Agency\AgencyContext::agency(),
            'agencies' => Agency::query()->orderBy('name')->get(), 'piId' => $request->integer('pi') ?: null,
            'scope' => $scope,
            'clientOptions' => \App\Models\Client::query()->orderBy('name')->get(['id', 'agency_id', 'name']),
            'contractOptions' => \App\Models\GemContract::query()->orderBy('contract_no')->get(['id', 'agency_id', 'client_id', 'bid_no', 'contract_no']),
            'projectOptions' => Project::query()->with('contract:id,agency_id,client_id')->orderBy('name')->get(['id', 'gem_contract_id', 'code', 'name', 'pi_name']),
            'piOptions' => ProjectIncharge::query()->with('agency')->when($agencyId, fn ($q) => $q->where('agency_id', $agencyId))->orderBy('name')->get(['id', 'name', 'agency_id'])]);
    }

    /**
     * One PI's card figures (owner, 3 Dec 2026): a chip per project (staff on post / places), the filled bar,
     * the chosen month's sub-bills (amount, how many made, status split) and attendance (approved / waiting / not started).
     *
     * @param  \Illuminate\Support\Collection<int, \App\Models\AttendanceSheet>  $sheets
     */
    private function monthStats(ProjectIncharge $i, \Carbon\CarbonImmutable $month, \Illuminate\Support\Collection $sheets): array
    {
        $chips = $i->projects->map(fn ($p) => ['code' => $p->code ?: $p->name, 'name' => $p->name, 'contract' => $p->contract?->contract_no,
            'url' => route('contracts.show', $p->gem_contract_id),
            'staff' => (int) $p->posts->sum(fn ($post) => $post->activeEmployees->count()),
            'places' => (int) $p->posts->sum(fn ($post) => $post->capacity())]);
        $bills = $i->projects->flatMap(fn ($p) => $p->invoices->filter(fn ($b) => $b->month->format('Y-m') === $month->format('Y-m')));
        $amount = $bills->reduce(fn ($t, $b) => $t->plus(\App\Support\Exact::of((string) $b->rounded_total)), \App\Support\Exact::zero());
        $att = ['approved' => 0, 'waiting' => 0, 'entering' => 0, 'none' => 0];
        $attNames = [];
        foreach ($i->projects as $p) {
            $state = match ($sheets[$p->id]->status ?? null) { 'locked' => 'approved', 'submitted' => 'waiting', 'draft' => 'entering', default => 'none' };
            $att[$state]++;
            $attNames[] = ['text' => ($p->code ?: $p->name).' – '.['approved' => 'approved', 'waiting' => 'submitted by PI, waiting for approval', 'entering' => 'being entered', 'none' => 'not started'][$state],
                'url' => route('attendance.index', ['project' => $p->id, 'month' => $month->format('Y-m')]), 'sub' => $p->name];
        }

        return ['chips' => $chips, 'staff' => $chips->sum('staff'), 'places' => $chips->sum('places'),
            'billAmount' => \App\Support\Exact::money($amount), 'billsMade' => $bills->pluck('project_id')->unique()->count(), 'projects' => $i->projects->count(),
            'billStatus' => $bills->countBy('status')->all(), 'att' => $att, 'attNames' => $attNames];
    }

    public function create(Request $request): View
    {
        Gate::authorize('manage-masters');

        return view('incharges.form', $this->formData(new ProjectIncharge(['agency_id' => $request->integer('agency') ?: \App\Support\Agency\AgencyContext::id(), 'status' => 'active'])));
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-masters');
        $incharge = DB::transaction(function () use ($request) {
            $incharge = ProjectIncharge::query()->create($this->validated($request));
            $this->allot($incharge, $request);

            return $incharge;
        });

        return redirect()->route('incharges.index', ['agency' => $incharge->agency_id])->with('status', "{$incharge->name} added to Project In-charge.");
    }

    public function edit(ProjectIncharge $incharge): View
    {
        Gate::authorize('manage-masters');

        return view('incharges.form', $this->formData($incharge));
    }

    public function update(Request $request, ProjectIncharge $incharge): RedirectResponse
    {
        Gate::authorize('manage-masters');
        DB::transaction(function () use ($request, $incharge) {
            $data = $this->validated($request, $incharge);
            if ((int) $data['agency_id'] !== (int) $incharge->agency_id && $incharge->projects()->exists()) {
                throw ValidationException::withMessages(['agency_id' => 'This PI has projects of this agency, so the agency cannot change.']);
            }
            $incharge->update($data);
            $this->allot($incharge, $request);
            PiAllotment::refreshProjects($incharge);
        });

        return redirect()->route('incharges.index', ['agency' => $incharge->agency_id])->with('status', "{$incharge->name} saved.");
    }

    private function formData(ProjectIncharge $incharge): array
    {
        return [
            'incharge' => $incharge,
            'agencies' => Agency::query()->orderBy('name')->get(),
            'projects' => Project::query()->with('contract.client', 'incharge')->get()
                ->sortBy(fn ($p) => $p->contract->contract_no.'|'.$p->name)->groupBy('gem_contract_id'),
            'piUsers' => User::query()->where('role', 'pi')->when(\App\Support\Agency\AgencyContext::id(), fn ($q, $a) => $q->where('agency_id', $a))
                ->orderBy('name')->get(['id', 'name', 'email']),
        ];
    }

    private function validated(Request $request, ?ProjectIncharge $incharge = null): array
    {
        $data = $request->validate([
            'agency_id' => ['required', new \App\Rules\ExistsInMyAgency(Agency::class)],
            'name' => ['required', 'string', 'max:255'],
            'designation' => ['nullable', 'string', 'max:255'],
            'mobile' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'user_id' => ['nullable', Rule::exists('users', 'id')->where('role', 'pi')],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ], ['mobile.regex' => 'Enter a 10-digit mobile number.', 'user_id.exists' => 'Choose a PI login.']);

        // Linking a portal login gives it access to projects, so only those who manage logins (Admin) may change it.
        if (! Gate::allows('manage-users')) {
            unset($data['user_id']);
        } elseif (! empty($data['user_id'])) {
            $loginAgency = User::query()->whereKey($data['user_id'])->value('agency_id');
            if ($loginAgency !== null && (int) $loginAgency !== (int) $data['agency_id']) {
                throw ValidationException::withMessages(['user_id' => 'This PI login belongs to the other agency.']);
            }
        }

        return $data;
    }

    /**
     * Maps the ticked projects to this PI (a project has one PI; ticking it here moves it from its previous PI).
     * Unticked projects of this PI are released. If the PI has a login, its PI-portal projects follow.
     */
    private function allot(ProjectIncharge $incharge, Request $request): void
    {
        $ids = collect($request->input('projects', []))->filter(fn ($v) => is_numeric($v))->map(fn ($v) => (int) $v)->unique();
        $projects = Project::query()->with('contract')->whereKey($ids->all())->get();
        if ($projects->count() !== $ids->count() || $projects->contains(fn ($p) => (int) $p->contract->agency_id !== (int) $incharge->agency_id)) {
            throw ValidationException::withMessages(['projects' => 'Choose only projects of this PI\'s agency.']);
        }

        Project::query()->where('project_incharge_id', $incharge->id)->whereNotIn('id', $ids->all())->get()
            ->each(fn ($p) => $p->update(['project_incharge_id' => null]));
        $projects->each(fn ($p) => $p->update(['project_incharge_id' => $incharge->id, 'pi_name' => $incharge->name, 'pi_designation' => $incharge->designation]));

        if ($incharge->user && Gate::allows('manage-users')) {
            // The PI portal shows exactly the projects allotted here (for this agency).
            $agencyProjects = Project::query()->whereHas('contract', fn ($c) => $c->where('agency_id', $incharge->agency_id))->pluck('id');
            $incharge->user->projects()->detach($agencyProjects->diff($ids)->all());
            $incharge->user->projects()->syncWithoutDetaching($ids->all());
        }
    }

    /** Super Admin: deletes a Project In-charge only when nothing depends on it (owner, 17 Nov 2026). */
    public function destroy(ProjectIncharge $incharge): RedirectResponse
    {
        \Illuminate\Support\Facades\Gate::authorize('delete-masters');
        if ($why = \App\Support\SafeDelete::incharge($incharge)) {
            return back()->withErrors(['delete' => $why])->with('delete_fix', \App\Support\SafeDelete::fixes($incharge));
        }
        $label = $incharge->name;
        $incharge->delete();
        \App\Support\Activity\Activity::log('deleted', null, [], "Project In-charge deleted: {$label}", section: 'Masters', label: $label);

        return redirect()->route('incharges.index')->with('status', "Project In-charge {$label} deleted.");
    }
}
