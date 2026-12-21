<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\Client;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ClientController extends Controller
{
    public function index(Request $request): View
    {
        $clients = Client::query()
            ->with(['agency', 'contracts' => fn ($q) => $q->withCount('projects')->with(['projects.posts' => fn ($p) => $p->withCount('activeEmployees')])->orderBy('bid_no')])
            ->withCount(['contracts', 'employees' => fn ($q) => $q->whereIn('status', ['active', 'notice'])])
            ->when($request->string('q')->trim()->value(), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('gstin', 'like', "%{$s}%")))
            ->when($request->integer('agency'), fn ($q, $id) => $q->where('agency_id', $id))
            // Client / work order / project filters, as on the Employees page (owner, 21 Dec 2026)
            ->when($request->integer('client'), fn ($q, $id) => $q->whereKey($id))
            ->when($request->integer('contract'), fn ($q, $id) => $q->whereHas('contracts', fn ($c) => $c->whereKey($id)))
            ->when($request->integer('project'), fn ($q, $id) => $q->whereHas('contracts.projects', fn ($p) => $p->whereKey($id)))
            // One block per agency: sort by agency name, then client name.
            ->orderByRaw('agency_id is null')
            ->orderBy(Agency::query()->select('name')->whereColumn('agencies.id', 'clients.agency_id'))
            ->orderBy('name')->paginate(50)->withQueryString();

        // Totals for each agency block heading (all of the agency's clients, not just this page).
        $blockTotals = Agency::query()
            ->withCount(['clients', 'contracts', 'employees' => fn ($q) => $q->whereIn('status', ['active', 'notice'])])
            ->get()->keyBy('id');

        // Figure boxes (owner, 26 Nov 2026): for the chosen agency, or both.
        $agencyId = $request->integer('agency') ?: null;
        $kpi = [
            'clients' => Client::query()->when($agencyId, fn ($q, $id) => $q->where('agency_id', $id))->count(),
            'contracts' => \App\Models\GemContract::query()->when($agencyId, fn ($q, $id) => $q->where('agency_id', $id))->count(),
            'active' => \App\Models\GemContract::query()->when($agencyId, fn ($q, $id) => $q->where('agency_id', $id))->where('status', 'active')->count(),
            'employees' => \App\Models\Employee::query()->when($agencyId, fn ($q, $id) => $q->where('agency_id', $id))->whereIn('status', ['active', 'notice'])->count(),
            'sanctioned' => (int) \App\Models\Post::query()->when($agencyId, fn ($q, $id) => $q->whereHas('project.contract', fn ($c) => $c->where('agency_id', $id)))->sum(\Illuminate\Support\Facades\DB::raw(\App\Models\Post::PEOPLE_SQL)),
        ];

        return view('clients.index', ['clients' => $clients, 'agencies' => Agency::query()->orderBy('name')->get(), 'blockTotals' => $blockTotals, 'kpi' => $kpi]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('manage-masters');
        // "Add for the other agency" pre-fills the form from an existing client.
        $from = $request->integer('copy') ? Client::query()->find($request->integer('copy')) : null;
        $client = $from ? $from->replicate(['agency_id']) : new Client(['state_code' => '21', 'payment_term_days' => 30, 'status' => 'active']);
        if (! $from && $request->integer('agency')) {
            $client->agency_id = $request->integer('agency');   // "Add client" from the Agencies page
        }

        return view('clients.form', ['client' => $client, 'agencies' => Agency::query()->orderBy('name')->get(), 'copiedFrom' => $from]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-masters');
        Client::query()->create($this->validated($request));

        return redirect()->route('clients.index')->with('status', 'Client added.');
    }

    public function edit(Client $client): View
    {
        Gate::authorize('manage-masters');

        return view('clients.form', ['client' => $client, 'agencies' => Agency::query()->orderBy('name')->get(),
            'hasContracts' => $client->contracts()->exists()]);
    }

    public function update(Request $request, Client $client): RedirectResponse
    {
        Gate::authorize('manage-masters');
        $data = $this->validated($request, $client);
        if ((int) $data['agency_id'] !== (int) $client->agency_id && $client->contracts()->exists()) {
            return back()->withInput()->withErrors(['agency_id' => 'This client already has GeM contracts under '
                .($client->agency?->name ?? 'its agency').'. Add the client again for the other agency instead.']);
        }
        $client->update($data);

        return redirect()->route('clients.index')->with('status', 'Client saved.');
    }

    private function validated(Request $request, ?Client $client = null): array
    {
        $data = $request->validate([
            'agency_id' => ['required', new \App\Rules\ExistsInMyAgency(\App\Models\Agency::class)],
            'name' => ['required', 'string', 'max:255'],
            'short_code' => ['nullable', \App\Support\Codes::PATTERN, 'max:20',
                Rule::unique('clients')->where('agency_id', $request->input('agency_id'))->ignore($client)],
            'letter_code' => ['nullable', \App\Support\Codes::PATTERN, 'max:20'],
            'addressee' => ['nullable', 'string', 'max:255'],
            'billing_address' => ['nullable', 'string', 'max:1000'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email'],
            'state_code' => ['required', \App\Support\IndianStates::rule()],
            'district' => ['nullable', 'string', 'max:100'],
            'gstin' => ['nullable', 'regex:/^\d{2}[A-Z]{5}\d{4}[A-Z][A-Z\d]Z[A-Z\d]$/'],
            'payment_term_days' => ['required', 'integer', 'min:0', 'max:365'],
            'status' => ['required', Rule::in(['active', 'hold', 'inactive'])],
        ], [
            'agency_id.required' => 'Choose the agency this client works with.',
            'short_code.unique' => 'This agency already has a client with this bill code.',
            'gstin.regex' => 'Enter a 15-character GSTIN, e.g. 21AAAGO1234F1Z5.',
        ]);
        // The owner does not use a client code any more (21 Nov 2026); the column still needs a unique value per agency.
        $data['short_code'] = blank($data['short_code'] ?? null)
            ? ($client?->short_code ?? $this->freeShortCode((int) $data['agency_id'], $data['letter_code'] ?? null, $data['name']))
            : strtoupper($data['short_code']);

        return $data;
    }

    private function freeShortCode(int $agencyId, ?string $letterCode, string $name): string
    {
        $base = strtoupper($letterCode ?: (preg_replace('/[^A-Z0-9]/', '', strtoupper(implode('', array_map(fn ($w) => $w[0] ?? '', preg_split('/\s+/', $name))))) ?: 'CLIENT'));
        $base = substr($base, 0, 12);
        $taken = \App\Support\Agency\AgencyContext::unscoped(fn () => Client::query()->where('agency_id', $agencyId)->pluck('short_code')->all());
        $code = $base;
        for ($i = 2; in_array($code, $taken, true); $i++) {
            $code = $base.'-'.$i;
        }

        return $code;
    }

    /** Super Admin: deletes a client only when nothing depends on it (owner, 17 Nov 2026). */
    public function destroy(Client $client): RedirectResponse
    {
        \Illuminate\Support\Facades\Gate::authorize('delete-masters');
        if ($why = \App\Support\SafeDelete::client($client)) {
            return back()->withErrors(['delete' => $why])->with('delete_fix', \App\Support\SafeDelete::fixes($client));
        }
        $label = $client->name.' ('.$client->short_code.')';
        $client->delete();
        \App\Support\Activity\Activity::log('deleted', null, [], "Client deleted: {$label}", section: 'Masters', label: $label);

        return redirect()->route('clients.index')->with('status', "Client {$label} deleted.");
    }
}
