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
 * Client viewer logins (owner, 30 Dec 2026): read-only logins for a client's officer, e.g. the ICMR AO, tied to ONE client
 * record of the working agency. Super Admins and the Accounts makers add, change, switch off and reset them, only for
 * clients of their own agency and only this role: every other login stays with the developer (Users page).
 */
class ClientLoginController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('manage-client-logins');
        $clients = Client::query()->with('agency')->orderBy('name')->get();
        $logins = User::query()->where('role', User::CLIENT_ROLE)->whereIn('client_id', $clients->pluck('id'))->with('client.agency')->orderBy('name')->get();

        return view('client-logins.index', ['logins' => $logins, 'clients' => $clients,
            'lastSignIns' => LoginEvent::query()->whereIn('user_id', $logins->pluck('id'))->latest('id')->limit(20)->get()
                ->map(fn ($e) => $e->setRelation('user', $logins->firstWhere('id', $e->user_id)))]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('manage-client-logins');

        return view('client-logins.form', ['login' => new User(['active' => true, 'client_id' => $request->integer('client') ?: null]),
            'clients' => Client::query()->with('agency')->orderBy('name')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage-client-logins');
        $data = $this->validated($request);
        $client = Client::query()->findOrFail($data['client_id']);
        $user = (new User)->forceFill($data + ['role' => User::CLIENT_ROLE, 'agency_id' => $client->agency_id, 'must_change_password' => true,
            'is_super_admin' => false, 'is_developer' => false]);
        $user->save();

        return redirect()->route('client-logins.index')->with('status', "{$user->name} can now sign in with {$user->email} and the temporary password you typed, to view {$client->name} only. They must change the password at first sign-in.");
    }

    public function edit(int $login): View
    {
        Gate::authorize('manage-client-logins');

        return view('client-logins.form', ['login' => $this->find($login), 'clients' => Client::query()->with('agency')->orderBy('name')->get()]);
    }

    public function update(Request $request, int $login): RedirectResponse
    {
        Gate::authorize('manage-client-logins');
        $user = $this->find($login);
        $data = $this->validated($request, $user);
        $client = Client::query()->findOrFail($data['client_id']);
        if (! empty($data['password'])) {
            $data['must_change_password'] = true;   // a reset password is temporary too
        } else {
            unset($data['password']);
        }
        $user->forceFill($data + ['agency_id' => $client->agency_id])->save();

        return redirect()->route('client-logins.index')->with('status', "{$user->name} saved.".(isset($data['must_change_password']) ? ' The new password is temporary: they must change it at sign-in.' : ''));
    }

    /** A client viewer login of a client this user can see (own agency); anything else is not found. */
    private function find(int $id): User
    {
        $user = User::query()->where('role', User::CLIENT_ROLE)->findOrFail($id);
        abort_unless($user->client_id && Client::query()->whereKey($user->client_id)->exists(), 404);

        return $user;
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'phone' => ['nullable', 'regex:/^[6-9]\d{9}$/'],
            'client_id' => ['required', 'integer', new ExistsInMyAgency(Client::class)],
            'password' => [$user ? 'nullable' : 'required', Password::min(8)->letters()->numbers()],
        ], ['phone.regex' => 'Enter a 10-digit mobile number.', 'client_id.required' => 'Choose the client this login may view.']);
        $data['active'] = $request->boolean('active');
        // The working company (a both-agency Super Admin who chose one) only adds logins for that company's clients.
        if (($agency = AgencyContext::id()) && (int) Client::query()->whereKey($data['client_id'])->value('agency_id') !== (int) $agency) {
            throw \Illuminate\Validation\ValidationException::withMessages(['client_id' => 'Choose a client of the company you are working in.']);
        }

        return $data;
    }
}
