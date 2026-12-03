<?php

namespace Tests\Feature;

use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\TaxInvoiceController;
use App\Models\Invoice;
use App\Models\SubmissionDate;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** One submission date per agency and month, printed on all that month's bill PDFs (owner, 3 Dec 2026). */
class SubmissionDateTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_date_goes_on_every_bill_of_the_month_but_not_paid_ones_nor_the_bank_letter(): void
    {
        $this->seed(DemoSeeder::class);
        $owner = $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-01 11:00', 'Asia/Kolkata'));
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
        $bill = Invoice::query()->firstOrFail();
        $tax = $bill->taxInvoice;
        $accounts = User::factory()->create(['role' => 'accounts', 'agency_id' => $bill->agency_id]);
        $this->assertSame('01/12/2026', $bill->invoice_date->format('d/m/Y'));

        // Supervisors cannot set it; Accounts can, from the Sub-bills page of the month.
        $this->actingAs(User::factory()->create(['role' => 'supervisor', 'agency_id' => $bill->agency_id]))
            ->post(route('submission-date'), ['agency' => $bill->agency_id, 'month' => '2026-10', 'date' => '2026-12-08'])->assertForbidden();
        $this->actingAs($accounts)->get('/invoices?month=2026-10')->assertOk()->assertSee('Submission date for')->assertSee('Not set');
        $bill->forceFill(['status' => 'submitted'])->save();
        $this->post(route('submission-date'), ['agency' => $bill->agency_id, 'month' => '2026-10', 'date' => '2026-12-08'])->assertSessionHasNoErrors();

        $this->assertSame('08/12/2026', $bill->fresh()->invoice_date->format('d/m/Y'), 'submitted bills change too');
        $this->assertSame('08/12/2026', $tax->fresh()->invoice_date->format('d/m/Y'));
        $this->assertSame('08/12/2026', SubmissionDate::for($bill->agency_id, $bill->month)->format('d/m/Y'));
        $this->get('/invoices?month=2026-10')->assertSee('Now 08/12/2026');

        foreach ([view('pdf.invoice', InvoiceController::pdfData($bill->fresh()))->render() => 'Date:08/12/2026',
            view('pdf.covering-letter', InvoiceController::pdfData($bill->fresh()))->render() => 'Date: 08/12/2026',
            view('pdf.tax-invoice', TaxInvoiceController::pdfData($tax->fresh()))->render() => 'Date:- 08.12.2026',
            view('pdf.tax-forwarding-letter', TaxInvoiceController::pdfData($tax->fresh()))->render() => 'Date: 08/12/2026'] as $html => $text) {
            $this->assertStringContainsString($text, $html, $text);
        }

        // Paid bills keep their date; the bank letter keeps the day it is downloaded.
        $bill->forceFill(['status' => 'paid', 'invoice_date' => '2026-12-08'])->save();
        $this->post(route('submission-date'), ['agency' => $bill->agency_id, 'month' => '2026-10', 'date' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->assertSame('08/12/2026', $bill->fresh()->invoice_date->format('d/m/Y'), 'paid: unchanged');
        $this->assertSame('10/12/2026', $tax->fresh()->invoice_date->format('d/m/Y'));
        $letter = app(\App\Services\Payroll\BankLetter::class);
        $agency = $bill->contract->agency;
        $data = $letter->build($agency, \Carbon\CarbonImmutable::parse('2026-10-01'), $letter->sheets($agency, \Carbon\CarbonImmutable::parse('2026-10-01'))[0]);
        $this->assertStringContainsString('Date: 01.12.2026', view('pdf.bank-letter', $data)->render(), 'today, not the submission date');

        // A sub-bill made later for that month takes the submission date.
        $this->artisan('demo:full-month', ['month' => '2026-11', '--force' => true])->assertSuccessful();
        $this->actingAs($owner)->post(route('submission-date'), ['agency' => $bill->agency_id, 'month' => '2026-11', 'date' => '2027-01-06']);
        $this->assertSame('06/01/2027', Invoice::query()->whereDate('month', '2026-11-01')->firstOrFail()->invoice_date->format('d/m/Y'));
        // Set before the month is billed: the new sub-bill and tax invoice are made with it.
        \App\Models\SubmissionDate::query()->create(['agency_id' => $bill->agency_id, 'month' => '2026-12-01', 'date' => '2027-02-05']);
        $this->artisan('demo:full-month', ['month' => '2026-12', '--force' => true])->assertSuccessful();
        $dec = Invoice::query()->whereDate('month', '2026-12-01')->firstOrFail();
        $this->assertSame('05/02/2027', $dec->invoice_date->format('d/m/Y'));
    }
}
