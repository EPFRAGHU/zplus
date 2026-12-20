<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\Client;
use App\Models\GemContract;
use App\Models\Post;
use App\Models\Project;
use App\Services\Masters\QuickPostCreator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PostController extends Controller
{
    /** All posts across agencies, clients and projects. */
    public function index(Request $request): View
    {
        $agencyId = $request->integer('agency') ?: null;
        $clientId = $request->integer('client') ?: null;
        $posts = Post::query()->with(['project.contract.agency', 'project.contract.client', 'activeEmployees' => fn ($q) => $q->orderBy('name'), 'replaceable', 'waitingStaff'])->withCount('activeEmployees')
            ->whereHas('project.contract', fn ($q) => $q
                ->when($agencyId, fn ($c) => $c->where('agency_id', $agencyId))
                ->when($clientId, fn ($c) => $c->where('client_id', $clientId)))
            ->when($request->integer('contract'), fn ($q, $id) => $q->whereHas('project', fn ($p) => $p->where('gem_contract_id', $id)))
            ->when($request->integer('project'), fn ($q, $id) => $q->where('project_id', $id))
            ->get()
            // Post-wise filter (owner, 22 Nov 2026): one designation across every project, spaces and case ignored.
            ->when($request->string('post')->trim()->value(), fn ($c, $d) => $c->filter(fn ($p) => self::postKey($p->designation) === self::postKey($d)))
            ->sortBy(fn ($p) => $p->project->contract->agency->name.'|'.$p->project->contract->client->name.'|'.$p->project->name.'|'.$p->designation)->values();

        $designations = Post::query()->pluck('designation')->groupBy(fn ($d) => self::postKey($d))->map->first()->sort()->values();

        // Tabs in the Work Orders style (owner, 23 Nov 2026): all posts, posts with vacancies, fully filled posts.
        $counts = ['all' => $posts->count(), 'vacant' => $posts->filter(fn ($p) => $p->active_employees_count < $p->capacity())->count()];
        $counts['filled'] = $counts['all'] - $counts['vacant'];
        // More staff placed than sanctioned (owner, 22 Nov 2026): highlighted in red and given a tab of their own.
        $counts['over'] = $posts->filter(fn ($p) => $p->active_employees_count > $p->capacity())->count();
        $tab = in_array($request->input('tab'), ['vacant', 'filled', 'over'], true) ? $request->input('tab') : 'all';
        $figures = ['posts' => $posts->count(), 'projects' => $posts->pluck('project_id')->unique()->count(),
            'sanctioned' => $posts->sum(fn ($p) => $p->capacity()), 'filled' => $posts->sum(fn ($p) => min($p->active_employees_count, $p->capacity()))];
        $figures['over'] = $posts->sum(fn ($p) => max(0, $p->active_employees_count - $p->capacity()));
        $posts = match ($tab) {
            'vacant' => $posts->filter(fn ($p) => $p->active_employees_count < $p->capacity())->values(),
            'filled' => $posts->filter(fn ($p) => $p->active_employees_count >= $p->capacity())->values(),
            'over' => $posts->filter(fn ($p) => $p->active_employees_count > $p->capacity())->values(),
            default => $posts,
        };

        return view('posts.index', ['posts' => $posts, 'agencyId' => $agencyId, 'clientId' => $clientId, 'designations' => $designations,
            'counts' => $counts, 'tab' => $tab, 'figures' => $figures, 'workingAgency' => \App\Support\Agency\AgencyContext::agency(),
            'post' => $request->string('post')->trim()->value()] + self::pickerData());
    }

    /** Same post whatever the spacing or capitals, e.g. "Project Technical Support-II" and "project technical  support-II". */
    public static function postKey(string $designation): string
    {
        return mb_strtoupper(preg_replace('/\s+/', ' ', trim($designation)));
    }

    /** "Add new post" window: creates the contract and project too when asked. Answers JSON for the window, or redirects. */
    public function quickStore(Request $request, QuickPostCreator $creator): JsonResponse|RedirectResponse
    {
        Gate::authorize('manage-masters');
        $data = $request->validate([
            'agency_id' => ['required', new \App\Rules\ExistsInMyAgency(\App\Models\Agency::class)],
            'client_id' => ['required', new \App\Rules\ExistsInMyAgency(\App\Models\Client::class)],
            'contract_mode' => ['required', Rule::in(['existing', 'new'])],
            'gem_contract_id' => ['required_if:contract_mode,existing', 'nullable', new \App\Rules\ExistsInMyAgency(\App\Models\GemContract::class)],
            'bid_no' => ['required_if:contract_mode,new', 'nullable', 'string', 'max:40'],
            'contract_no' => ['required_if:contract_mode,new', 'nullable', 'string', 'max:40', 'unique:gem_contracts,contract_no'],
            'billing_type' => ['nullable', Rule::in(['monthly', 'daily'])],
            'project_mode' => ['required', Rule::in(['existing', 'new'])],
            'project_id' => ['required_if:project_mode,existing', 'nullable', new \App\Rules\ExistsInMyAgency(\App\Models\Project::class)],
            'project_name' => ['required_if:project_mode,new', 'nullable', 'string', 'max:255'],
            'project_code' => ['nullable', \App\Support\Codes::PROJECT_PATTERN, 'max:20'],
            'pi_name' => ['nullable', 'string', 'max:255'],
            'designation' => ['required', 'string', 'max:255'],
            'sanctioned_qty' => ['required', 'integer', 'min:1', 'max:999'],
            'shifts_per_day' => ['nullable', 'integer', 'min:1', 'max:4'],
            'rate' => ['required', 'numeric', 'min:0', 'max:9999999', 'decimal:0,2'],
            'man_day_rate' => ['nullable', 'boolean'],
        ], [
            'client_id.required' => 'Choose the client first.',
            'gem_contract_id.required_if' => 'Choose the GeM contract, or switch to "New contract".',
            'bid_no.required_if' => 'Enter the GeM bid number.',
            'contract_no.required_if' => 'Enter the GeM contract number.',
            'contract_no.unique' => 'A contract with this number already exists. Choose it from the list instead.',
            'project_id.required_if' => 'Choose the project, or switch to "New project".',
            'project_name.required_if' => 'Enter the project name.',
        ]);
        $post = $creator->create($data)->load('project.contract');

        if ($request->expectsJson()) {
            $k = $post->project->contract;

            return response()->json(['post' => [
                'id' => $post->id, 'agency_id' => $k->agency_id, 'client_id' => $k->client_id,
                'label' => $k->contract_no.' · '.$post->label().' (0/'.$post->capacity().' filled)',
            ]], 201);
        }

        return back()->with('status', 'Post added.');
    }

    /** Contracts and projects for the agency/client pickers in the "Add new post" window. */
    public static function pickerData(): array
    {
        return [
            'agencies' => Agency::query()->orderBy('name')->get(),
            'clients' => Client::query()->with('agency')->orderBy('name')->get(),
            'pickContracts' => GemContract::query()->with('client:id,name,short_code')->orderBy('bid_no')->orderBy('contract_no')->get(['id', 'agency_id', 'client_id', 'bid_no', 'contract_no']),
            'pickProjects' => Project::query()->withCount('posts')->orderBy('name')->get(['id', 'gem_contract_id', 'name', 'pi_name']),
        ];
    }

    public function store(Request $request, Project $project): RedirectResponse
    {
        Gate::authorize('manage-masters');
        $project->posts()->create($this->validated($request));

        return back()->with('status', 'Post added.');
    }

    /**
     * Everyone who has held this post, now and earlier, with the months billed for each and their dates (owner, 3 Dec
     * 2026): A who left on 10.11.2026 is listed with November (10 days) and "Inactive from 01.12.2026".
     */
    public function history(Post $post): View
    {
        $post->load('project.contract.agency', 'project.contract.client');
        $lines = \App\Models\InvoiceLine::query()
            ->whereHas('invoice', fn ($q) => $q->where('project_id', $post->project_id))
            // This post's staff, plus earlier lines of this designation (people since moved) not belonging to another post of the project.
            ->where(fn ($q) => $q->whereIn('employee_id', $post->employees()->select('id'))->orWhere(fn ($d) => $d->where('designation', $post->designation)
                ->where(fn ($o) => $o->whereNull('employee_id')->orWhereNotIn('employee_id', \App\Models\Employee::query()
                    ->whereIn('post_id', Post::query()->where('project_id', $post->project_id)->whereKeyNot($post->id)->select('id'))->select('id')))))
            ->with('invoice:id,project_id,month,invoice_no,status')->get()
            ->sortByDesc(fn ($l) => $l->invoice->month->format('Y-m').'-'.$l->invoice_id);
        $ids = $post->employees()->pluck('id')->merge($lines->pluck('employee_id')->filter())->unique();
        $staff = \App\Models\Employee::query()->whereIn('id', $ids)->get()->map(function (\App\Models\Employee $e) use ($post, $lines) {
            $working = in_array($e->status, ['active', 'notice'], true) && (int) $e->post_id === (int) $post->id;
            $left = $e->exit_date && $e->exit_date->lt(now()->startOfDay());

            return ['employee' => $e, 'lines' => $lines->where('employee_id', $e->id)->values(),
                'state' => ! $working ? 'earlier' : ($left ? 'leaving' : 'now'),
                'inactiveFrom' => $e->exit_date?->copy()->addMonthNoOverflow()->startOfMonth(),
                'movedOff' => (int) $e->post_id !== (int) $post->id];
        })->sortBy(fn ($r) => [['now' => 0, 'leaving' => 1, 'earlier' => 2][$r['state']], -($r['employee']->exit_date?->timestamp ?? 0), $r['employee']->name])->values();

        $replacements = \App\Models\PostReplacement::query()->where('post_id', $post->id)->with('oldEmployee', 'newEmployee', 'creator')->latest('last_working_day')->get();

        return view('posts.history', ['post' => $post, 'staff' => $staff, 'replacements' => $replacements,
            'unlinked' => $lines->whereNull('employee_id')->values()]);
    }

    public function update(Request $request, Post $post): RedirectResponse
    {
        Gate::authorize('manage-masters');
        $data = $this->validated($request);
        // Lowering the sanctioned number below the staff already on the post would over-fill it (owner, 22 Nov 2026).
        $taken = app(\App\Services\Masters\PostCapacity::class)->taken($post);
        $newPeople = (int) $data['sanctioned_qty'] * max(1, (int) $data['shifts_per_day']);
        if ($newPeople < $post->capacity() && $newPeople < $taken) {
            return back()->withInput()->withErrors(['sanctioned_qty' => "{$taken} staff are on this post or waiting for approval, so posts × shifts cannot go below {$taken}. Move someone off the post or set them Inactive first."]);
        }
        try {
            $held = app(\App\Services\Approvals\StaffChanges::class)->updatePost($post, $data, $request->user());
        } catch (\RuntimeException $e) {
            return back()->withErrors(['approval' => $e->getMessage()]);
        }

        return back()->with('status', $held ? 'Post saved. The new rate is sent to the owner for approval and applies once approved.' : 'Post saved.');
    }

    public function destroy(Post $post): RedirectResponse
    {
        Gate::authorize('manage-masters');
        if ($post->employees()->exists()) {
            return back()->withErrors(['post' => 'Move or remove the employees on this post first.'])->with('delete_fix', \App\Support\SafeDelete::fixes($post));
        }
        $post->delete();

        return back()->with('status', 'Post removed.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'designation' => ['required', 'string', 'max:255'],
            'sanctioned_qty' => ['required', 'integer', 'min:0', 'max:999'],
            'shifts_per_day' => ['nullable', 'integer', 'min:1', 'max:4'],
            'rate' => ['required', 'numeric', 'min:0', 'max:9999999', 'decimal:0,2'],
            'man_day_rate' => ['nullable', 'boolean'],
            'max_duties' => ['nullable', 'integer', 'min:1', 'max:3'],
            'place' => ['nullable', 'string', 'max:200'],
            'bill_note' => ['nullable', 'string', 'max:200'],
            'ot_rate' => ['nullable', 'numeric', 'min:0', 'max:100000', 'decimal:0,2'],
        ]);
        foreach (['place', 'bill_note', 'ot_rate'] as $k) {
            if (! $request->has($k)) {
                unset($data[$k]);   // shown for Z Plus only
            }
        }
        $data['shifts_per_day'] = (int) ($data['shifts_per_day'] ?? 1) ?: 1;   // man-days (owner, 2 Dec 2026)
        if (! $request->has('max_duties')) {
            unset($data['max_duties']);   // the field shows for Z Plus only; others keep 1
        }
        $data['man_day_rate'] = $request->boolean('man_day_rate');

        return $data;
    }
}
