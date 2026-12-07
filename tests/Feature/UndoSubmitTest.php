<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\GemContract;
use App\Models\Invoice;
use App\Models\PaymentReceipt;
use App\Models\TaxInvoice;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Undo submit (owner, 6 Dec 2026): a Super Admin moves a bill submitted by mistake back to Draft. */
class UndoSubmitTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->owner = $this->makeDeveloper(User::factory()->create(['role' => 'admin', 'name' => 'Owner']));
        $first = GemContract::query()->firstOrFail();
        $this->accounts = User::factory()->create(['role' => 'accounts', 'agency_id' => $first->agency_id, 'name' => 'Accounts']);
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
        Invoice::query()->update(['status' => 'submitted']);
    }

    public function test_super_admin_moves_a_submitted_sub_bill_back_to_draft_with_a_reason(): void
    {
        $bill = Invoice::query()->firstOrFail();   // its tax invoice (if any) is still a draft
        $before = [$bill->invoice_no, (string) $bill->rounded_total];

        // The Accounts maker sees it too (owner, 7 Dec 2026); the Operator never.
        $this->actingAs($this->accounts)->get(route('invoices.show', $bill))->assertOk()->assertSee('Undo submit');
        $this->actingAs(User::factory()->create(['role' => 'supervisor', 'agency_id' => $this->accounts->agency_id]));
        $this->post(route('invoices.undo-submit', $bill), ['reason' => 'wrong month', 'confirm' => 'UNDO'])->assertForbidden();

        $this->actingAs($this->owner)->get(route('invoices.show', $bill))->assertOk()->assertSee('Undo submit');
        $this->from(route('invoices.show', $bill))->post(route('invoices.undo-submit', $bill), ['reason' => 'wrong month', 'confirm' => 'undone'])->assertSessionHasErrors('undo');
        $this->from(route('invoices.show', $bill))->post(route('invoices.undo-submit', $bill), ['confirm' => 'UNDO'])->assertSessionHasErrors('reason');
        $this->assertSame('submitted', $bill->fresh()->status);

        $this->from(route('invoices.show', $bill))->post(route('invoices.undo-submit', $bill), ['reason' => 'submitted for November by mistake', 'confirm' => 'undo'])->assertSessionHasNoErrors();
        $fresh = $bill->fresh();
        $this->assertSame('draft', $fresh->status);
        $this->assertSame($before, [$fresh->invoice_no, (string) $fresh->rounded_total]);
        $log = ActivityLog::query()->where('subject_type', Invoice::class)->where('subject_id', $bill->id)->latest('id')->firstOrFail();
        $this->assertStringContainsString('Submit undone: back to Draft. Reason: submitted for November by mistake', $log->note);
        $this->assertSame('Owner', $log->user_name);

        // It leaves the Outstanding list; a draft cannot be undone again.
        $this->get(route('payments.index', ['tab' => 'outstanding']))->assertOk()->assertDontSee($bill->invoice_no.'</a>', false);
        $this->from(route('invoices.show', $bill))->post(route('invoices.undo-submit', $bill), ['reason' => 'x', 'confirm' => 'UNDO'])->assertSessionHasErrors('undo');
    }

    public function test_refused_when_a_payment_is_entered_or_the_tax_invoice_is_submitted(): void
    {
        $tax = TaxInvoice::query()->firstOrFail();
        $tax->forceFill(['status' => 'submitted'])->save();
        $bill = $tax->subBills()->firstOrFail();
        $this->actingAs($this->owner);

        $this->from(route('invoices.show', $bill))->post(route('invoices.undo-submit', $bill), ['reason' => 'x', 'confirm' => 'UNDO'])
            ->assertSessionHasErrors(['undo' => 'This sub-bill is in tax invoice '.$tax->number.', which is submitted. Undo the submit of the tax invoice instead.']);

        $receipt = PaymentReceipt::query()->create(['agency_id' => $tax->agency_id, 'client_id' => $tax->contract->client_id, 'gem_contract_id' => $tax->gem_contract_id, 'mode' => 'neft',
            'utr_no' => 'U1', 'credit_date' => '2026-11-20', 'amount' => '100.00', 'status' => 'pending', 'entered_by' => $this->accounts->id]);
        $receipt->lines()->create(['agency_id' => $tax->agency_id, 'invoice_id' => $bill->id, 'bill_amount' => $bill->rounded_total, 'taxable' => $bill->taxable, 'received' => '100.00']);
        $this->from(route('tax-invoices.show', $tax))->post(route('tax-invoices.undo-submit', $tax), ['reason' => 'x', 'confirm' => 'UNDO'])->assertSessionHasErrors('undo');
        $this->assertSame('submitted', $tax->fresh()->status);
    }

    public function test_undoing_a_tax_invoice_moves_its_sub_bills_back_too(): void
    {
        $tax = TaxInvoice::query()->firstOrFail();
        $tax->forceFill(['status' => 'submitted'])->save();
        $numbers = $tax->subBills()->pluck('invoice_no')->all();
        $this->assertNotEmpty($numbers);
        $this->actingAs($this->owner)->get(route('tax-invoices.show', $tax))->assertOk()->assertSee('Undo submit');
        $this->from(route('tax-invoices.show', $tax))->post(route('tax-invoices.undo-submit', $tax), ['reason' => 'wrong month', 'confirm' => 'UNDO'])->assertSessionHasNoErrors();
        $this->assertSame('draft', $tax->fresh()->status);
        $this->assertSame(['draft'], $tax->subBills()->pluck('status')->unique()->values()->all());
        $this->assertSame($numbers, $tax->subBills()->pluck('invoice_no')->all());
    }
}
