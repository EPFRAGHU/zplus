<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\Client;
use App\Models\GemContract;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Client viewer logins (owner, 30 Dec 2026): read only, one client. Created by Super Admins and the Accounts makers for
 * their own agency's clients; the officer sees only their client and never reaches an agency page.
 */
class ClientViewerTest extends TestCase
{
    use RefreshDatabase;

    private array $a = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['SWH' => 'SWACHHA', 'ZPS' => 'M/S Z Plus Surakhya Seva'] as $code => $name) {
            $agency = Agency::query()->create(['code' => $code, 'name' => $name]);
            $icmr = Client::query()->create(['agency_id' => $agency->id, 'name' => "ICMR via {$code}", 'short_code' => 'ICMR']);
            $other = Client::query()->create(['agency_id' => $agency->id, 'name' => "Other client of {$code}", 'short_code' => 'OTH']);
            $mine = GemContract::query()->create(['agency_id' => $agency->id, 'client_id' => $icmr->id, 'bid_no' => "GEM/{$code}/1", 'contract_no' => "GEMC-{$code}-ICMR"]);
            $mine->projects()->create(['name' => "Hub project {$code}", 'code' => "HUB{$code}"]);
            $theirs = GemContract::query()->create(['agency_id' => $agency->id, 'client_id' => $other->id, 'bid_no' => "GEM/{$code}/2", 'contract_no' => "GEMC-{$code}-OTHER"]);
            $theirs->projects()->create(['name' => "Secret project {$code}", 'code' => "SEC{$code}"]);
            $this->a[$code] = ['agency' => $agency, 'icmr' => $icmr, 'other' => $other,
                'accounts' => User::factory()->create(['role' => 'accounts', 'agency_id' => $agency->id]),
                'operator' => User::factory()->create(['role' => 'supervisor', 'agency_id' => $agency->id])];
        }
    }

    private function add(User $by, Client $client, string $email = 'ao@example.test'): \Illuminate\Testing\TestResponse
    {
        $response = $this->actingAs($by)->post(route('client-logins.store'), ['name' => 'S. Mishra, Administrative Officer', 'email' => $email,
            'client_id' => $client->id, 'password' => 'Temp1234', 'active' => '1']);
        $this->flushSession();   // the next login signs in on its own session (AuthenticateSession checks the password hash)

        return $response;
    }

    public function test_accounts_adds_a_view_only_login_for_its_own_client(): void
    {
        $swh = $this->a['SWH'];
        $this->actingAs($swh['accounts'])->get(route('client-logins.index'))->assertOk()->assertSee('Add client login');
        $this->get(route('client-logins.create'))->assertOk()->assertSee($swh['icmr']->name)->assertDontSee($this->a['ZPS']['icmr']->name);
        $this->add($swh['accounts'], $swh['icmr'])->assertRedirect(route('client-logins.index'))->assertSessionHasNoErrors();

        $ao = User::query()->where('email', 'ao@example.test')->sole();
        $this->assertSame(['client', $swh['icmr']->id, $swh['agency']->id, true, false, false],
            [$ao->role, $ao->client_id, $ao->agency_id, $ao->must_change_password, (bool) $ao->is_super_admin, (bool) $ao->is_developer]);
        $this->get(route('client-logins.index'))->assertSee('S. Mishra, Administrative Officer')->assertSee('Temporary password');

        // Accounts of the other company cannot see or change it, nor add one for this client.
        $zps = $this->a['ZPS'];
        $this->actingAs($zps['accounts'])->get(route('client-logins.index'))->assertOk()->assertDontSee('S. Mishra');
        $this->get(route('client-logins.edit', $ao->id))->assertNotFound();
        $this->add($zps['accounts'], $swh['icmr'], 'other@example.test');
        $this->assertNull(User::query()->where('email', 'other@example.test')->first());

        // An operator cannot manage client logins; client logins only ever reach client viewers.
        $this->actingAs($swh['operator'])->get(route('client-logins.index'))->assertForbidden();
        $this->actingAs($swh['accounts'])->get(route('client-logins.edit', $swh['operator']->id))->assertNotFound();
    }

    public function test_the_officer_sees_only_their_client_and_never_an_agency_page(): void
    {
        $swh = $this->a['SWH'];
        $this->add($swh['accounts'], $swh['icmr']);
        $ao = User::query()->where('email', 'ao@example.test')->sole();
        $ao->forceFill(['must_change_password' => false])->save();

        $this->actingAs($ao)->get(route('client.home'))->assertOk()
            ->assertSee($swh['icmr']->name)->assertSee('GEMC-SWH-ICMR')->assertSee('Hub project SWH')
            ->assertDontSee('GEMC-SWH-OTHER')->assertDontSee('Secret project SWH')->assertDontSee('GEMC-ZPS')->assertDontSee('Hub project ZPS')
            ->assertSee('Client view')->assertDontSee('Admin console');

        // Agency pages send the officer back to their own page; writes are refused.
        foreach (['dashboard', 'employees.index', 'invoices.index', 'tax-invoices.index', 'payments.index', 'bank-letters.index', 'staff.index', 'client-logins.index', 'users.index'] as $route) {
            $this->get(route($route))->assertRedirect(route('client.home'));
        }
        $this->get(route('pi.home'))->assertRedirect(route('client.home'));
        $this->post(route('client-logins.store'), ['name' => 'X', 'email' => 'x@example.test', 'client_id' => $swh['icmr']->id, 'password' => 'Temp1234'])->assertForbidden();
        $this->post('/payments', ['gem_contract_id' => 1])->assertForbidden();
        $this->assertSame(1, User::query()->where('role', 'client')->count());

        // Switched off: cannot use the app any more.
        $ao->forceFill(['active' => false])->save();
        $this->get(route('client.home'))->assertRedirect();
        $this->assertNotSame(200, $this->get(route('client.home'))->getStatusCode());
    }

    public function test_reset_password_and_switch_off_from_the_client_logins_page(): void
    {
        $swh = $this->a['SWH'];
        $this->add($swh['accounts'], $swh['icmr']);
        $ao = User::query()->where('email', 'ao@example.test')->sole();
        $ao->forceFill(['must_change_password' => false])->save();
        $this->actingAs($swh['accounts'])->put(route('client-logins.update', $ao->id), ['name' => $ao->name, 'email' => $ao->email, 'client_id' => $swh['icmr']->id,
            'password' => 'Newpass99'])->assertRedirect(route('client-logins.index'));
        $ao->refresh();
        $this->assertFalse($ao->active);
        $this->assertTrue($ao->must_change_password);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('Newpass99', $ao->password));
        $this->assertSame('client', $ao->role);   // the role cannot be changed here

        // A login whose client was removed sees nothing.
        $ao->forceFill(['active' => true, 'must_change_password' => false, 'client_id' => null])->save();
        $this->flushSession();
        $this->actingAs($ao)->get(route('client.home'))->assertForbidden();
    }

    public function test_developer_users_page_sends_client_logins_to_their_own_page(): void
    {
        $swh = $this->a['SWH'];
        $this->add($swh['accounts'], $swh['icmr']);
        $ao = User::query()->where('email', 'ao@example.test')->sole();
        $dev = $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->actingAs($dev)->get(route('users.edit', $ao))->assertRedirect(route('client-logins.edit', $ao->id));
        $this->put(route('users.update', $ao), ['name' => 'X', 'email' => $ao->email, 'role' => 'admin', 'active' => '1'])->assertNotFound();
        $this->assertSame('client', $ao->fresh()->role);
    }
}
