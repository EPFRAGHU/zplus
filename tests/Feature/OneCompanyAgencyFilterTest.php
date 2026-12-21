<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\User;
use App\Support\Agency\AgencyContext;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Owner, 21 Dec 2026: working in one company, the Agency filter is hidden; "Both companies" keeps it. */
class OneCompanyAgencyFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_agency_filter_hidden_only_when_working_in_one_company(): void
    {
        $this->seed(DemoSeeder::class);
        $swh = AgencyContext::unscoped(fn () => Agency::query()->where('code', 'SWH')->firstOrFail());

        // Accounts login of one agency: marked, and the page still works with the agency filter there (hidden by CSS).
        $maker = User::factory()->create(['role' => 'accounts', 'agency_id' => $swh->id]);
        $this->actingAs($maker)->get(route('invoices.index'))->assertOk()
            ->assertSee('data-one-company="'.$swh->id.'"', false)->assertSee('name="agency"', false);
        $this->get(route('bank-letters.index'))->assertOk()->assertSee('data-one-company="'.$swh->id.'"', false);

        // Super Admin working in one chosen company: marked too.
        $admin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $this->actingAs($admin)->withSession([AgencyContext::SESSION_KEY => $swh->id])->get(route('employees.index'))->assertOk()
            ->assertSee('data-one-company="'.$swh->id.'"', false);

        // "Both companies": not marked, so the Agency filter shows.
        $this->flushSession();
        $this->actingAs($admin)->get(route('employees.index'))->assertOk()->assertDontSee('data-one-company', false);
    }
}
