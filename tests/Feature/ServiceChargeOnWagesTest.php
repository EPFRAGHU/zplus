<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Billing\BillLine;
use App\Services\Billing\GemBillCalculator;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Service charge on wages only, not on EPF / ESIC (owner, 2 Dec 2026), for every unpaid sub-bill. */
class ServiceChargeOnWagesTest extends TestCase
{
    use RefreshDatabase;

    /** The agencies' own SW/009/26-27(TDT), October 2026: 12 staff + 2 data entry operators with EPF and ESIC. */
    public function test_it_reproduces_the_signed_tdt_bill(): void
    {
        $lines = [BillLine::monthly('Staff', '446400', 31, '31')];
        foreach ([1, 2] as $i) {
            $lines[] = BillLine::daily('Data Entry Operator', '794', '26', null, true, true);
        }
        $oct = \Brick\Math\BigRational::of(25000);   // EPF ceiling for October 2026
        $t = (new GemBillCalculator('3.85', '18', false, '13', '3.25', true, epfCeiling: $oct, serviceChargeOnWages: true))->monthly($lines);
        $this->assertSame('487688.00', $t->wages);
        $this->assertSame('5367.44', $t->epf);              // 12% + 0.5% + 0.5% of 41,288
        $this->assertSame('1341.86', $t->esic);
        $this->assertSame('15911.85', $t->serviceCharge);   // 487,688 x 3.85% / 1.18: on wages only
        $this->assertSame('510309.15', $t->taxable);
        $this->assertSame('602164.80', $t->total);
        $this->assertSame('602165.00', $t->roundedTotal);

        $old = (new GemBillCalculator('3.85', '18', false, '13', '3.25', true, epfCeiling: $oct))->monthly($lines);
        $this->assertSame('16130.76', $old->serviceCharge, 'the old rule: on wages + EPF + ESIC');
    }

    public function test_new_bills_use_it_and_the_command_updates_unpaid_ones_only(): void
    {
        $this->seed(DemoSeeder::class);
        $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        Employee::query()->update(['pf_applicable' => true]);
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
        $bill = Invoice::query()->firstOrFail();
        $this->assertTrue($bill->service_charge_on_wages);
        $this->assertSame('2805.93', number_format((float) $bill->service_charge, 2, '.', ''), '86,000 x 3.85% / 1.18');
        $html = view('pdf.invoice', \App\Http\Controllers\InvoiceController::pdfData($bill))->render();
        $this->assertStringContainsString('% on wages (Excluding GST)', $html);
        $this->assertStringContainsString('% on wages (Excluding GST)', view('pdf.tax-invoice', \App\Http\Controllers\TaxInvoiceController::pdfData($bill->taxInvoice))->render());

        // A bill made under the old rule (service charge on wages + EPF).
        $no = $bill->invoice_no;
        $bill->forceFill(['service_charge_on_wages' => false, 'service_charge' => '2985.39', 'rounded_total' => '105000.00'])->save();
        $this->artisan('bills:apply-service-charge-on-wages')->expectsOutputToContain('would change')->assertSuccessful();
        $this->assertFalse($bill->fresh()->service_charge_on_wages, 'preview saves nothing');

        $bill->forceFill(['status' => 'paid'])->save();
        $this->artisan('bills:apply-service-charge-on-wages', ['--apply' => true])->expectsOutputToContain('kept: paid')->assertSuccessful();
        $this->assertFalse($bill->fresh()->service_charge_on_wages);

        $bill->forceFill(['status' => 'approved'])->save();
        $this->artisan('bills:apply-service-charge-on-wages', ['--apply' => true])->expectsOutputToContain('recalculated')->assertSuccessful();
        $fresh = $bill->fresh();
        $this->assertTrue($fresh->service_charge_on_wages);
        $this->assertSame('2805.93', number_format((float) $fresh->service_charge, 2, '.', ''));
        $this->assertSame($no, $fresh->invoice_no, 'number kept');
        $this->assertTrue($fresh->taxInvoice->subBills->every->service_charge_on_wages);
        $this->artisan('bills:apply-service-charge-on-wages')->expectsOutputToContain('already on wages')->assertSuccessful();
    }
}
