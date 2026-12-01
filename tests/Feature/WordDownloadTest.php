<?php

namespace Tests\Feature;

use App\Models\AttendanceSheet;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\TaxInvoice;
use App\Models\User;
use App\Support\Documents\WordFile;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Every PDF can also be downloaded as a Word file for editing (owner, 1 Dec 2026). */
class WordDownloadTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->owner = $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
    }

    /** @return array<string, string> */
    private function documents(): array
    {
        $bill = Invoice::query()->firstOrFail();
        $tax = TaxInvoice::query()->firstOrFail();
        $sheet = AttendanceSheet::query()->firstOrFail();
        $employee = Employee::query()->whereNotNull('post_id')->firstOrFail();
        $mb = ['agency' => $bill->agency_id, 'month' => '2026-10'];

        return [
            'sub-bill' => route('invoices.pdf', $bill),
            'covering letter' => route('invoices.covering-letter', $bill),
            'tax invoice' => route('tax-invoices.pdf', $tax),
            'forwarding letter' => route('tax-invoices.forwarding-letter', $tax),
            'attendance certificate' => route('attendance.certificate', $sheet),
            'salary payout sheet' => route('attendance.payouts', $sheet),
            'project bank letter' => route('attendance.bank-letter', $sheet),
            'appointment letter' => route('employees.appointment-letter', $employee),
            'month bill' => route('month-bill.pdf', $mb),
            'sub-bills statement' => route('month-bill.sub-bills', $mb),
            'consolidated statement' => route('month-bill.consolidated', $mb),
            'post-wise' => route('reports.post-wise.pdf', ['month' => '2026-10']),
            'post summary' => route('post-summary.pdf', ['month' => '2026-10', 'contract' => $bill->gem_contract_id]),
            'payments register' => route('payments.export', ['tab' => 'outstanding', 'format' => 'pdf']),
            'bank letter' => route('bank-letters.pdf', $mb),
            'NEFT file' => route('bank-letters.neft-pdf', $mb),
        ];
    }

    public function test_every_pdf_also_downloads_as_word_with_the_same_content(): void
    {
        $this->actingAs($this->owner);
        foreach ($this->documents() as $name => $url) {
            $pdf = $this->get($url);
            $this->assertSame(200, $pdf->status(), "{$name} PDF");
            $this->assertStringStartsWith('application/pdf', $pdf->headers->get('content-type'), "{$name} PDF");

            $word = $this->get($url.(str_contains($url, '?') ? '&' : '?').'format=word');
            $this->assertSame(200, $word->status(), "{$name} Word");
            $this->assertSame('application/msword', $word->headers->get('content-type'), $name);
            $this->assertMatchesRegularExpression('/attachment; filename=".+\.doc"/', $word->headers->get('content-disposition'), $name);
            $body = $word->getContent();
            $this->assertStringStartsWith('MIME-Version: 1.0', $body, $name);
            preg_match('/Content-Location: file:\/\/\/C:\/document\.htm\r\n\r\n(.+?)\r\n--/s', $body, $m);
            $html = base64_decode(preg_replace('/\s+/', '', $m[1]));
            $this->assertStringContainsString('WordSection1', $html, $name);
            $this->assertStringNotContainsString('DejaVu', $html, $name);
            $this->assertStringNotContainsString('position:fixed', $html, $name);
        }
    }

    public function test_the_sub_bill_word_file_carries_the_bill_figures(): void
    {
        $bill = Invoice::query()->firstOrFail();
        $body = $this->actingAs($this->owner)->get(route('invoices.pdf', $bill).'?format=word')->getContent();
        preg_match('/document\.htm\r\n\r\n(.+?)\r\n--/s', $body, $m);
        $html = base64_decode(preg_replace('/\s+/', '', $m[1]));
        $this->assertStringContainsString($bill->invoice_no, $html);
        $this->assertStringContainsString(number_format((float) $bill->rounded_total, 2, '.', ''), $html);
        $this->actingAs($this->owner)->get(route('invoices.show', $bill))->assertSee('Sub-bill (Word)')->assertSee('format=word', false);
    }

    public function test_logo_images_are_embedded_and_the_footer_moves_to_the_end(): void
    {
        $logo = 'data:image/png;base64,'.base64_encode('PNGDATA');
        $out = WordFile::fromHtml('<html><head><style>@page { margin: 10px; } body { font-family: "DejaVu Sans"; }</style></head><body>'
            .'<div style="position:fixed;left:0;right:0;bottom:-18px;text-align:center">Website: x</div><img src="'.$logo.'"><p>Body</p></body></html>', 'landscape');
        $this->assertStringContainsString("Content-Type: image/png\r\nContent-Transfer-Encoding: base64\r\nContent-Location: file:///C:/image1.png", $out);
        preg_match('/document\.htm\r\n\r\n(.+?)\r\n--/s', $out, $m);
        $html = base64_decode(preg_replace('/\s+/', '', $m[1]));
        $this->assertStringContainsString('src="image1.png"', $html);
        $this->assertStringContainsString('mso-page-orientation: landscape', $html);
        $this->assertLessThan(strpos($html, 'Website: x'), strpos($html, '<p>Body</p>'), 'footer at the end');
        $this->assertStringNotContainsString('margin: 10px', $html);
    }

    public function test_word_is_for_staff_only_and_other_agencies_get_nothing(): void
    {
        $bill = Invoice::query()->firstOrFail();
        $swh = \App\Models\Agency::query()->where('code', 'SWH')->firstOrFail();
        $supervisor = User::factory()->create(['role' => 'supervisor', 'agency_id' => $bill->agency_id]);
        $this->actingAs($supervisor)->get(route('attendance.certificate', AttendanceSheet::query()->firstOrFail()))->assertOk();
        $this->get(route('attendance.certificate', AttendanceSheet::query()->firstOrFail()).'?format=word')->assertForbidden();
        $this->get(route('invoices.show', $bill))->assertDontSee('format=word', false);

        $this->actingAs(User::factory()->create(['role' => 'accounts', 'agency_id' => $swh->id]))
            ->get(route('invoices.pdf', $bill).'?format=word')->assertNotFound();
    }
}
