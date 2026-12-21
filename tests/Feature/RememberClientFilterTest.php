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

    public function test_chosen_client_and_work_order_follow_to_other_pages(): void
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

        // a work order chosen remembers its client too; another client's work order is not carried over
        $this->get(route('invoices.index', ['contract' => $icmr->id]))->assertOk();
        $this->assertSame(['client' => $icmr->client_id, 'contract' => $icmr->id], session('remember.filters.all'));
        $this->get(route('employees.index', ['client' => $asi->client_id]))->assertOk();
        $this->assertSame(['client' => $asi->client_id], session('remember.filters.all'));

        // "All clients" clears it everywhere
        $this->get(route('employees.index', ['client' => '']))->assertOk();
        $this->assertSame([], session('remember.filters.all'));
        $this->assertDoesNotMatchRegularExpression('/<option value="'.$asi->client_id.'"[^>]*selected/', $this->get(route('contracts.index'))->assertOk()->getContent());
    }
}
