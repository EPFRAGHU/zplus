<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\GemContract;
use App\Models\Invoice;
use App\Models\TaxInvoice;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Month Tracker (owner, 7 Dec 2026): every project's month through Attendance → Sub-bill → Tax invoice → Payment. */
class MonthTrackerTest extends TestCase
{
    use RefreshDatabase;

    public function test_rows_steps_and_figure_boxes(): void
    {
        $this->seed(DemoSeeder::class);
        $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
        $tax = TaxInvoice::query()->withoutGlobalScopes()->orderBy('id')->firstOrFail();
        $contract = GemContract::query()->withoutGlobalScopes()->findOrFail($tax->gem_contract_id);
        $bill = Invoice::query()->withoutGlobalScopes()->where('tax_invoice_id', $tax->id)->firstOrFail();
        $me = User::factory()->create(['role' => 'accounts', 'agency_id' => $tax->agency_id]);

        $res = $this->actingAs($me)->get(route('month-tracker.index', ['month' => '2026-10']))->assertOk()
            ->assertSee('Month Tracker – October 2026')->assertSee($contract->contract_no)->assertSee($tax->number)
            ->assertSee('Billed vs received')->assertSee('Outstanding by work order')->assertSee('Attendance locked');
        $row = collect($res->viewData('groups'))->flatMap(fn ($g) => $g['rows'])->firstWhere('bill.id', $bill->id);
        $this->assertSame('done', $row['stages']['Attendance'][0]);
        // Demo bills are drafts: next step is to submit the sub-bill.
        $this->assertSame(['Submit bill', route('invoices.show', $bill)], $row['next']);

        // Submitted sub-bill + tax invoice → payment due, Enter payment.
        $bill->forceFill(['status' => 'submitted'])->saveQuietly();
        $tax->forceFill(['status' => 'submitted'])->saveQuietly();
        $res = $this->get(route('month-tracker.index', ['month' => '2026-10', 'show' => 'due']))->assertOk();
        $row = collect($res->viewData('groups'))->flatMap(fn ($g) => $g['rows'])->firstWhere('bill.id', $bill->id);
        $this->assertSame('Enter payment', $row['next'][0]);
        $this->assertContains($row['stages']['Payment'][0], ['wait', 'late']);
        $this->assertGreaterThan(0, $res->viewData('f')['due']);

        // Pinned month is the default.
        $me->forceFill(['pinned_month' => '2026-10-01'])->saveQuietly();
        $this->actingAs($me->fresh())->get(route('month-tracker.index'))->assertSee('October 2026');
        file_put_contents('/tmp/claude-0/-home-user/11a2c33d-7b38-5c9c-b3ca-1b8a154923ae/scratchpad/mt.html', $this->get(route('month-tracker.index', ['month' => '2026-10']))->getContent());

        // The other agency sees none of it; PI logins have no tracker.
        $other = Agency::query()->withoutGlobalScopes()->where('id', '!=', $tax->agency_id)->firstOrFail();
        $this->actingAs(User::factory()->create(['role' => 'accounts', 'agency_id' => $other->id]))
            ->get(route('month-tracker.index', ['month' => '2026-10']))->assertOk()->assertDontSee($tax->number)->assertDontSee($contract->contract_no);
        $this->actingAs(User::factory()->create(['role' => 'pi']))->get(route('month-tracker.index'))->assertRedirect();
    }

    public function test_step_bar_my_tasks_and_developer_health(): void
    {
        $this->seed(DemoSeeder::class);
        $dev = $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
        $tax = TaxInvoice::query()->withoutGlobalScopes()->orderBy('id')->firstOrFail();
        $bill = Invoice::query()->withoutGlobalScopes()->where('tax_invoice_id', $tax->id)->firstOrFail();
        $me = User::factory()->create(['role' => 'accounts', 'agency_id' => $tax->agency_id]);

        // Step bar on the sub-bill page: here = Sub-bill, next = Submit bill.
        $this->actingAs($me)->get(route('invoices.show', $bill))->assertOk()->assertSee('you are here')->assertSee('Submit bill ›');
        $this->get(route('tax-invoices.show', $tax))->assertOk()->assertSee('you are here');

        // My tasks: the demo sub-bills are drafts.
        $this->get(route('dashboard'))->assertOk()->assertSee('My tasks')->assertSee('sub-bills to submit')->assertDontSee('System health');
        $this->actingAs(User::factory()->create(['role' => 'accounts', 'agency_id' => Agency::query()->withoutGlobalScopes()->where('id', '!=', $tax->agency_id)->value('id')]))
            ->get(route('dashboard'))->assertOk()->assertDontSee('sub-bills to submit');

        // Developer: health tiles and data checks.
        $html = $this->actingAs($dev)->get(route('dashboard'))->assertOk()->assertSee('System health')->assertSee('Data checks')
            ->assertSee('Staff without bank details')->assertSee('Payments waiting over 3 days')->getContent();
        file_put_contents('/tmp/claude-0/-home-user/11a2c33d-7b38-5c9c-b3ca-1b8a154923ae/scratchpad/dash.html', $html);
    }
}
