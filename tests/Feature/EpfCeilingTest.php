<?php

namespace Tests\Feature;

use App\Models\AttendanceSheet;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Billing\TaxInvoiceBuilder;
use App\Services\Payroll\SalaryPayoutSheet;
use App\Support\Statutory;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** EPF wage ceiling Rs 25,000 from 17.09.2026, September split by days (owner, 2 Dec 2026). */
class EpfCeilingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        Employee::query()->update(['pf_applicable' => true, 'esic_applicable' => false, 'joining_date' => '2026-08-01']);   // demo staff earn 55,000 and 31,000
    }

    public function test_the_ceiling_by_month(): void
    {
        $m = fn ($s) => CarbonImmutable::parse($s.'-01');
        $this->assertSame('15000', (string) Statutory::epfCeiling($m('2026-08')));
        $this->assertSame('59000/3', (string) Statutory::epfCeiling($m('2026-09')), '15,000 x 16/30 + 25,000 x 14/30');
        $this->assertSame('25000', (string) Statutory::epfCeiling($m('2026-10')));
        $this->assertSame('₹19,666.67 (₹15,000 to 16.09.2026, ₹25,000 from 17.09.2026, by days)', Statutory::ceilingLabel(Statutory::epfCeiling($m('2026-09')), $m('2026-09')));
        $this->assertSame('₹25,000', Statutory::ceilingLabel(Statutory::epfCeiling($m('2026-10'))));
        $this->assertSame('15000', (string) Statutory::storedCeiling(null), 'bills made before the change');
    }

    public function test_new_bills_use_the_month_ceiling_and_the_pdf_says_so(): void
    {
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
        $oct = Invoice::query()->firstOrFail();
        $this->assertSame('25000', $oct->epf_ceiling);
        $this->assertSame('6500.00', number_format((float) $oct->epf, 2, '.', ''), '13% of 25,000 for each of the 2 staff');

        $this->artisan('demo:full-month', ['month' => '2026-09', '--force' => true])->assertSuccessful();
        $sep = Invoice::query()->whereDate('month', '2026-09-01')->firstOrFail();
        $this->assertSame('59000/3', $sep->epf_ceiling);
        $this->assertSame('5113.33', number_format((float) $sep->epf, 2, '.', ''), '13% of 19,666.67 x 2');

        $html = view('pdf.invoice', \App\Http\Controllers\InvoiceController::pdfData($sep))->render();
        $this->assertStringContainsString('on wages up to ₹19,666.67 (₹15,000 to 16.09.2026, ₹25,000 from 17.09.2026, by days)', $html);
        $tax = $oct->fresh('taxInvoice')->taxInvoice;
        $this->assertSame((string) $tax->rounded_total, (string) TaxInvoiceBuilder::totals($tax->subBills, $tax->contract)->roundedTotal, 'tax invoice agrees with its sub-bills');
    }

    public function test_old_and_paid_bills_keep_their_figures_and_the_command_updates_the_unpaid_ones(): void
    {
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
        $bill = Invoice::query()->firstOrFail();
        $tax = $bill->taxInvoice;
        // Make it look like a bill made before the change: Rs 15,000 ceiling, its tax invoice to match.
        $bill->forceFill(['epf_ceiling' => null])->save();
        app(TaxInvoiceBuilder::class)->refresh($tax->fresh(), true);
        $oldTax = (string) $tax->fresh()->rounded_total;
        $this->assertSame('3900.00', number_format((float) TaxInvoiceBuilder::totals($tax->fresh()->subBills, $tax->contract)->epf, 2, '.', ''), 'old bill read at 15,000');
        $no = $bill->invoice_no;

        // Preview: nothing saved.
        $this->artisan('bills:apply-epf-ceiling')->expectsOutputToContain('would change')->assertSuccessful();
        $this->assertNull($bill->fresh()->epf_ceiling);
        $this->assertSame($oldTax, (string) $tax->fresh()->rounded_total);

        // Paid: never changed.
        $bill->forceFill(['status' => 'paid'])->save();
        $this->artisan('bills:apply-epf-ceiling', ['--apply' => true])->expectsOutputToContain('kept: paid')->assertSuccessful();
        $this->assertNull($bill->fresh()->epf_ceiling);

        // Unpaid: recalculated, numbers kept, logged.
        $bill->forceFill(['status' => 'submitted'])->save();
        $this->artisan('bills:apply-epf-ceiling', ['--apply' => true])->expectsOutputToContain('recalculated')->assertSuccessful();
        $fresh = $bill->fresh();
        $this->assertSame('25000', $fresh->epf_ceiling);
        $this->assertSame('6500.00', number_format((float) $fresh->epf, 2, '.', ''));
        $this->assertSame($no, $fresh->invoice_no, 'number kept');
        $this->assertSame($tax->number, $tax->fresh()->number, 'tax invoice number kept');
        $this->assertNotSame($oldTax, (string) $tax->fresh()->rounded_total, 'tax invoice total follows');
        $this->assertTrue(\App\Models\ActivityLog::query()->where('note', 'like', 'EPF wage ceiling ₹25,000 applied%')->exists());
        $this->artisan('bills:apply-epf-ceiling', ['--apply' => true])->expectsOutputToContain('already up to date')->assertSuccessful();
    }

    public function test_salary_payout_deducts_12_percent_on_the_month_ceiling(): void
    {
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
        $lines = app(SalaryPayoutSheet::class)->lines(AttendanceSheet::query()->firstOrFail());
        foreach ($lines as $l) {
            $this->assertSame(300000, $l['epf'], '12% of 25,000 = 3,000 for '.$l['employee']->name);
        }
        $html = view('pdf.salary-payouts', ['sheet' => AttendanceSheet::query()->firstOrFail(), 'lines' => $lines, 'agency' => AttendanceSheet::query()->firstOrFail()->project->contract->agency])->render();
        $this->assertStringContainsString('earned wages up to ₹25,000', $html);
    }
}
