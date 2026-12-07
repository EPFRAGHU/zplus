<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\GemContract;
use App\Models\Invoice;
use App\Models\PaymentReceipt;
use App\Models\TaxInvoice;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Month Check (owner, 7 Dec 2026): employee → attendance → sub-bill → tax invoice → payment for one work order and month. Read only. */
class MonthCheckTest extends TestCase
{
    use RefreshDatabase;

    private User $accounts;

    private TaxInvoice $tax;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
        $this->tax = TaxInvoice::query()->withoutGlobalScopes()->orderBy('id')->firstOrFail();
        $this->accounts = User::factory()->create(['role' => 'accounts', 'agency_id' => $this->tax->agency_id, 'name' => 'Accounts']);
    }

    private function open(): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->accounts)->get(route('month-check.index', ['contract' => $this->tax->gem_contract_id, 'month' => '2026-10']));
    }

    public function test_a_complete_month_shows_everything_matching_and_changes_nothing(): void
    {
        $before = [Invoice::query()->withoutGlobalScopes()->count(), TaxInvoice::query()->withoutGlobalScopes()->value('rounded_total')];
        $res = $this->open()->assertOk()->assertSee('Month Check – October 2026')
            ->assertSee('employees billed, days match')->assertSee('total matches its')->assertSee($this->tax->number)
            ->assertSee('Tax invoice '.$this->tax->number.' is still Draft')->assertSee('No payment entered yet for this month');
        $this->assertSame(0, $res->viewData('data')['problems']);
        $this->assertSame($before, [Invoice::query()->withoutGlobalScopes()->count(), TaxInvoice::query()->withoutGlobalScopes()->value('rounded_total')]);
        // Linked from the Month Tracker and the tax invoice page.
        $this->get(route('month-tracker.index', ['month' => '2026-10']))->assertSee('Check month');
        $this->get(route('tax-invoices.show', $this->tax))->assertSee('Month check');
    }

    public function test_finds_an_employee_not_billed_a_duplicate_utr_and_a_wrong_credit_date(): void
    {
        $bill = Invoice::query()->withoutGlobalScopes()->where('tax_invoice_id', $this->tax->id)->orderBy('id')->firstOrFail();
        $line = $bill->lines()->orderBy('id')->firstOrFail();
        $line->delete();
        $bill->forceFill(['status' => 'submitted'])->save();
        $this->tax->forceFill(['status' => 'submitted'])->save();
        $contract = GemContract::query()->withoutGlobalScopes()->findOrFail($bill->gem_contract_id);
        foreach (['2026-11-20', '2026-09-15'] as $date) {
            $r = PaymentReceipt::query()->withoutGlobalScopes()->create(['agency_id' => $bill->agency_id, 'client_id' => $contract->client_id, 'gem_contract_id' => $contract->id,
                'mode' => 'neft', 'utr_no' => 'SBIN555', 'credit_date' => $date, 'amount' => '10.00', 'status' => 'pending', 'entered_by' => $this->accounts->id]);
            $r->lines()->create(['agency_id' => $bill->agency_id, 'invoice_id' => $bill->id, 'bill_amount' => $bill->rounded_total, 'taxable' => $bill->taxable, 'received' => '10.00']);
        }

        $res = $this->open()->assertOk()
            ->assertSee('Not in sub-bill')->assertSee('do not match between attendance and sub-bill '.$bill->invoice_no)
            ->assertSee('UTR / cheque SBIN555 is entered on 2 different payments')
            ->assertSee('is before the bill month')->assertSee('waiting for Super Admin approval');
        $this->assertGreaterThanOrEqual(3, $res->viewData('data')['problems']);
        $this->assertSame('bad', $res->viewData('data')['states']['sub']);
        $this->assertSame('bad', $res->viewData('data')['states']['pay']);
    }

    public function test_only_billing_logins_and_never_the_other_agencys_work_orders(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'supervisor', 'agency_id' => $this->tax->agency_id]))->get(route('month-check.index'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'pi']))->get(route('month-check.index'))->assertRedirect();

        $other = Agency::query()->withoutGlobalScopes()->whereKeyNot($this->tax->agency_id)->firstOrFail();
        $theirs = User::factory()->create(['role' => 'accounts', 'agency_id' => $other->id]);
        $mine = GemContract::query()->withoutGlobalScopes()->findOrFail($this->tax->gem_contract_id);
        $this->actingAs($theirs)->get(route('month-check.index', ['contract' => $mine->id, 'month' => '2026-10']))->assertOk()
            ->assertDontSee($mine->contract_no)->assertDontSee($this->tax->number);
    }

    /** Owner, 8 Dec 2026: one line per project in each column. */
    public function test_checks_of_a_project_are_joined_on_one_line(): void
    {
        $g = \App\Services\Reports\MonthCheck::grouped([
            ['ok', 'DUMKA: attendance locked', '1 staff', '/a', 'Open sheet'],
            ['warn', 'DUMKA: sub-bill X is still Draft', 'submit it', '/b', 'Open sub-bill'],
            ['ok', 'NTM: attendance locked', null, '/c', 'Open sheet'],
            ['bad', 'No tax invoice yet', null, null, null],
        ]);
        $this->assertCount(3, $g);
        $this->assertSame(['warn', 'DUMKA', '/b'], [$g[0]['lvl'], $g[0]['label'], $g[0]['link']], 'worst colour, button of the line that needs work');
        $this->assertCount(2, $g[0]['parts']);
        $this->assertSame('attendance locked', $g[0]['parts'][0]['text']);
        $this->assertNull($g[2]['label']);
    }
}
