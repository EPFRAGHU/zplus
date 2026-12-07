<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Owner, 4 Dec 2026: GuardSeva split-screen sign-in page; the same /login sign-in behind it. */
class LoginPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_page_shows_the_new_design_and_keeps_the_safety_rules(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('Sign in · GuardSeva', false)->assertSee('Attendance, billing and payroll')->assertDontSee('Sample preview')->assertSee('Welcome back')
            ->assertSee('Enter your details to access your workspace.')->assertSee('name="_token"', false)
            ->assertSee('autocomplete="username"', false)->assertSee('autocomplete="current-password"', false)
            ->assertSee('aria-label="Show password"', false)->assertSee('Forgot password?')->assertSee('Privacy Policy')->assertSee('Help Center')
            ->assertSee('css/login.css', false)->assertDontSee('ZPlus Manpower')
            ->assertDontSee('name="remember"', false);   // no "remember me": office PCs are shared
    }

    public function test_sign_in_wrong_password_and_role_redirects_still_work(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'agency_id' => null, 'password' => 'Secret123']);
        $this->from('/login')->post('/login', ['email' => $admin->email, 'password' => 'wrong'])->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->followingRedirects()->from('/login')->post('/login', ['email' => $admin->email, 'password' => 'wrong'])->assertSee('That email and password do not match an account.')->assertSee('aria-invalid="true"', false)->assertSee('role="alert"', false);
        $this->assertGuest();

        $agency = \App\Models\Agency::query()->create(['name' => 'One Agency', 'code' => 'ONE']);
        $maker = User::factory()->create(['role' => 'accounts', 'agency_id' => $agency->id, 'password' => 'Secret123']);
        $this->post('/login', ['email' => $maker->email, 'password' => 'Secret123'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($maker);
        $this->post('/logout');

        $pi = User::factory()->create(['role' => 'pi', 'password' => 'Secret123']);
        $this->post('/login', ['email' => $pi->email, 'password' => 'Secret123'])->assertRedirect(route('pi.home'));
    }

    /** Owner, 4 Dec 2026: the whole app is called GuardSeva (sidebar, tab titles, error pages, icon). */
    public function test_the_app_is_called_guardseva_everywhere(): void
    {
        $agency = \App\Models\Agency::query()->create(['name' => 'One Agency', 'code' => 'ONE']);
        $this->actingAs(User::factory()->create(['role' => 'accounts', 'agency_id' => $agency->id]))
            ->get(route('dashboard'))->assertOk()->assertSee('· GuardSeva</title>', false)->assertSee('<b>GuardSeva</b>', false)
            ->assertSee('bi-shield-check', false)->assertDontSee('ZPlus Manpower');
        $this->get('/no-such-page')->assertNotFound()->assertSee('GuardSeva')->assertDontSee('ZPlus Manpower');
        $this->assertStringContainsString('#3454CE', file_get_contents(public_path('favicon.svg')));
    }
}

