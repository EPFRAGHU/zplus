<?php

namespace Tests\Feature;

use App\Http\Controllers\TaxInvoiceController;
use App\Models\Employee;
use App\Models\GemContract;
use App\Models\TaxInvoice;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Forwarding letter for each tax invoice (owner, 1 Dec 2026). */
class TaxForwardingLetterTest extends TestCase
{
    use RefreshDatabase;

    private User $dev;

    private TaxInvoice $tax;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $first = GemContract::query()->firstOrFail();
        $person = Employee::query()->whereNotNull('post_id')->firstOrFail();
        // A work order with two projects, so its tax invoice combines two sub-bills.
        $second = GemContract::query()->create(['agency_id' => $first->agency_id, 'client_id' => $first->client_id, 'bid_no' => 'GEM/2026/B/1', 'contract_no' => 'GEMC-000000000000002']);
        foreach (['AAA', 'BBB'] as $i => $code) {
            $post = $second->projects()->create(['name' => 'Project '.$code, 'code' => $code])->posts()->create(['designation' => 'Field Worker', 'sanctioned_qty' => 1, 'rate' => 20000]);
            Employee::query()->create(['emp_code' => 'ZP-80'.$i, 'name' => 'Worker '.$code, 'agency_id' => $person->agency_id, 'client_id' => $person->client_id, 'post_id' => $post->id, 'status' => 'active']);
        }
        $this->dev = $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
        $this->tax = TaxInvoice::query()->where('gem_contract_id', $second->id)->firstOrFail();
    }

    public function test_the_letter_names_the_tax_invoice_the_work_order_and_every_sub_bill(): void
    {
        $html = view('pdf.tax-forwarding-letter', TaxInvoiceController::pdfData($this->tax))->render();
        $amount = number_format((float) $this->tax->rounded_total, 2, '.', '');
        foreach (['Ref. No. '.$this->tax->number, 'Submission of Tax Invoice for the Month of Oct-2026', 'GEMC-000000000000002', 'Bid No:- GEM/2026/B/1',
            'Tax Invoice bearing No- '.$this->tax->number, 'Rs '.$amount, 'ZP/001/26-27(AAA)', 'ZP/001/26-27(BBB)', 'Project AAA', 'Total of the sub-bills', 'Enclosures'] as $t) {
            $this->assertStringContainsString(e($t), $html, $t);
        }
        $this->assertStringContainsString(e(\App\Support\AmountInWords::rupees($amount)), $html, 'amount in words');
    }

    public function test_button_pdf_and_one_page(): void
    {
        $this->actingAs($this->dev)->get(route('tax-invoices.show', $this->tax))->assertOk()
            ->assertSee('Forwarding letter')->assertSee(route('tax-invoices.forwarding-letter', $this->tax));
        $pdf = $this->get(route('tax-invoices.forwarding-letter', $this->tax))->assertOk()->assertHeader('content-type', 'application/pdf')->getContent();
        $this->assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $pdf), 'fits on one page');
        $this->assertSame(1, \App\Models\GeneratedDocument::query()->where('type', 'forwarding_letter')->where('documentable_id', $this->tax->id)->count(), 'recorded once');
    }

    public function test_one_page_with_many_sub_bills_and_with_the_taller_banner_letterhead(): void
    {
        $pages = fn (TaxInvoice $t) => preg_match_all('#/Type\s*/Page[^s]#', $this->actingAs($this->dev)->get(route('tax-invoices.forwarding-letter', $t))->getContent());
        // Two sub-bills on the SWACHHA-style banner letterhead (spilled before v2.61.1).
        $this->tax->agency->forceFill(['letterhead_style' => 'banner'])->save();
        $this->assertSame(1, $pages($this->tax->fresh()), 'banner, 2 sub-bills');

        // A work order with 14 projects.
        $first = GemContract::query()->firstOrFail();
        $person = Employee::query()->whereNotNull('post_id')->firstOrFail();
        $big = GemContract::query()->create(['agency_id' => $first->agency_id, 'client_id' => $first->client_id, 'bid_no' => 'GEM/2026/B/3', 'contract_no' => 'GEMC-000000000000003']);
        foreach (range(1, 14) as $i) {
            $post = $big->projects()->create(['name' => 'Project '.$i, 'title' => 'A long project title that would wrap in the letter table, number '.$i, 'code' => 'Q'.$i])
                ->posts()->create(['designation' => 'Field Worker', 'sanctioned_qty' => 1, 'rate' => 20000]);
            Employee::query()->create(['emp_code' => 'ZP-85'.$i, 'name' => 'Worker Q'.$i, 'agency_id' => $person->agency_id, 'client_id' => $person->client_id, 'post_id' => $post->id, 'status' => 'active']);
        }
        $this->artisan('demo:full-month', ['month' => '2026-11', '--force' => true])->assertSuccessful();
        $tax = TaxInvoice::query()->where('gem_contract_id', $big->id)->firstOrFail();
        $this->assertSame(14, $tax->subBills()->count());
        $this->assertSame(1, $pages($tax), 'banner, 14 sub-bills');
        $this->tax->agency->forceFill(['letterhead_style' => 'classic'])->save();
        $this->assertSame(1, $pages($tax->fresh()), 'classic, 14 sub-bills');
    }

    public function test_other_agency_cannot_open_it_and_an_operator_reads_it_like_the_tax_invoice(): void
    {
        $swh = \App\Models\Agency::query()->where('code', 'SWH')->firstOrFail();
        $this->actingAs(User::factory()->create(['role' => 'accounts', 'agency_id' => $swh->id]))
            ->get(route('tax-invoices.forwarding-letter', $this->tax))->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'supervisor', 'agency_id' => $this->tax->agency_id]))
            ->get(route('tax-invoices.forwarding-letter', $this->tax))->assertOk();   // Operators have read-only views, as for the tax invoice PDF
    }
}
