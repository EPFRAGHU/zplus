<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\Invoice;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Sub-bill: one-page PDF whatever the staff count, and the number changed by hand (owner, 1 Dec 2026). */
class SubBillNumberTest extends TestCase
{
    use RefreshDatabase;

    private Invoice $bill;

    private User $owner;

    private User $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->owner = $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
        $this->bill = Invoice::query()->firstOrFail();
        $this->accounts = User::factory()->create(['role' => 'accounts', 'agency_id' => $this->bill->agency_id]);
    }

    public function test_the_pdf_stays_on_one_page_up_to_forty_staff(): void
    {
        $base = $this->bill->lines()->firstOrFail();
        foreach ([2, 14, 22, 32, 40] as $staff) {
            while ($this->bill->lines()->count() < $staff) {
                $line = $base->replicate();
                $line->employee_name = 'Employee Number '.$this->bill->lines()->count();
                $line->designation = 'Project Technical Support - III';
                $line->save();
            }
            $pdf = $this->actingAs($this->owner)->get(route('invoices.pdf', $this->bill))->assertOk()->getContent();
            $this->assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $pdf), "{$staff} staff on one page");
        }
    }

    public function test_accounts_changes_a_number_and_it_is_logged(): void
    {
        $old = $this->bill->invoice_no;
        $this->actingAs($this->accounts)->get(route('invoices.show', $this->bill))->assertOk()->assertSee('Change the sub-bill number');
        $this->post(route('invoices.number', $this->bill), ['invoice_no' => 'ZP/101/26-27(MPH)'])->assertSessionHasNoErrors();
        $this->assertSame('ZP/101/26-27(MPH)', $this->bill->fresh()->invoice_no);
        $this->assertTrue(\App\Models\ActivityLog::query()->where('note', 'like', "%{$old} → ZP/101/26-27(MPH)%")->exists());
        $this->get(route('invoices.show', $this->bill))->assertSee('ZP/101/26-27(MPH)');
    }

    public function test_bad_or_duplicate_numbers_are_refused(): void
    {
        $this->artisan('demo:full-month', ['month' => '2026-11', '--force' => true])->assertSuccessful();
        $other = Invoice::query()->whereKeyNot($this->bill->id)->where('agency_id', $this->bill->agency_id)->firstOrFail();
        $this->actingAs($this->accounts);
        $this->post(route('invoices.number', $this->bill), ['invoice_no' => $other->invoice_no])->assertSessionHasErrors('invoice_no');
        $this->post(route('invoices.number', $this->bill), ['invoice_no' => '=HYPERLINK("x")'])->assertSessionHasErrors('invoice_no');
        $this->post(route('invoices.number', $this->bill), ['invoice_no' => 'ab'])->assertSessionHasErrors('invoice_no');
        $this->assertNotSame($other->invoice_no, $this->bill->fresh()->invoice_no);
    }

    public function test_submitted_and_paid_bills_need_the_confirmation(): void
    {
        $this->bill->forceFill(['status' => 'paid', 'paid_on' => '2026-11-20'])->save();
        $this->actingAs($this->owner);
        $this->get(route('invoices.show', $this->bill))->assertSee('This bill is already');
        $this->post(route('invoices.number', $this->bill), ['invoice_no' => 'ZP/202/26-27(MPH)'])->assertSessionHasErrors('confirm_sent');
        $this->post(route('invoices.number', $this->bill), ['invoice_no' => 'ZP/202/26-27(MPH)', 'confirm_sent' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('ZP/202/26-27(MPH)', $this->bill->fresh()->invoice_no);
        $this->assertSame('paid', $this->bill->fresh()->status, 'only the number changes');
    }

    public function test_only_accounts_and_super_admins_and_only_their_agency(): void
    {
        $swh = Agency::query()->where('code', 'SWH')->firstOrFail();
        $this->actingAs(User::factory()->create(['role' => 'supervisor', 'agency_id' => $this->bill->agency_id]));
        $this->get(route('invoices.show', $this->bill))->assertDontSee('Change the sub-bill number');
        $this->post(route('invoices.number', $this->bill), ['invoice_no' => 'ZP/303/26-27(MPH)'])->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'agency_id' => $this->bill->agency_id]))   // a plain Admin, not Super Admin
            ->post(route('invoices.number', $this->bill), ['invoice_no' => 'ZP/303/26-27(MPH)'])->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'accounts', 'agency_id' => $swh->id]))
            ->post(route('invoices.number', $this->bill), ['invoice_no' => 'ZP/303/26-27(MPH)'])->assertNotFound();
        $this->assertNotSame('ZP/303/26-27(MPH)', $this->bill->fresh()->invoice_no);
    }

    /** Owner, 2 Dec 2026: the tax invoice number can be changed too (e.g. SW/012/26-27 to SW/009/26-27 as on paper). */
    public function test_tax_invoice_number_can_be_changed_the_same_way(): void
    {
        $swh = \App\Models\Agency::query()->where('code', 'SWH')->firstOrFail();   // before signing in as an agency login
        $tax = $this->bill->taxInvoice;
        $old = $tax->number;
        $this->actingAs($this->accounts)->get(route('tax-invoices.show', $tax))->assertOk()->assertSee('Change the tax invoice number');
        $this->post(route('tax-invoices.number', $tax), ['number' => 'ZP/009/26-27'])->assertSessionHasNoErrors();
        $this->assertSame('ZP/009/26-27', $tax->fresh()->number);
        $this->assertSame($this->bill->invoice_no, $this->bill->fresh()->invoice_no, 'sub-bills keep their numbers');
        $this->assertTrue(\App\Models\ActivityLog::query()->where('note', 'like', "%{$old} → ZP/009/26-27%")->exists());
        $this->assertStringContainsString('ZP/009/26-27', view('pdf.tax-invoice', \App\Http\Controllers\TaxInvoiceController::pdfData($tax->fresh()))->render());

        // Bad, duplicate, sent without the tick box.
        $this->post(route('tax-invoices.number', $tax), ['number' => '=CMD()'])->assertSessionHasErrors('number');
        $this->artisan('demo:full-month', ['month' => '2026-11', '--force' => true])->assertSuccessful();
        $other = \App\Models\TaxInvoice::query()->whereKeyNot($tax->id)->where('agency_id', $tax->agency_id)->firstOrFail();
        $this->post(route('tax-invoices.number', $tax), ['number' => $other->number])->assertSessionHasErrors('number');
        $tax->forceFill(['status' => 'submitted'])->save();
        $this->post(route('tax-invoices.number', $tax), ['number' => 'ZP/010/26-27'])->assertSessionHasErrors('confirm_sent');
        $this->post(route('tax-invoices.number', $tax), ['number' => 'ZP/010/26-27', 'confirm_sent' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('ZP/010/26-27', $tax->fresh()->number);

        // Not for a Supervisor or a plain Admin; the other agency cannot even find it.
        $this->actingAs(User::factory()->create(['role' => 'supervisor', 'agency_id' => $tax->agency_id]))
            ->post(route('tax-invoices.number', $tax), ['number' => 'X/1/2', 'confirm_sent' => '1'])->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'agency_id' => $tax->agency_id]))
            ->post(route('tax-invoices.number', $tax), ['number' => 'X/1/2', 'confirm_sent' => '1'])->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'accounts', 'agency_id' => $swh->id]))
            ->post(route('tax-invoices.number', $tax), ['number' => 'X/1/2', 'confirm_sent' => '1'])->assertNotFound();
        $this->assertSame('ZP/010/26-27', $tax->fresh()->number);
    }

    /** A number set by hand, in any style, survives Recalculate. */
    public function test_recalculating_keeps_a_number_set_by_hand(): void
    {
        $tax = $this->bill->taxInvoice;
        $this->actingAs($this->accounts)->post(route('invoices.number', $this->bill), ['invoice_no' => 'ZPS-BILL-7'])->assertSessionHasNoErrors();
        $this->post(route('tax-invoices.number', $tax), ['number' => 'ZPS/TI/7'])->assertSessionHasNoErrors();
        app(\App\Services\Billing\InvoiceGenerator::class)->recalculate($this->bill->fresh(), $this->owner);
        app(\App\Services\Billing\TaxInvoiceBuilder::class)->refresh($tax->fresh());
        $this->assertSame('ZPS-BILL-7', $this->bill->fresh()->invoice_no);
        $this->assertSame('ZPS/TI/7', $tax->fresh()->number);
        $this->assertFalse(\App\Services\Billing\InvoiceGenerator::outdated()->whereKey($this->bill->id)->exists(), '"Recalculate outdated" leaves it alone');
        $this->assertFalse(\App\Services\Billing\TaxInvoiceBuilder::outdated()->whereKey($tax->id)->exists());
    }
}
