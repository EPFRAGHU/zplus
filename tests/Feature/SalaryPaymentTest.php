<?php

namespace Tests\Feature;

use App\Models\AttendanceSheet;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\SalaryPayment;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Services\Billing\InvoiceGenerator;
use App\Services\Payroll\SalaryPayoutSheet;
use App\Support\Agency\AgencyContext;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/**
 * Owner, 14 Dec 2026: salary marked paid after the bank letter (date + SBI / NEFT references) locks the company's month
 * for changes except payments received; wage slips (Form VIII-C, Annexure II) are issued only then.
 */
class SalaryPaymentTest extends TestCase
{
    use RefreshDatabase;

    private AttendanceSheet $sheet;

    private Invoice $bill;

    private User $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->withoutOwnerApproval();
        $this->seed(DemoSeeder::class);
        $this->artisan('zplus:setup-asi', ['--apply' => true])->assertSuccessful();
        $project = AgencyContext::unscoped(fn () => Project::query()->with('posts', 'contract')->where('code', 'ASI-US-I')->firstOrFail());
        foreach (['Worker One (sample)', 'Worker Two (sample)'] as $i => $name) {
            Employee::query()->create(['name' => $name, 'father_name' => 'Father '.$i, 'uan' => '10000000000'.$i, 'emp_code' => Employee::nextCode(),
                'agency_id' => $project->contract->agency_id, 'client_id' => $project->contract->client_id, 'post_id' => $project->posts->first()->id,
                'joining_date' => '2026-10-01', 'status' => 'active', 'pf_applicable' => true, 'esic_applicable' => true,
                'bank_name' => 'State Bank of India', 'account_holder' => strtoupper($name), 'account_number' => '3000000000'.$i, 'ifsc' => 'SBIN0000001']);
        }
        $admin = User::factory()->create(['role' => 'admin']);
        $service = app(AttendanceService::class);
        $sheet = $service->open($project, CarbonImmutable::parse('2026-10-01'));
        $service->lock($sheet, $admin, null);
        $this->sheet = $sheet->fresh('project.contract');
        $this->bill = app(InvoiceGenerator::class)->generate($this->sheet, $admin);
        $this->accounts = User::factory()->create(['role' => 'accounts', 'agency_id' => $project->contract->agency_id]);
    }

    private function q(array $extra = []): array
    {
        return ['agency' => $this->sheet->project->contract->agency_id, 'month' => '2026-10'] + $extra;
    }

    private function markPaid(array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('salary-payments.store'), $this->q($extra + ['paid_on' => '2026-11-05', 'mode' => 'mixed', 'sbi_reference' => 'SBIREF1', 'neft_reference' => 'NEFTREF2', 'projects' => [$this->sheet->project_id]]));
    }

    public function test_salary_paid_locks_the_month_except_payments_and_opens_wage_slips(): void
    {
        $this->actingAs($this->accounts);
        // Before: no slips; the Bank Letter page offers "Mark salary paid".
        // Wage slips as soon as the bank letter data is ready (owner, 14 Dec 2026): dated today, "not yet marked paid".
        $early = $this->get(route('wage-register.slips', $this->q(['format' => 'word'])))->assertOk();
        preg_match('/Content-Location: file:\/\/\/C:\/document\.htm\r\n\r\n(.+?)\r\n--/s', $early->getContent(), $m0);
        $earlyHtml = base64_decode(preg_replace('/\s+/', '', $m0[1]));
        $this->assertStringContainsString('not yet marked paid', $earlyHtml);
        $this->assertStringContainsString(now()->timezone('Asia/Kolkata')->format('d.m.Y'), $earlyHtml);
        $this->assertSame(2, substr_count($earlyHtml, 'Net wages paid'));
        $this->get(route('bank-letters.index', $this->q()))->assertSee('Wage slips (PDF)');
        $this->get(route('bank-letters.index', $this->q()))->assertOk()->assertSee('Mark salary paid and lock')->assertSee('<b>To mark paid now:</b> 1 project', false)->assertSee('0 of 1 projects in the letter paid');

        $this->markPaid(['sbi_reference' => '', 'neft_reference' => ''])->assertSessionHasErrors('sbi_reference');
        $this->markPaid(['paid_on' => '2026-09-30'])->assertSessionHasErrors('paid_on');
        $this->markPaid()->assertSessionHasNoErrors();
        $paid = SalaryPayment::query()->firstOrFail();
        $this->assertTrue($paid->isPaid());
        $this->assertSame(2, $paid->employees);
        $this->assertSame('Paid on 05.11.2026 by SBI DCR + NEFT (SBI ref SBIREF1, NEFT ref NEFTREF2)', $paid->instrument());
        $this->assertSame([$this->sheet->project_id], $paid->projects()->pluck('project_id')->all());
        $this->assertStringContainsString('ASI-US-I', (string) $paid->scope);
        $this->markPaid()->assertSessionHasErrors('salary_paid');   // only once per project
        $this->get(route('bank-letters.index', $this->q()))->assertOk()->assertSee('Paid · locked')->assertSee('Wage slips (PDF)')
            ->assertSee('1 of 1 projects in the letter paid')->assertSee('Every project in the letter above is marked paid')->assertDontSee('>Reopen<', false);

        // Locked: attendance and bill changes are refused, with the reason.
        $this->post(route('attendance.unlock', $this->sheet), ['remarks' => 'correct a day'])->assertSessionHasErrors('salary_paid');
        $this->post(route('attendance.reset', $this->sheet), ['confirm' => 'RESET', 'reason' => 'start again'])->assertSessionHasErrors('salary_paid');
        $this->post(route('invoices.recalculate', $this->bill))->assertSessionHasErrors('salary_paid');
        $this->post(route('invoices.extra-lines.store', $this->bill), ['description' => 'Uniform', 'amount' => '100'])->assertSessionHasErrors('salary_paid');
        $this->put(route('invoices.bill-details', $this->bill), ['invoice_date' => '2026-11-02', 'period_from' => '2026-10-01', 'period_to' => '2026-10-31'])->assertSessionHasErrors('salary_paid');
        $this->post(route('invoices.number', $this->bill), ['number' => 'ZP/26-27/999'])->assertSessionHasErrors('salary_paid');
        $this->delete(route('invoices.destroy', $this->bill), ['reason' => 'not needed'])->assertSessionHasErrors('salary_paid');
        $this->assertSame(0, $this->bill->extraLines()->count());
        $this->assertSame('locked', $this->sheet->fresh()->status);
        try {
            app(InvoiceGenerator::class)->recalculate($this->bill->fresh(), $this->accounts);
            $this->fail('recalculate must refuse a salary-paid month');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('marked paid', $e->getMessage());
        }
        // Still open: sending the bill to the client (and so payments received).
        $this->post(route('invoices.status', $this->bill), ['status' => 'submitted'])->assertSessionDoesntHaveErrors('salary_paid');
        $this->assertSame('submitted', $this->bill->fresh()->status);

        // Wage slips: Form VIII-C, full account number for Accounts, the payment instrument, the payout figures.
        $this->get(route('wage-register.slips', $this->q()))->assertOk()->assertHeader('content-type', 'application/pdf');
        $word = $this->get(route('wage-register.slips', $this->q(['format' => 'word'])))->assertOk();
        preg_match('/Content-Location: file:\/\/\/C:\/document\.htm\r\n\r\n(.+?)\r\n--/s', $word->getContent(), $m);
        $html = base64_decode(preg_replace('/\s+/', '', $m[1]));
        $lines = app(SalaryPayoutSheet::class)->lines($this->sheet)->all();
        $this->assertStringNotContainsString('not yet marked paid', $html);
        foreach (['FORM – VIII-C', 'SECTION 50(3) OF CODE ON WAGES, 2019', 'Worker One (sample)', 'Worker Two (sample)', 'Father 0', '100000000000', '30000000000',
            'Paid on 05.11.2026 by SBI DCR + NEFT', 'M/S Z PLUS SURAKHYA SEVA', '01.10.2026 to 31.10.2026', number_format($lines[0]['net'] / 100, 2)] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertSame(2, substr_count($html, 'Net wages paid'));
        // HRA 20% of basic inside the wage (owner, 15 Dec 2026): 556 × 27 = 15,012.00 → Basic 12,510.00 + HRA 2,502.00; gross unchanged.
        foreach (['HRA 20% of basic', '12,510.00', '2,502.00', '463.33 / day', '92.67 / day', '15,012.00'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        // HRA set to 0 for the agency: no split, the whole wage is basic.
        $this->sheet->project->contract->agency->update(['hra_percent' => 0]);
        $word = $this->get(route('wage-register.slips', $this->q(['format' => 'word'])))->assertOk();
        preg_match('/Content-Location: file:\/\/\/C:\/document\.htm\r\n\r\n(.+?)\r\n--/s', $word->getContent(), $m);
        $html = base64_decode(preg_replace('/\s+/', '', $m[1]));
        $this->assertStringNotContainsString('HRA', $html);
        $this->assertStringContainsString('556.00 / day', $html);
    }

    public function test_project_wise_batches_and_only_a_super_admin_reopens(): void
    {
        $this->actingAs($this->accounts);
        // Another project (ASI-US-II) is still open: marking pays ASI-US-I only and leaves US-II for later.
        $other = AgencyContext::unscoped(fn () => Project::query()->with('posts', 'contract')->where('code', 'ASI-US-II')->firstOrFail());
        Employee::query()->create(['name' => 'Worker Three (sample)', 'emp_code' => Employee::nextCode(), 'agency_id' => $other->contract->agency_id,
            'client_id' => $other->contract->client_id, 'post_id' => $other->posts->first()->id, 'joining_date' => '2026-10-01', 'status' => 'active',
            'bank_name' => 'State Bank of India', 'account_number' => '30000000009', 'ifsc' => 'SBIN0000001']);
        $service = app(AttendanceService::class);
        $open = $service->open($other, CarbonImmutable::parse('2026-10-01'));
        $this->get(route('bank-letters.index', $this->q()))->assertSee('Attendance not approved yet (mark later, on its own): ASI-US-II');
        $this->markPaid(['projects' => [$this->sheet->project_id, $other->id]])->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'Not included (attendance not approved yet): ASI-US-II'));
        $first = SalaryPayment::query()->firstOrFail();
        $this->assertSame([$this->sheet->project_id], $first->projects()->pluck('project_id')->all());
        // US-II is not locked: its attendance can still be approved, and then paid in a second batch with its own references.
        $service->lock($open, User::factory()->create(['role' => 'admin']), null);
        $this->post(route('attendance.unlock', $open->fresh()), ['remarks' => 'correct a day'])->assertSessionDoesntHaveErrors('salary_paid');
        $service->lock($open->fresh(), User::factory()->create(['role' => 'admin']), null);
        $this->markPaid(['projects' => [$other->id], 'paid_on' => '2026-11-10', 'neft_reference' => 'NEFTLATER'])->assertSessionHasNoErrors();
        $this->assertSame(2, SalaryPayment::query()->count());
        $this->post(route('attendance.unlock', $open->fresh()), ['remarks' => 'correct a day'])->assertSessionHasErrors('salary_paid');
        // Wage slips: each slip with its own batch's date and reference.
        $word = $this->get(route('wage-register.slips', $this->q(['format' => 'word'])))->assertOk();
        preg_match('/Content-Location: file:\/\/\/C:\/document\.htm\r\n\r\n(.+?)\r\n--/s', $word->getContent(), $m);
        $html = base64_decode(preg_replace('/\s+/', '', $m[1]));
        $this->assertStringContainsString('NEFT ref NEFTREF2', $html);
        $this->assertStringContainsString('NEFT ref NEFTLATER', $html);
        $this->assertSame(3, substr_count($html, 'Net wages paid'));

        // Reopen: only a Super Admin; the batch's projects open again, the other batch stays locked.
        $this->post(route('salary-payments.reopen', $first), ['reason' => 'wrong UTR'])->assertForbidden();
        $owner = $this->makeDeveloper(User::factory()->create(['name' => 'Owner']));
        $this->actingAs($owner)->get(route('bank-letters.index', $this->q()))->assertSee('>Reopen<', false);
        $this->post(route('salary-payments.reopen', $first), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post(route('salary-payments.reopen', $first), ['reason' => 'Wrong NEFT reference entered'])->assertSessionHasNoErrors();
        $this->assertSame(['reopened', 0], [$first->fresh()->status, $first->projects()->count()]);
        $this->post(route('invoices.extra-lines.store', $this->bill), ['description' => 'Uniform', 'amount' => '100'])->assertSessionDoesntHaveErrors('salary_paid');
        $this->assertSame(1, $this->bill->extraLines()->count());
        $this->post(route('attendance.unlock', $open->fresh()), ['remarks' => 'correct a day'])->assertSessionHasErrors('salary_paid');
        $this->markPaid(['neft_reference' => 'NEFTREF3'])->assertSessionHasNoErrors();
        $this->assertTrue(\App\Services\Payroll\SalaryLock::isProjectPaid($this->sheet->project_id, '2026-10-01'));
        $this->assertSame('NEFTREF3', \App\Services\Payroll\SalaryLock::batchFor($this->sheet->project_id, '2026-10-01')->neft_reference);
    }

    /** Owner, 14 Dec 2026: one employee's slip, from the employee page, Employee Management and the Register of wages. */
    public function test_one_employees_wage_slip(): void
    {
        $this->actingAs($this->accounts);
        [$one, $two] = Employee::query()->whereIn('name', ['Worker One (sample)', 'Worker Two (sample)'])->orderBy('name')->get()->all();
        $q = $this->q(['employee' => $one->id]);
        $pdf = $this->get(route('wage-register.slips', $q))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('wage-slip-'.$one->emp_code.'-2026-10', (string) $pdf->headers->get('content-disposition'));
        $word = $this->get(route('wage-register.slips', $q + ['format' => 'word']))->assertOk();
        preg_match('/Content-Location: file:\/\/\/C:\/document\.htm\r\n\r\n(.+?)\r\n--/s', $word->getContent(), $m);
        $html = base64_decode(preg_replace('/\s+/', '', $m[1]));
        $this->assertStringContainsString('Worker One (sample)', $html);
        $this->assertStringNotContainsString('Worker Two (sample)', $html);
        $this->assertSame(1, substr_count($html, 'Net wages paid'));

        // A month without attendance for the employee: refused with the reason; an unknown employee: not found.
        $this->get(route('wage-register.slips', ['agency' => $q['agency'], 'month' => '2026-09', 'employee' => $one->id]))->assertNotFound();
        $this->get(route('wage-register.slips', $this->q(['employee' => 999999])))->assertNotFound();

        // Links where the employee is seen.
        $slip = e(route('wage-register.slips', $q));
        $this->get(route('employees.show', $one))->assertOk()->assertSee($slip, false);
        $this->get(route('staff.index', ['employee' => $one->id, 'month' => '2026-10']))->assertOk()->assertSee($slip, false);
        $this->get(route('bank-letters.index', $this->q()))->assertOk()->assertSee($slip, false)->assertSee('Wage slip');   // per row on the Bank Letter list
        $this->get(route('wage-register.show', $this->q()))->assertOk()->assertSee($slip, false)->assertSee(e(route('wage-register.slips', $this->q(['employee' => $two->id]))), false);
        // Work order-wise and project-wise slips stay as they were.
        $this->get(route('wage-register.slips', $this->q(['contract' => $this->sheet->project->gem_contract_id, 'project' => $this->sheet->project_id])))->assertOk();
    }
}
