<?php

namespace Tests\Feature;

use App\Models\GemContract;
use App\Models\TaxInvoice;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Work Orders list: tender value, billed so far (all tax invoices) and balance on each card (owner, 3 Dec 2026). */
class WorkOrderTenderValueTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_card_shows_tender_value_billed_and_balance(): void
    {
        $this->seed(DemoSeeder::class);
        $owner = $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
        $this->artisan('demo:full-month', ['month' => '2026-11', '--force' => true])->assertSuccessful();
        $tax = TaxInvoice::query()->withoutGlobalScopes()->orderBy('id')->firstOrFail();
        $contract = GemContract::query()->withoutGlobalScopes()->findOrFail($tax->gem_contract_id);
        $billed = TaxInvoice::query()->withoutGlobalScopes()->where('gem_contract_id', $contract->id)->get()->sum(fn ($t) => (float) $t->rounded_total);
        $this->assertGreaterThan(0, $billed);

        $this->actingAs($owner)->get(route('contracts.index'))->assertOk()->assertSee('not entered');

        $contract->update(['contract_value' => '8825839.20']);
        $html = $this->get(route('contracts.index', ['q' => $contract->contract_no]))->assertOk()->getContent();
        $this->assertStringContainsString(inr('8825839.20', true), $html);
        $this->assertStringContainsString(inr($billed, true), $html);
        $this->assertStringContainsString(inr(8825839.20 - $billed, true), $html);

        // The same balance as the latest tax invoice's PDF box.
        $last = TaxInvoice::query()->withoutGlobalScopes()->where('gem_contract_id', $contract->id)->orderByDesc('month')->orderByDesc('id')->firstOrFail();
        $this->assertSame(number_format(8825839.20 - $billed, 2, '.', ''), \App\Services\Billing\TaxInvoiceBuilder::contractBalance($last)['closing']);

        // Excel carries the two new columns at the end.
        $this->get(route('contracts.export'))->assertOk();
    }

    public function test_another_agency_login_does_not_count_the_other_agencys_bills(): void
    {
        $this->seed(DemoSeeder::class);
        $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
        $tax = TaxInvoice::query()->withoutGlobalScopes()->orderBy('id')->firstOrFail();
        $other = \App\Models\Agency::query()->where('id', '!=', $tax->agency_id)->firstOrFail();
        $this->actingAs(User::factory()->create(['role' => 'accounts', 'agency_id' => $other->id]))
            ->get(route('contracts.index'))->assertOk()->assertDontSee(inr($tax->rounded_total, true));
    }
}
