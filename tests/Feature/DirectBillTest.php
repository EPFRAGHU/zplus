<?php

namespace Tests\Feature;

use App\Http\Controllers\WageRuleController;
use App\Models\Agency;
use App\Models\AttendanceSheet;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\User;
use App\Models\WageExtra;
use App\Models\WageRule;
use App\Models\WageRulePost;
use App\Services\Attendance\AttendanceService;
use App\Services\Billing\InvoiceGenerator;
use App\Support\Agency\AgencyContext;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Owner, 9 Dec 2026: Z Plus direct bills (one bill = the tax invoice, no sub-bills), checked against the owner's own
 * October 2026 bills: ASI US-II ₹18,473, CRPF ₹46,984, CPWD BBSR ₹38,693, CPWD Berhampur ₹55,335, Khurda Cook ₹2,21,080,
 * TBPM Security ₹3,96,393; OCC's order (service charge 4% on wages, bonus and allowance after it); lines added by hand.
 */
class DirectBillTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    /** ASI US-I work order (from the set-up command) with one post at $rate, October 2026 locked, days set per person. */
    private function month(string $rate, array $days, string $preset, array $staff = [], array $post = [], string $month = '2026-10-01'): AttendanceSheet
    {
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $this->artisan('zplus:setup-asi', ['--apply' => true])->assertSuccessful();
        $project = AgencyContext::unscoped(fn () => Project::query()->with('posts', 'contract')->where('code', 'ASI-US-I')->firstOrFail());
        $project->posts->first()->update($post + ['rate' => $rate, 'sanctioned_qty' => count($days)]);
        foreach (array_keys($days) as $i) {
            Employee::query()->create($staff + ['name' => 'Worker '.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT).' (sample)', 'emp_code' => Employee::nextCode(), 'agency_id' => $project->contract->agency_id,
                'client_id' => $project->contract->client_id, 'post_id' => $project->posts->first()->id, 'joining_date' => '2026-01-01', 'status' => 'active',
                'pf_applicable' => true, 'esic_applicable' => true, 'tds_applicable' => false, 'bank_name' => 'SBI', 'account_number' => '3000000000'.$i]);
        }
        $p = WageRuleController::PRESETS[$preset];
        unset($p['label']);
        AgencyContext::unscoped(fn () => WageRule::query()->where('gem_contract_id', $project->gem_contract_id)->firstOrFail())->update($p + [
            'extra_hour_mode' => 'fixed', 'bill_sc_incl_gst' => false, 'bill_extras_after_sc' => false, 'bill_calendar_days' => false]);
        $service = app(AttendanceService::class);
        $this->admin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $sheet = $service->open($project, CarbonImmutable::parse($month));
        $service->lock($sheet, $this->admin, null);
        $sheet = $sheet->fresh('entries.employee');
        foreach ($sheet->entries->sortBy('employee.name')->values() as $i => $entry) {
            $entry->update(['paid_days' => $days[$i]]);
        }

        return $sheet->fresh();
    }

    private function bill(AttendanceSheet $sheet): Invoice
    {
        return app(InvoiceGenerator::class)->generate($sheet->fresh(), $this->admin);
    }

    /** The bill as printed (Word copy of the PDF view), for the layout checks; saved for a look when SHOT is set. */
    private function paper(Invoice $bill, string $name): string
    {
        $res = $this->actingAs($this->admin)->get(route('invoices.pdf', ['invoice' => $bill, 'format' => 'word']))->assertOk();
        preg_match('/Content-Location: file:\/\/\/C:\/document\.htm\r\n\r\n(.+?)\r\n--/s', $res->getContent(), $m);
        if (getenv('SHOT')) {
            file_put_contents(getenv('SHOT')."/{$name}.pdf", $this->actingAs($this->admin)->get(route('invoices.pdf', $bill))->getContent());
        }

        return base64_decode(preg_replace('/\s+/', '', $m[1]));
    }

    private function preset(string $name, array $over = []): array
    {
        return $over + WageRuleController::PRESETS[$name];
    }

    public function test_asi_us_ii_bill_matches_the_owners_sheet(): void
    {
        $sheet = $this->month('483', ['27.0'], 'asi');
        $this->assertTrue(WageRuleController::PRESETS['asi']['bill_sc_incl_gst']);
        $sheet->project->contract->wageRule->update(['bill_sc_incl_gst' => true]);
        $bill = $this->bill($sheet);

        $this->assertTrue($bill->direct);
        $this->assertNull($bill->tax_invoice_id);
        $this->assertSame(0, \App\Models\TaxInvoice::query()->count());   // no tax invoice: the bill is the tax invoice
        $this->assertMatchesRegularExpression('#^ZP/26-27/\d{3}$#', $bill->invoice_no);
        // 483 × 27 = 13,041; EPF 1,564.92 + EDLI 65.21 + admin 65.21 + ESI 423.83 = 15,160.16; SC 3.85% ÷ 1.18 = 494.63; GST; ₹18,472.66 → 18,473
        $this->assertSame(['13041.00', '1695.33', '423.83', '15160.16', '494.63', '15654.79', '18472.66', '18473.00'],
            [$bill->wages, $bill->epf, $bill->esic, $bill->subtotal, $bill->service_charge, $bill->taxable, $bill->total, $bill->rounded_total]);
        $this->assertSame([['designation' => 'Unskilled', 'rate' => '483.00', 'daily' => true, 'qty' => 1, 'days' => '27', 'amount' => '13041.00', 'place' => null, 'note' => null]], $bill->bill_rows['posts']);
        $this->assertSame(['2026-10-01', '2026-10-31'], [$bill->period_from->toDateString(), $bill->period_to->toDateString()]);
    }

    /** Owner's ASI_BILL.xlsx (20 Dec 2026), ZP/26-27/141 for November 2026: 30-day month → 26 days, ₹17,788. */
    public function test_asi_november_bill_matches_the_owners_workbook(): void
    {
        $sheet = $this->month('483', ['30.0'], 'asi', month: '2026-11-01');
        $sheet->project->contract->wageRule->update(['bill_sc_incl_gst' => true]);
        $bill = $this->bill($sheet);
        // 483 × 26 = 12,558; EPF 12% 1,506.96 + EDLI 62.79 + admin 62.79; ESI 3.25% 408.135; sub-total 14,598.675;
        // SC 3.85% = 562.049 ÷ 1.18 = 476.313; total 15,074.988; CGST + SGST 9% each; 17,788.486 → 17,788
        $this->assertSame('12558.00', $bill->wages);
        $this->assertSame('26', $bill->bill_rows['posts'][0]['days']);
        $this->assertSame('476.31', $bill->service_charge);
        $this->assertSame('17788.00', $bill->rounded_total);
        // printed in the ASI sheet layout (owner, 20 Dec 2026)
        $html = $this->paper($bill, 'asi');
        foreach (['HSN CODE', 'Sub-Divn', '998514', 'Generated Date', 'Bank Detail of Company', 'Bill for the period from', '1st Nov 2026 to 30th Nov 2026',
            'Service Charge @ 3.85% on sub total (including GST)', '562.05', '(Excluding GST)', '476.31', 'Sub Total', 'GST @ 18%', '17,788.00'] as $t) {
            $this->assertStringContainsString($t, $html, $t);
        }
    }

    public function test_crpf_epf_on_days_times_500_bonus_and_period_28th_to_27th(): void
    {
        $sheet = $this->month('693', ['26.0', '10.0', '10.0'], 'crpf');
        $sheet->project->contract->wageRule->update(['bill_sc_incl_gst' => true]);
        $bill = $this->bill($sheet);
        // 46 days: 31,878; EPF 12/0.5/0.5 of 23,000; ESI 1,036.04; bonus 46 × 57.72 = 2,655.12; ₹46,984.33 → 46,984
        $this->assertSame(['31878.00', '2990.00', '1036.04', '38559.16', '46984.00'], [$bill->wages, $bill->epf, $bill->esic, $bill->subtotal, $bill->rounded_total]);
        $this->assertSame(['2026-09-28', '2026-10-27'], [$bill->period_from->toDateString(), $bill->period_to->toDateString()]);
        $this->assertStringStartsWith('ZP/', $bill->ref_no);
        $this->assertStringEndsWith('/CRPF', $bill->ref_no);
    }

    public function test_cpwd_bbsr_extra_hours_cpoh_and_service_charge_3_26(): void
    {
        $sheet = $this->month('918', ['26.0'], 'cpwd_bbsr', ['esic_applicable' => false]);
        WageExtra::query()->create(['agency_id' => $sheet->project->contract->agency_id, 'attendance_sheet_id' => $sheet->id,
            'employee_id' => $sheet->entries->first()->employee_id, 'extra_hours' => '50']);
        $bill = $this->bill($sheet);
        // 23,868 + 50 × 114.75 = 29,605.50; CPOH 7.5% 2,220.41; SC 3.26% 965.14; total 32,791.05; GST; ₹38,693.44 → 38,693
        $this->assertSame(['29605.50', '0.00', '0.00', '29605.50', '965.14', '32791.05', '38693.00'], [$bill->wages, $bill->epf, $bill->esic, $bill->subtotal, $bill->service_charge, $bill->taxable, $bill->rounded_total]);
        $labels = array_column($bill->bill_rows['rows'], 'label');
        $this->assertContains('Extra hours (50 hours × ₹114.75)', $labels);
        $this->assertContains('CPOH @ 7.5% on sub-total', $labels);
        $this->assertSame('ZP/CPWD/BBSR/'.(int) substr($bill->invoice_no, -3), $bill->ref_no);
    }

    /** Owner, 9 Dec 2026: the direct bill as an Excel file, same rows as the PDF incl. lines added by hand. */
    public function test_direct_bill_excel(): void
    {
        $sheet = $this->month('918', ['26.0'], 'cpwd_bbsr', ['esic_applicable' => false]);
        $bill = $this->bill($sheet);
        $this->actingAs($this->admin)->post(route('invoices.extra-lines.store', $bill), ['description' => 'Uniform washing', 'quantity' => '2', 'rate' => '150.50'])->assertRedirect();
        $bill->refresh();

        $this->get(route('invoices.show', $bill))->assertOk()->assertSee('Bill (Excel)');
        $res = $this->get(route('invoices.excel', $bill))->assertOk();
        $file = tempnam(sys_get_temp_dir(), 'db').'.xlsx';
        file_put_contents($file, $res->streamedContent());
        $cells = collect(\PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet()->toArray(null, false, false))->flatten()->filter(fn ($v) => $v !== null && $v !== '')->values();
        @unlink($file);
        $this->assertTrue($cells->contains('Invoice No: '.$bill->invoice_no));
        $this->assertTrue($cells->contains('Ref No: '.$bill->ref_no));
        $this->assertTrue($cells->contains('CPOH @ 7.5% on sub-total'));
        $this->assertTrue($cells->contains(fn ($v) => is_string($v) && str_starts_with($v, 'Uniform washing')));
        $this->assertTrue($cells->contains((float) $bill->total));
        $this->assertTrue($cells->contains((float) $bill->rounded_total));

        // a regular sub-bill has no Excel here (its tax invoice has)
        $bill->forceFill(['direct' => false])->save();
        $this->get(route('invoices.excel', $bill))->assertNotFound();
    }

    public function test_cpwd_berhampur_epf_on_fixed_15000_and_esi_fixed_1200(): void
    {
        $sheet = $this->month('781', ['26.0', '26.0'], 'cpwd_berhampur');
        $sheet->project->contract->wageRule->update(['bill_sc_incl_gst' => true]);
        $bill = $this->bill($sheet);
        // 40,612; EPF 12% of 30,000 = 3,600; ESI 1,200 fixed; 45,412; SC 1,481.66; ₹55,334.52 → 55,335
        $this->assertSame(['40612.00', '3600.00', '1200.00', '45412.00', '1481.66', '55335.00'], [$bill->wages, $bill->epf, $bill->esic, $bill->subtotal, $bill->service_charge, $bill->rounded_total]);
    }

    public function test_khurda_cook_monthly_rate_and_plain_3_85_on_wages(): void
    {
        $sheet = $this->month('12000', array_fill(0, 13, '31.0'), 'monthly', [], ['man_day_rate' => false]);
        $sheet->project->contract->update(['billing_type' => 'monthly']);
        $bill = $this->bill($sheet);
        // 13 × 12,000 = 1,56,000; ESI 5,070; EPF 13% 20,280; SC 3.85% of wages 6,006; 1,87,356; ₹2,21,080.08 → 2,21,080
        $this->assertSame(['156000.00', '20280.00', '5070.00', '6006.00', '187356.00', '221080.00'], [$bill->wages, $bill->epf, $bill->esic, $bill->service_charge, $bill->taxable, $bill->rounded_total]);
    }

    public function test_tbpm_security_bills_every_day_for_the_sanctioned_posts(): void
    {
        $sheet = $this->month('528', ['26.0', '27.0'], 'tbpm_sg');
        $sheet->project->posts->first()->update(['sanctioned_qty' => 17]);
        $sheet->project->contract->wageRule->update(['bill_calendar_days' => true]);
        $bill = $this->bill($sheet);
        // 17 × 31 × 528 = 2,78,256; ESI 9,043.32; EPF 36,173.28; SC 3.85% of wages + EPF + ESI 12,453.70; ₹3,96,393.03 → 3,96,393
        $this->assertSame(['278256.00', '36173.28', '9043.32', '12453.70', '335926.30', '396393.00'], [$bill->wages, $bill->epf, $bill->esic, $bill->service_charge, $bill->taxable, $bill->rounded_total]);
        $this->assertSame([17, '527'], [$bill->bill_rows['posts'][0]['qty'], $bill->bill_rows['posts'][0]['days']]);
    }

    /** Owner's TBPM letter-head bill (20 Dec 2026), ZP/26-27/134 for November 2026: 12 + 5 guards × 30 days × ₹528 → ₹3,83,606. */
    public function test_tbpm_november_bill_matches_the_owners_workbook(): void
    {
        $sheet = $this->month('528', ['26.0', '27.0'], 'tbpm_sg', post: ['designation' => 'Security Guard'], month: '2026-11-01');
        $sheet->project->posts->first()->update(['sanctioned_qty' => 12]);
        $sheet->project->posts()->create(['designation' => 'Addl. Security Guard', 'sanctioned_qty' => 5, 'rate' => '528', 'man_day_rate' => true]);
        $sheet->project->contract->wageRule->update(['bill_calendar_days' => true]);
        $bill = $this->bill($sheet);
        // 12 × 30 × 528 = 1,90,080 + 5 × 30 × 528 = 79,200 → 2,69,280; ESIC 3.25% 8,751.60; EPF 13% 35,006.40; 3,13,038;
        // SC 3.85% (no ÷ 1.18) 12,051.96; 3,25,089.96; CGST + SGST 9% each 29,258.10; 3,83,606.16 → 3,83,606
        $this->assertSame(['269280.00', '35006.40', '8751.60', '12051.96', '325089.96', '383606.00'], [$bill->wages, $bill->epf, $bill->esic, $bill->service_charge, $bill->taxable, $bill->rounded_total]);
        $this->assertSame([[12, '360'], [5, '150']], array_map(fn ($p) => [$p['qty'], $p['days']], $bill->bill_rows['posts']));

        // TBPM letter-head "BILL" (owner, 20 Dec 2026): paragraph, rate per day and per month, ESIC before EPF, note under the post
        $sheet->project->posts()->where('designation', 'Addl. Security Guard')->update(['bill_note' => 'w.e.f -13.11.2023']);
        $sheet->project->contract->wageRule->update(['bill_layout' => 'tbpm', 'bill_sign_note' => 'Mob: 9337185573/94370-71819',
            'bill_intro' => 'Professional Charges for security Personnel deployed at TBP&M, Bhubaneswar for the Month of {period} vide your office work Order No- 4754/TBPM DATED.31/05/2023']);
        app(\App\Services\Billing\DirectBill::class)->refresh($bill->fresh());
        $html = $this->paper($bill->fresh(), 'tbpm');
        foreach (['SL No:- ', 'Month - November-26', 'for the Month of 1st Nov 2026 To 30th Nov 2026', 'Rate per Month/ head/8hrs', '15,840.00', '528.00',
            'w.e.f -13.11.2023', 'Total Monthly Wages', 'Total Including EPF/ESIC', 'Service charge (Including Wages, EPF, ESIC) @ 3.85%', 'On total by GOI', 'Mob: 9337185573/94370-71819'] as $t) {
            $this->assertStringContainsString(e($t) === $t ? $t : e($t), $html, $t);
        }
        $this->assertLessThan(strpos($html, 'EPF (13%) Cont. Employer share'), strpos($html, 'ESIC (3.25%) Cont. Employer share'));
        $this->assertStringNotContainsString('TAX INVOICE', $html);
    }

    /** Khurda in a 31-day month (owner, 20 Dec 2026): still ₹12,000 a month a cook, days shown as people × 31. */
    public function test_khurda_31_day_month_is_12000_a_month_and_days_people_times_31(): void
    {
        $sheet = $this->month('12000', array_fill(0, 7, '31.0'), 'monthly', [], ['man_day_rate' => false, 'designation' => 'Cook cum Attendant', 'place' => 'Thakarbapa ST Boys Hostel, Unit-3']);
        $sheet->project->contract->update(['billing_type' => 'monthly']);
        $bill = $this->bill($sheet);
        $this->assertSame([[7, '217', '84000.00']], array_map(fn ($p) => [$p['qty'], $p['days'], $p['amount']], $bill->bill_rows['posts']));
    }

    /** Khurda cooks (owner, 20 Dec 2026): one row per hostel, hostel name above COOK CUM ATTENDANT, rate per day and per month. */
    public function test_khurda_hostel_rows(): void
    {
        $sheet = $this->month('12000', array_fill(0, 3, '30.0'), 'monthly', [], ['man_day_rate' => false, 'designation' => 'Cook cum Attendant', 'place' => 'Thakarbapa ST Boys Hostel, Unit-3'], '2026-11-01');
        $sheet->project->contract->update(['billing_type' => 'monthly']);
        $first = $sheet->project->posts->first();
        $first->update(['sanctioned_qty' => 2]);
        $other = $sheet->project->posts()->create(['designation' => 'Cook cum Attendant', 'place' => 'SLN Boys Hostel, Unit-1, BBSR-1', 'sanctioned_qty' => 1, 'rate' => '12000']);
        \App\Models\Employee::query()->whereKey($sheet->entries->sortBy('employee.name')->last()->employee_id)->update(['post_id' => $other->id]);
        $sheet->project->contract->wageRule->update(['bill_layout' => 'hostel']);
        $bill = $this->bill($sheet->fresh());
        $this->assertSame([['Thakarbapa ST Boys Hostel, Unit-3', 2], ['SLN Boys Hostel, Unit-1, BBSR-1', 1]], array_map(fn ($p) => [$p['place'], $p['qty']], $bill->bill_rows['posts']));
        $this->assertSame('36000.00', $bill->wages);
        $html = $this->paper($bill, 'hostel');
        foreach (['Thakarbapa ST Boys Hostel, Unit-3', 'SLN Boys Hostel, Unit-1, BBSR-1', 'Rate per day', 'Rate per month', '400.00', '12,000.00', '24,000.00'] as $t) {
            $this->assertStringContainsString($t, $html, $t);
        }
    }

    public function test_occ_service_charge_on_wages_then_bonus_and_allowance(): void
    {
        $sheet = $this->month('522', ['34.0', '25.0'], 'occ');
        $sheet->project->contract->wageRule->update(['bill_extras_after_sc' => true]);
        WageRulePost::query()->create(['agency_id' => $sheet->project->contract->agency_id, 'post_id' => $sheet->entries->first()->employee->post_id,
            'bonus_monthly' => '1131', 'allowance_monthly' => '1000']);
        $bill = $this->bill($sheet);
        // wages 59 × 522 = 30,798 (double duty, no cap); SC 4% = 1,231.92; ESI 1,000.94; EPF 4,003.74; sub-total 35,802.68
        // bonus 1,131 + 1,087.50 = 2,218.50 and allowance 1,000 + 961.54 = 1,961.54 added after the service charge (no SC on them)
        $this->assertSame(['30798.00', '4003.74', '1000.94', '35802.68', '1231.92', '41214.63'], [$bill->wages, $bill->epf, $bill->esic, $bill->subtotal, $bill->service_charge, $bill->taxable]);
        $labels = array_column($bill->bill_rows['rows'], 'label');
        $this->assertLessThan(array_search('Bonus', $labels), array_search('Service charge @ 4% on wages', $labels));
    }

    public function test_lines_added_by_hand_period_and_who_may_change_them(): void
    {
        $sheet = $this->month('483', ['27.0'], 'asi');
        $bill = $this->bill($sheet);
        $before = (float) $bill->taxable;
        $accounts = User::factory()->create(['role' => 'accounts']);

        $this->actingAs($accounts)->get(route('invoices.show', $bill))->assertOk()->assertSee('Bill / Tax invoice')->assertSee('Add line')->assertDontSee('Add to tax invoice');
        $this->post(route('invoices.extra-lines.store', $bill), ['description' => 'Uniform washing', 'quantity' => '2', 'rate' => '150.50'])->assertRedirect();
        $bill->refresh();
        $this->assertSame('301.00', $bill->extraLines->first()->amount);
        $this->assertEqualsWithDelta($before + 301, (float) $bill->taxable, 0.001);
        $this->assertEqualsWithDelta(((float) $bill->taxable) * 1.18, (float) $bill->total, 0.01);
        $this->post(route('invoices.extra-lines.store', $bill), ['description' => 'Fixed', 'amount' => '-50'])->assertRedirect();
        $this->assertEqualsWithDelta($before + 251, (float) $bill->fresh()->taxable, 0.001);
        $this->post(route('invoices.extra-lines.store', $bill), ['description' => ''])->assertSessionHasErrors('description');
        $this->delete(route('invoices.extra-lines.destroy', [$bill, $bill->extraLines->first()]))->assertRedirect();
        $this->assertEqualsWithDelta($before - 50, (float) $bill->fresh()->taxable, 0.001);

        $this->put(route('invoices.bill-details', $bill), ['period_from' => '2026-09-28', 'period_to' => '2026-10-27', 'ref_no' => 'ZP/ASI/9', 'invoice_date' => '2026-11-12'])->assertRedirect();
        $bill->refresh();
        $this->assertSame(['2026-09-28', '2026-10-27', 'ZP/ASI/9', '2026-11-12'], [$bill->period_from->toDateString(), $bill->period_to->toDateString(), $bill->ref_no, $bill->invoice_date->toDateString()]);
        $this->put(route('invoices.bill-details', $bill), ['period_from' => '2026-10-27', 'period_to' => '2026-09-28'])->assertSessionHasErrors('period_to');

        $pdf = $this->get(route('invoices.pdf', ['invoice' => $bill, 'format' => 'word']))->assertOk();
        preg_match('/Content-Location: file:\/\/\/C:\/document\.htm\r\n\r\n(.+?)\r\n--/s', $pdf->getContent(), $m);
        $html = base64_decode(preg_replace('/\s+/', '', $m[1]));
        $this->assertStringContainsString('TAX INVOICE', $html);
        $this->assertStringContainsString('28th Sep 2026 to 27th Oct 2026', $html);   // ASI sheet layout (owner, 20 Dec 2026)
        $this->assertStringContainsString('ZP/ASI/9', $html);
        $this->get(route('invoices.pdf', $bill))->assertOk()->assertHeader('content-type', 'application/pdf');

        // a paid bill is not changed
        $bill->update(['status' => 'paid']);
        $this->post(route('invoices.extra-lines.store', $bill), ['description' => 'Late', 'amount' => '10'])->assertSessionHasErrors('invoice');

        // other agency: not found
        $other = Agency::query()->withoutGlobalScopes()->whereKeyNot($bill->agency_id)->firstOrFail();
        $outsider = User::factory()->create(['role' => 'admin', 'agency_id' => $other->id]);
        $this->actingAs($outsider)->post(route('invoices.extra-lines.store', $bill), ['description' => 'X', 'amount' => '1'])->assertNotFound();
        $this->put(route('invoices.bill-details', $bill), ['period_from' => '2026-10-01', 'period_to' => '2026-10-31'])->assertNotFound();
    }

    public function test_recalculate_follows_changed_rules_and_keeps_the_number(): void
    {
        $sheet = $this->month('483', ['27.0'], 'asi');
        $bill = $this->bill($sheet);
        $number = $bill->invoice_no;
        $sheet->project->contract->wageRule->update(['bill_sc_percent' => '4', 'bill_sc_base' => 'wages', 'bill_sc_incl_gst' => false]);
        [$old, $new] = app(InvoiceGenerator::class)->recalculate($bill->fresh(), $this->admin);
        $this->assertNotSame($old, $new);
        $this->assertSame([$number, '521.64'], [$bill->fresh()->invoice_no, $bill->fresh()->service_charge]);   // 4% of 13,041
    }
}
