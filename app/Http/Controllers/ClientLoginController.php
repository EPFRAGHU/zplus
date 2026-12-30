<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\LoginEvent;
use App\Models\User;
use App\Rules\ExistsInMyAgency;
use App\Support\Agency\AgencyContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Client viewer logins (owner, 30 Dec 2026): read-only logins for a client's officer, e.g. the ICMR AO. Super Admins and
 * the Accounts makers add, change, switch off and reset them, only for clients of their own company and only this role:
 * every other login stays with the developer (Users page). One login may be linked to several client records, e.g. the
 * SWACHHA and the Z Plus ICMR records: each company ticks its own clients and the other company's links are kept.
 */
class ClientLoginController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('manage-client-logins');
        $clients = Client::query()->with('agency')->orderBy('name')->get();
        $logins = User::query()->where('role', User::CLIENT_ROLE)->whereHas('clients')->with(['clients.agency', 'client.agency'])->orderBy('name')->get();
        $all = AgencyContext::unscoped(fn () => \Illuminate\Support\Facades\DB::table('client_user')->join('clients', 'clients.id', '=', 'client_user.client_id')
            ->join('agencies', 'agencies.id', '=', 'clients.agency_id')->whereIn('client_user.user_id', $logins->pluck('id'))
            ->get(['client_user.user_id', 'clients.name', 'agencies.name as agency'])->groupBy('user_id'));

        return view('client-logins.index', ['logins' => $logins, 'clients' => $clients, 'links' => $all,
            'lastSignIns' => LoginEvent::query()->whereIn('user_id', $logins->pluck('id'))->latest('id')->limit(20)->get()
                ->map(fn ($e) => $e->setRelation('user', $logins->firstWhere('id', $e->user_id)))]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('manage-client-logins');

        return view('client-logins.form', ['login' => new User(['active' => true]), 'ticked' => array_filter([$request->integer('client') ?: null]),
            'clients' => Client::query()->with('agency')->orderBy('name')->get(), 'elsewhere' => collect()]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-client-logins');
        // The same officer already has a client login (e.g. made by the other company): link this company's ticked
        // clients to it instead, so one login switches between both records; its name and password are left as they are.
        $existing = User::query()->where('role', User::CLIENT_ROLE)->where('email', trim((string) $request->input('email')))->first();
        if ($existing) {
            $ids = $request->validate(['clients' => ['required', 'array'], 'clients.*' => ['integer', new ExistsInMyAgency(Client::class)]],
                ['clients.required' => 'Tick at least one client this login may view.'])['clients'];
            $existing->clients()->syncWithoutDetaching(array_map('intval', $ids));
            $names = Client::query()->whereIn('id', $ids)->orderBy('name')->pluck('name')->implode(', ');
            \App\Support\Activity\Activity::log('updated', $existing, [], "Client login {$existing->email} also linked to {$names}", section: 'Client logins', label: $existing->email);

            return redirect()->route('client-logins.index')->with('status', "{$existing->email} already had a client login: it is now also linked to {$names}. The officer switches between the clients after signing in; their name and password are unchanged.");
        }
        $data = $this->validated($request);
        $ids = $data['clients'];
        unset($data['clients']);
        $first = Client::query()->findOrFail($ids[0]);
        $user = (new User)->forceFill($data + ['role' => User::CLIENT_ROLE, 'client_id' => $first->id, 'agency_id' => $first->agency_id,
            'must_change_password' => true, 'is_super_admin' => false, 'is_developer' => false]);
        $user->save();
        $user->clients()->sync($ids);
        $names = Client::query()->whereIn('id', $ids)->orderBy('name')->pluck('name')->implode(', ');

        return redirect()->route('client-logins.index')->with('status', "{$user->name} can now sign in with {$user->email} and the temporary password you typed, to view {$names} only. They must change the password at first sign-in.");
    }

    public function edit(int $login): View
    {
        Gate::authorize('manage-client-logins');
        $user = $this->find($login);
        $visible = Client::query()->with('agency')->orderBy('name')->get();

        return view('client-logins.form', ['login' => $user, 'clients' => $visible,
            'ticked' => $user->clients()->pluck('clients.id')->all(), 'elsewhere' => $this->elsewhere($user, $visible->pluck('id')->all())]);
    }

    public function update(Request $request, int $login): RedirectResponse
    {
        Gate::authorize('manage-client-logins');
        $user = $this->find($login);
        $visible = Client::query()->pluck('id')->all();
        // This company's ticks replace its own links; links to the other company's clients are kept as they are.
        $keep = AgencyContext::unscoped(fn () => $user->clients()->pluck('clients.id')->all());
        // A login also linked to the other company's clients: only its links may be changed here. Its name, e-mail,
        // password and Active switch are for a Super Admin working in both companies, so one company cannot sign in
        // as the officer and read the other company's records (30 Dec 2026).
        if (array_diff($keep, $visible) !== [] && AgencyContext::id() !== null) {
            $data = ['clients' => array_values(array_unique(array_map('intval', $request->validate([
                'clients' => ['nullable', 'array'], 'clients.*' => ['integer', new ExistsInMyAgency(Client::class)]])['clients'] ?? [])))];
        } else {
            $data = $this->validated($request, $user);
        }
        $ids = array_values(array_unique(array_merge(array_values(array_diff($keep, $visible)), $data['clients'])));
        unset($data['clients']);
        if ($ids === []) {
            return back()->withInput()->withErrors(['clients' => 'Tick at least one client. To stop this officer signing in, switch off "Active" instead.']);
        }
        if (! empty($data['password'])) {
            $data['must_change_password'] = true;   // a reset password is temporary too
        } else {
            unset($data['password']);
        }
        $current = in_array((int) $user->client_id, $ids, true) ? (int) $user->client_id : $ids[0];
        $agency = AgencyContext::unscoped(fn () => Client::query()->whereKey($current)->value('agency_id'));
        $user->forceFill($data + ['client_id' => $current, 'agency_id' => $agency])->save();
        $user->clients()->sync($ids);

        return redirect()->route('client-logins.index')->with('status', "{$user->name} saved.".(isset($data['must_change_password']) ? ' The new password is temporary: they must change it at sign-in.' : ''));
    }

    /** A client viewer login linked to at least one client this user can see (own company); anything else is not found. */
    private function find(int $id): User
    {
        return User::query()->where('role', User::CLIENT_ROLE)->whereHas('clients')->findOrFail($id);
    }

    /** Links of this login to clients the editor cannot see (the other company's), shown read-only. */
    private function elsewhere(User $user, array $visible): \Illuminate\Support\Collection
    {
        return AgencyContext::unscoped(fn () => $user->clients()->with('agency')->whereNotIn('clients.id', $visible ?: [0])->orderBy('name')->get());
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'phone' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'clients' => [$user ? 'nullable' : 'required', 'array'],
            'clients.*' => ['integer', new ExistsInMyAgency(Client::class)],
            'password' => [$user ? 'nullable' : 'required', Password::min(8)->letters()->numbers()],
        ], ['phone.regex' => 'Enter a 10-digit mobile number.', 'clients.required' => 'Tick at least one client this login may view.']);
        $data['clients'] = array_values(array_unique(array_map('intval', $data['clients'] ?? [])));
        $data['active'] = $request->boolean('active');

        return $data;
    }
}
