<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\GemContract;
use App\Models\User;
use App\Support\Agency\AgencyContext;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Owner, 21 Dec 2026: the client / work order chosen once is kept on every list page; "All" clears it. */
class RememberClientFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_chosen_client_follows_to_other_pages_but_not_the_work_order(): void
    {
        $this->seed(DemoSeeder::class);
        $this->artisan('zplus:setup-asi', ['--apply' => true])->assertSuccessful();
        $admin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $asi = AgencyContext::unscoped(fn () => GemContract::query()->where('contract_no', '!=', 'GEMC-511687731718030')->firstOrFail());
        $icmr = AgencyContext::unscoped(fn () => GemContract::query()->where('contract_no', 'GEMC-511687731718030')->firstOrFail());
        $this->actingAs($admin);

        // chosen on Employees ...
        $this->get(route('employees.index', ['client' => $asi->client_id]))->assertOk();
        // ... kept on Employee Management, Sub-bills and Work Orders without choosing again
        $html = $this->get(route('staff.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="'.$asi->client_id.'"[^>]*selected/', $html);
        $this->assertMatchesRegularExpression('/<option value="'.$asi->client_id.'"[^>]*selected/', $this->get(route('contracts.index'))->assertOk()->getContent());

        // a work order chosen remembers its client, but the work order itself stays on that page (owner, 22 Dec 2026)
        $this->get(route('invoices.index', ['contract' => $icmr->id]))->assertOk();
        $this->assertSame(['client' => $icmr->client_id], session('remember.filters.all'));
        $html = $this->get(route('tax-invoices.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<option value="'.$icmr->client_id.'"[^>]*selected/', $html);
        $this->assertDoesNotMatchRegularExpression('/<option value="'.$icmr->id.'"[^>]*selected[^>]*>[^<]*'.preg_quote($icmr->contract_no, '/').'/', $html);
        // an old session that still holds a work order is not applied any more
        session(['remember.filters.all' => ['client' => $icmr->client_id, 'contract' => $icmr->id]]);
        $this->get(route('invoices.index'))->assertOk();
        $this->assertSame(['client' => $icmr->client_id], session('remember.filters.all'));
        $this->get(route('employees.index', ['client' => $asi->client_id]))->assertOk();
        $this->assertSame(['client' => $asi->client_id], session('remember.filters.all'));

        // "All clients" clears it everywhere
        $this->get(route('employees.index', ['client' => '']))->assertOk();
        $this->assertSame([], session('remember.filters.all'));
        $this->assertDoesNotMatchRegularExpression('/<option value="'.$asi->client_id.'"[^>]*selected/', $this->get(route('contracts.index'))->assertOk()->getContent());
    }
}
