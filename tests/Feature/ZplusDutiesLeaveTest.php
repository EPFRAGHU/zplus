<?php

namespace Tests\Feature;

use App\Models\AttendanceSheet;
use App\Models\Employee;
use App\Models\Post;
use App\Models\Project;
use App\Models\User;
use App\Models\WageExtra;
use App\Models\WageRule;
use App\Services\Attendance\AttendanceCodes;
use App\Services\Attendance\AttendanceService;
use App\Services\Billing\InvoiceGenerator;
use App\Services\Payroll\BankLetter;
use App\Services\Payroll\SalaryPayoutSheet;
use App\Support\Agency\AgencyContext;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Owner, 20 Dec 2026 (Z Plus): Off and 2 / 3 duties in attendance (paid per duty, cap on days), leave from / to with the
 * rejoining date, pay by hand, reliever (shown, not paid or billed), same bank account on guard / sweeper posts, overtime
 * in attendance, service charge switches, salary batch filter, delete options on by default with fix-it links.
 */
class ZplusDutiesLeaveTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private Post $post;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->withoutOwnerApproval();
        $this->seed(DemoSeeder::class);
        $this->artisan('zplus:setup-asi', ['--apply' => true])->assertSuccessful();
        $this->project = AgencyContext::unscoped(fn () => Project::query()->with('posts', 'contract.agency')->where('code', 'ASI-US-I')->firstOrFail());
        $this->post = $this->project->posts->first();
        $this->post->update(['designation' => 'Security Guard', 'sanctioned_qty' => 3, 'rate' => '600']);
        $this->admin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
    }

    private function staff(string $name, array $extra = []): Employee
    {
        return Employee::query()->create($extra + ['name' => $name, 'emp_code' => Employee::nextCode(), 'agency_id' => $this->project->contract->agency_id,
            'client_id' => $this->project->contract->client_id, 'post_id' => $this->post->id, 'joining_date' => '2026-10-01', 'status' => 'active',
            'bank_name' => 'State Bank of India', 'account_number' => '30000000'.random_int(1000, 9999), 'ifsc' => 'SBIN0000001']);
    }

    private function sheet(): AttendanceSheet
    {
        return app(AttendanceService::class)->open($this->project, CarbonImmutable::parse('2026-10-01'));
    }

    public function test_codes_offered_by_agency_and_post_and_counted_per_duty(): void
    {
        $this->assertArrayHasKey('OFF', AttendanceCodes::choices(true, 1));
        $this->assertArrayNotHasKey('2', AttendanceCodes::choices(true, 1));
        $this->assertArrayNotHasKey('1', AttendanceCodes::choices(true, 1));
        $this->assertArrayHasKey('1', AttendanceCodes::choices(true, 2));
        $this->assertSame(3, (new Post(['designation' => 'Security Guard', 'max_duties' => 1]))->maxDuties());   // from the designation
        $this->assertSame(2, (new Post(['designation' => 'MTS', 'max_duties' => 1]))->maxDuties());
        $this->assertSame(1, (new Post(['designation' => 'Academic Programme Manager', 'max_duties' => 1]))->maxDuties());
        $this->assertSame(2, (new Post(['designation' => 'Security Guard', 'max_duties' => 2]))->maxDuties());   // own setting wins
        $this->assertArrayHasKey('2', AttendanceCodes::choices(true, 2));
        $this->assertArrayNotHasKey('3', AttendanceCodes::choices(true, 2));
        $this->assertArrayHasKey('3', AttendanceCodes::choices(true, 3));
        $this->assertArrayNotHasKey('OFF', AttendanceCodes::choices(false, 3));   // SWACHHA unchanged
        $this->assertArrayNotHasKey('2', AttendanceCodes::choices(false, 3));
        $this->assertArrayNotHasKey('LV', AttendanceCodes::choices(true, 3));     // set from the leave, never chosen
        $this->assertSame('7.0', AttendanceCodes::paidDays(['P', '1', '2', '3', 'OFF', 'LV', 'A']));
        $this->assertSame(['days_halves' => 6, 'extra' => 3], AttendanceCodes::duties(['P', '2', '3', 'OFF']));
        $this->assertSame('7', AttendanceCodes::workedDuties(['P', '1', '2', '3', 'OFF', 'SUN', 'CL', 'LV', 'A']));   // duties worked only
        $this->assertSame('1.5', AttendanceCodes::workedDuties(['P', 'HD']));
    }

    public function test_duties_saved_only_up_to_the_posts_limit(): void
    {
        $this->post->update(['designation' => 'MTS']);   // at most 2 duties a day (from the designation)
        $e = $this->staff('Guard One (sample)');
        $sheet = $this->sheet();
        $entry = $sheet->entries->firstWhere('employee_id', $e->id);
        $codes = array_fill(1, 31, 'P');
        $codes[1] = '3';
        $this->expectExceptionMessage('most duties a day: 2');
        app(AttendanceService::class)->save($sheet, [$entry->id => $codes]);
    }

    public function test_duties_paid_on_top_of_the_26_27_day_cap(): void
    {
        $this->post->update(['max_duties' => 3]);
        $e = $this->staff('Guard Two (sample)');
        $sheet = $this->sheet();
        $entry = $sheet->entries->firstWhere('employee_id', $e->id);
        $codes = array_fill(1, 31, 'P');                    // 31 days present
        foreach ([1, 2, 3, 4, 5] as $d) {
            $codes[$d] = '2';                                // 5 days with 2 duties
        }
        $codes[6] = '3';                                     // 1 day with 3 duties
        $codes[7] = 'OFF';
        app(AttendanceService::class)->save($sheet, [$entry->id => $codes]);
        $this->assertSame('37.0', (string) $entry->fresh()->paid_days);   // 30 days + 7 extra duties
        $this->actingAs($this->admin)->get(route('attendance.show', $sheet))->assertOk()->assertSee('>Duties<', false)->assertSee('att-duties">37<', false);
        AgencyContext::unscoped(fn () => WageRule::query()->where('gem_contract_id', $this->project->gem_contract_id)->update(['day_cap' => true]));
        $line = app(SalaryPayoutSheet::class)->lines($sheet->fresh())->firstWhere('employee.id', $e->id);
        $this->assertSame('34.0', $line['paid_days']);       // capped at 27 days (31-day month) + 7 extra duties
        $this->assertSame(34 * 600 * 100, $line['basic']);
    }

    public function test_leave_days_are_lv_and_come_back_on_rejoining(): void
    {
        $e = $this->staff('Guard Three (sample)');
        $sheet = $this->sheet();
        $this->actingAs($this->admin)->post(route('employees.leaves.store', $e), ['from_date' => '2026-10-10', 'to_date' => '2026-10-20', 'reason' => 'Medical'])->assertRedirect();
        $entry = $sheet->entries()->where('employee_id', $e->id)->first();
        $this->assertSame('LV', $entry->codes[10]);
        $this->assertSame('LV', $entry->codes[20]);
        $this->assertNotSame('LV', $entry->codes[21]);
        $this->assertSame(31 - 11, (int) AttendanceCodes::paidDays(array_map(fn ($c) => $c === 'LV' ? 'LV' : 'P', $entry->codes)));
        $this->actingAs($this->admin)->get(route('attendance.show', $sheet))->assertOk()->assertSee('On leave from 10.10.2026');

        $leave = $e->leaves()->first();
        $this->actingAs($this->admin)->patch(route('employee-leaves.rejoin', $leave), ['rejoin_date' => '2026-10-15'])->assertRedirect();
        $entry->refresh();
        $this->assertSame('LV', $entry->codes[14]);
        $this->assertSame('A', $entry->codes[15]);           // back from the rejoining date, to be entered

        app(AttendanceService::class)->lock($sheet->fresh(), $this->admin, null);
        $this->actingAs($this->admin)->delete(route('employee-leaves.destroy', $leave))->assertSessionHasErrors('leave');
        $this->assertDatabaseHas('employee_leaves', ['id' => $leave->id]);
    }

    public function test_pay_by_hand_and_reliever_are_left_out_of_the_bank_and_the_bill(): void
    {
        $paid = $this->staff('Guard Paid (sample)');
        $hand = $this->staff('Guard Cash (sample)', ['pay_by_hand' => true]);
        $rel = $this->staff('Guard Reliever (sample)', ['is_reliever' => true]);
        $sheet = $this->sheet();
        app(AttendanceService::class)->lock($sheet, $this->admin, null);
        $sheet = $sheet->fresh('project.contract');

        $lines = app(SalaryPayoutSheet::class)->lines($sheet)->keyBy('employee.id');
        $this->assertTrue($lines[$rel->id]['reliever']);
        $this->assertSame(0, $lines[$rel->id]['net']);
        $this->assertGreaterThan(0, $lines[$rel->id]['reliever_net']);

        $letter = app(BankLetter::class)->build($this->project->contract->agency, CarbonImmutable::parse('2026-10-01'), collect([$sheet]));
        $this->assertSame([$hand->id], $letter['hand']->pluck('employee.id')->all());
        $this->assertSame([$paid->id], $letter['sbi']->pluck('employee.id')->all());
        $this->assertSame($lines[$paid->id]['net'], $letter['total']);

        $this->actingAs($this->admin)->get(route('staff.payments', ['from' => '2026-10', 'to' => '2026-10', 'channel' => 'hand']))
            ->assertOk()->assertSee('Guard Cash (sample)')->assertDontSee('Guard Paid (sample)');
    }

    public function test_reliever_is_not_billed_on_a_regular_sub_bill(): void
    {
        $contract = AgencyContext::unscoped(fn () => \App\Models\GemContract::query()->where('contract_no', 'GEMC-511687731718030')->firstOrFail());
        $mph = $contract->projects()->where('code', 'MPH')->first();
        $rel = Employee::query()->where('name', 'Ritu Panda (sample)')->first();
        $rel->update(['is_reliever' => true]);
        $service = app(AttendanceService::class);
        $sheet = $service->open($mph, CarbonImmutable::parse('2026-10-01'));
        $service->lock($sheet, $this->admin, null);
        $bill = app(InvoiceGenerator::class)->generate($sheet->fresh(), $this->admin);
        $this->assertSame(['Amit Kumar (sample)'], $bill->lines()->pluck('employee_name')->all());
    }

    /** Owner, 30 Dec 2026: a reliever is marked "(R)" and listed right after the main guard of the same post. */
    public function test_reliever_is_marked_r_and_listed_after_the_main_guard(): void
    {
        $this->staff('Zubin Guard (sample)');
        $this->staff('Anil Reliever (sample)', ['is_reliever' => true]);
        $sheet = $this->sheet()->fresh(['entries.employee']);

        $this->assertSame(['Zubin Guard (sample)', 'Anil Reliever (sample)'],
            $sheet->orderedEntries()->pluck('employee.name')->filter(fn ($n) => in_array($n, ['Zubin Guard (sample)', 'Anil Reliever (sample)'], true))->values()->all());
        $this->assertSame('Anil Reliever (sample) (R)', $sheet->orderedEntries()->firstWhere('employee.name', 'Anil Reliever (sample)')->employee->displayName());

        $this->actingAs($this->admin)->get(route('attendance.show', $sheet))->assertOk()
            ->assertSeeInOrder(['Zubin Guard (sample)', 'Anil Reliever (sample) (R)', 'Reliever · not paid']);
        $sheet->load('entries.employee.post', 'project.contract.client', 'project.contract.agency');
        $html = view('pdf.attendance-certificate', ['sheet' => $sheet, 'showBank' => false])->render();
        $this->assertStringContainsString('Anil Reliever (sample) (R)', $html);
        $this->assertStringContainsString('= reliever: works the others', $html);
    }

    public function test_same_bank_account_warns_on_guard_posts_and_is_refused_elsewhere(): void
    {
        $first = $this->staff('Ramesh (sample)', ['account_number' => '123456789012']);
        $form = ['agency_id' => $first->agency_id, 'post_id' => $this->post->id, 'name' => 'Ramesh second ID (sample)', 'status' => 'active',
            'account_number' => '123456789012', 'ifsc' => 'SBIN0000001', 'pay_by_hand' => '0'];
        $this->actingAs($this->admin)->post(route('employees.store'), $form)->assertSessionHasErrors('same_account');
        $this->assertSame(1, Employee::query()->where('name', 'like', 'Ramesh%')->count());
        // "Yes": the typed number is kept from the warning, so it need not be typed again
        $this->actingAs($this->admin)->post(route('employees.store'), ['account_number' => ''] + $form + ['confirm_same_account' => '1'])->assertSessionHasNoErrors();
        $second = Employee::query()->where('name', 'Ramesh second ID (sample)')->firstOrFail();
        $this->assertSame('123456789012', $second->account_number);

        $other = AgencyContext::unscoped(fn () => Post::query()->where('designation', 'Academic Programme Manager')->first());
        $other->update(['sanctioned_qty' => 5]);
        $this->actingAs($this->admin)->post(route('employees.store'), ['post_id' => $other->id, 'name' => 'Third (sample)', 'confirm_same_account' => '1'] + $form)
            ->assertSessionHasErrors('account_number');
    }

    public function test_overtime_typed_in_attendance_is_saved_as_extra_hours(): void
    {
        $e = $this->staff('Guard OT (sample)');
        AgencyContext::unscoped(fn () => WageRule::query()->where('gem_contract_id', $this->project->gem_contract_id)->update(['extra_hour_mode' => 'fixed', 'extra_hour_rate' => null]));
        $this->actingAs($this->admin)->get(route('attendance.show', $this->sheet()))->assertOk()->assertSee('Set ₹ per hour');   // no rate yet: the column says where to set it
        AgencyContext::unscoped(fn () => WageRule::query()->where('gem_contract_id', $this->project->gem_contract_id)->update(['extra_hour_mode' => 'fixed', 'extra_hour_rate' => '80']));
        $sheet = $this->sheet();
        $entry = $sheet->entries->firstWhere('employee_id', $e->id);
        $this->actingAs($this->admin)->get(route('attendance.show', $sheet))->assertOk()->assertSee('OT hours');
        $this->actingAs($this->admin)->get(route('attendance.show', $sheet))->assertSee('name="oth['.$entry->id.'][1]"', false);   // a box under each day
        // hours under each day's mark (owner, 21 Dec 2026): 4 + 2.5 + 6 = 12.5 hours for the month
        $this->actingAs($this->admin)->put(route('attendance.update', $sheet), ['codes' => [$entry->id => array_fill(1, 31, 'P')], 'oth' => [$entry->id => [3 => '4', 10 => '2.5', 25 => '6', 26 => '']]])->assertSessionHasNoErrors();
        $this->assertEquals([3 => 4, 10 => 2.5, 25 => 6], $entry->fresh()->ot_hours);
        $this->assertSame(12.5, $entry->fresh()->otTotal());
        $this->assertSame('12.50', (string) WageExtra::query()->where('attendance_sheet_id', $sheet->id)->where('employee_id', $e->id)->value('extra_hours'));
        $this->actingAs($this->admin)->get(route('attendance.show', $sheet))->assertSee('att-ot-total">12.5<', false);
        $line = app(SalaryPayoutSheet::class)->lines($sheet->fresh())->firstWhere('employee.id', $e->id);
        $this->assertSame(1250 * 80, $line['extra']);   // 12.5 hours × ₹80
        // a post without overtime (not guard / sweeper / labour) gets no boxes
        $this->assertFalse((new Post(['designation' => 'Data Entry Operator']))->allowsOvertime());
        $this->assertTrue((new Post(['designation' => 'Labourer']))->allowsOvertime());
    }

    public function test_service_charge_switches(): void
    {
        $this->assertSame('wages', WageRule::scBaseFromSwitches(false, false, false));
        $this->assertSame('statutory', WageRule::scBaseFromSwitches(true, true, false));
        $this->assertSame('subtotal', WageRule::scBaseFromSwitches(true, true, true));
        $this->assertSame('custom', WageRule::scBaseFromSwitches(true, false, false));
        $rule = new WageRule(['bill_sc_base' => 'custom', 'bill_sc_on_epf' => true, 'bill_sc_on_esi' => false, 'bill_sc_on_bonus' => true]);
        $this->assertSame([true, false, true], $rule->scSwitches());
        $this->assertSame([true, true, false], (new WageRule(['bill_sc_base' => 'statutory']))->scSwitches());
    }

    public function test_delete_options_on_by_default_with_fix_links(): void
    {
        $this->actingAs($this->admin);
        $this->assertTrue(Gate::allows('show-delete'));
        $this->post(route('delete-mode'))->assertRedirect();
        $this->assertFalse(Gate::allows('show-delete'));       // can still be switched off

        $e = $this->staff('Used Guard (sample)');
        $this->sheet();
        $this->actingAs($this->admin)->delete(route('employees.destroy', $e))->assertSessionHasErrors('delete')->assertSessionHas('delete_fix');
        $this->assertArrayHasKey('Set Inactive instead', session('delete_fix'));
    }

    /** BJB College style (owner, 21 Dec 2026): overtime on a sub-bill work order - ₹ an hour on the work order or post, paid and billed with wages. */
    public function test_overtime_on_a_sub_bill_work_order_is_paid_and_billed_with_the_wages(): void
    {
        $contract = AgencyContext::unscoped(fn () => \App\Models\GemContract::query()->where('contract_no', 'GEMC-511687731718030')->firstOrFail());
        $mph = $contract->projects()->where('code', 'MPH')->first();
        $guardPost = $mph->posts()->create(['designation' => 'Security Guard and Sweeper', 'sanctioned_qty' => 1, 'rate' => '15000']);
        $g = Employee::query()->create(['name' => 'BJB Guard (sample)', 'emp_code' => Employee::nextCode(), 'agency_id' => $contract->agency_id, 'client_id' => $contract->client_id,
            'post_id' => $guardPost->id, 'joining_date' => '2026-10-01', 'status' => 'active', 'pf_applicable' => true, 'esic_applicable' => true]);
        $this->actingAs($this->admin)->put(route('contracts.update', $contract), array_merge($contract->only(['agency_id', 'client_id', 'contract_type', 'bid_no', 'contract_no', 'billing_type',
            'service_charge_percent', 'gst_percent', 'epf_percent', 'esic_percent', 'status']), ['contract_date' => '2026-10-01', 'ot_rate' => '60', 'service_charge_includes_gst' => '1']))->assertSessionHasNoErrors();
        $this->assertSame('60.00', (string) $contract->fresh()->ot_rate);

        $service = app(AttendanceService::class);
        $sheet = $service->open($mph, CarbonImmutable::parse('2026-10-01'));
        $entry = $sheet->entries->firstWhere('employee_id', $g->id);
        $this->actingAs($this->admin)->get(route('attendance.show', $sheet))->assertOk()->assertSee('₹60/h');
        $codes = $sheet->entries->mapWithKeys(fn ($en) => [$en->id => array_fill(1, 31, 'P')])->all();
        $this->actingAs($this->admin)->put(route('attendance.update', $sheet), ['codes' => $codes, 'oth' => [$entry->id => [2 => '4', 9 => '6']]])->assertSessionHasNoErrors();
        $service->lock($sheet->fresh(), $this->admin, null);
        $bill = app(InvoiceGenerator::class)->generate($sheet->fresh(), $this->admin);

        $line = $bill->lines()->where('employee_id', $g->id)->first();
        $this->assertSame(['15600.00', '10.00', '60.00'], [(string) $line->amount, (string) $line->ot_hours, (string) $line->ot_rate]);   // 15,000 + 10 h × ₹60
        $this->assertSame('2028.00', (string) $line->epf);   // 13% EPF on 15,600 (under the ceiling)
        $this->actingAs($this->admin)->get(route('invoices.show', $bill))->assertSee('incl. OT 10 h × ₹60');

        // the tax invoice rebuilds the same total, overtime as its own row
        $t = \App\Services\Billing\TaxInvoiceBuilder::totals(new \Illuminate\Database\Eloquent\Collection([$bill->fresh()]), $contract->fresh());
        $this->assertSame((string) $bill->fresh()->wages, $t->wages);
        $rows = \App\Services\Billing\TaxInvoiceBuilder::particulars($t, '13')['rows'];
        $ot = collect($rows)->firstWhere('ot', true);
        $this->assertSame(['10 hours', '60.00', '600.00'], [$ot['days'], $ot['perDay'], $ot['amount']]);

        // and the salary sheet pays it
        $pay = app(SalaryPayoutSheet::class)->lines($sheet->fresh())->firstWhere('employee.id', $g->id);
        $this->assertSame(15600 * 100, $pay['earned']);
        $this->assertSame(600 * 100, $pay['ot_amount']);

        // a post's own rate wins over the work order's
        $guardPost->update(['ot_rate' => '75']);
        $this->assertSame('75.00', $guardPost->fresh()->otRate());
    }

    /** Owner, 21 Dec 2026: admin charges deducted from the net salary; paid by bank (SBI / NEFT) or by hand shown and switched. */
    public function test_admin_charges_and_paid_by_bank_or_hand(): void
    {
        $e = $this->staff('Guard Admin (sample)', ['admin_charges' => '500']);
        $cash = $this->staff('Guard Cash2 (sample)');
        $sheet = $this->sheet();
        app(AttendanceService::class)->lock($sheet, $this->admin, null);
        $lines = app(SalaryPayoutSheet::class)->lines($sheet->fresh())->keyBy('employee.id');
        $this->assertSame(50000, $lines[$e->id]['admin']);
        $this->assertSame($lines[$cash->id]['net'] - 50000, $lines[$e->id]['net']);   // same pay, ₹500 less net
        $this->assertSame(0, $lines[$cash->id]['admin']);
        // a month already marked paid keeps what was paid: no admin charges added afterwards
        \App\Models\SalaryPaymentProject::query()->create(['agency_id' => $sheet->project->contract->agency_id, 'salary_payment_id' => \App\Models\SalaryPayment::query()->create([
            'agency_id' => $sheet->project->contract->agency_id, 'month' => '2026-10-01', 'paid_on' => '2026-11-05', 'mode' => 'neft'])->id,
            'project_id' => $sheet->project_id, 'month' => '2026-10-01']);
        $this->assertSame(0, app(SalaryPayoutSheet::class)->lines($sheet->fresh())->firstWhere('employee.id', $e->id)['admin']);

        // form: empty = 0
        $this->actingAs($this->admin)->get(route('employees.edit', $e))->assertSee('name="admin_charges"', false);

        // shown as Bank · SBI, switched to By hand from the Bank Letter row
        $this->actingAs($this->admin)->get(route('employees.index'))->assertSee('Bank · SBI')
            ->assertSee('action="'.route('employees.admin-charges', $e).'"', false)->assertSee('name="admin_charges" value="500"', false);   // edited from the list too
        $this->actingAs($this->admin)->get(route('staff.index', ['month' => '2026-10']))->assertOk()
            ->assertSee('action="'.route('employees.admin-charges', $e).'"', false)->assertSee('Admin charges taken from the net this month');   // Employee Management: box + month column
        $this->actingAs($this->admin)->patch(route('employees.pay-by-hand', $cash), ['pay_by_hand' => '1'])->assertSessionHas('status');
        $this->assertTrue($cash->fresh()->pay_by_hand);
        $this->assertSame('By hand', $cash->fresh()->payChannelLabel());
        $this->actingAs($this->admin)->get(route('employees.show', $cash))->assertSee('By hand');
        $this->actingAs($this->admin)->patch(route('employees.pay-by-hand', $cash), ['pay_by_hand' => '0']);
        $this->assertSame('sbi', $cash->fresh()->payChannel());

        // admin charges seen and changed straight from the Bank Letter row
        $page = $this->actingAs($this->admin)->get('/bank-letters?agency='.$cash->agency_id.'&month=2026-10')->assertOk();
        $page->assertSee('Admin charges')->assertSee('form="adm-'.$cash->id.'"', false);
        $this->actingAs($this->admin)->patch(route('employees.admin-charges', $cash), ['admin_charges' => '250'])->assertSessionHas('status');
        $this->assertSame('250.00', (string) $cash->fresh()->admin_charges);
        $this->assertSame(0, app(SalaryPayoutSheet::class)->lines($sheet->fresh())->firstWhere('employee.id', $cash->id)['admin']);   // October is already marked paid
    }

    /** Owner, 21 Dec 2026: "Same bank account" filter and badge; the same check on Fill vacancy (and Replace / Data Upload). */
    public function test_same_bank_account_filter_badge_and_fill_vacancy_check(): void
    {
        $a = $this->staff('Ravi First ID (sample)', ['account_number' => '998877665544']);
        $other = $this->staff('Someone Else (sample)', ['account_number' => '111122223333']);
        $this->post->update(['sanctioned_qty' => 5]);

        // Fill vacancy with the same account: warning first, then saved after "Yes, same person"
        $form = ['name' => 'Ravi Second ID (sample)', 'account_number' => '998877665544', 'joining_date' => '2026-12-01'];
        $this->actingAs($this->admin)->post(route('posts.fill', $this->post), $form)->assertSessionHasErrors('same_account', null, 'fill');
        $this->assertNull(Employee::query()->where('name', 'Ravi Second ID (sample)')->first());
        $this->actingAs($this->admin)->post(route('posts.fill', $this->post), $form + ['confirm_same_account' => '1'])->assertSessionHasNoErrors();
        $b = Employee::query()->where('name', 'Ravi Second ID (sample)')->firstOrFail();

        // on a post that is not guard / sweeper: refused
        $office = AgencyContext::unscoped(fn () => Post::query()->where('designation', 'Academic Programme Assistant')->first());
        $office->update(['sanctioned_qty' => 5]);
        $this->actingAs($this->admin)->post(route('posts.fill', $office), ['name' => 'Third (sample)', 'account_number' => '998877665544', 'confirm_same_account' => '1'])
            ->assertSessionHasErrors('account_number', null, 'fill');

        // filter + badge
        $map = \App\Services\Masters\SameAccount::sharedMap();
        $this->assertArrayHasKey($a->id, $map);
        $this->assertArrayHasKey($b->id, $map);
        $this->assertArrayNotHasKey($other->id, $map);
        $this->actingAs($this->admin)->get(route('employees.index', ['use' => 'same_account']))->assertOk()
            ->assertSee('Ravi First ID (sample)')->assertSee('Ravi Second ID (sample)')->assertDontSee('Someone Else (sample)')->assertSee('Same bank as '.$b->emp_code);
        $this->actingAs($this->admin)->get(route('staff.index', ['use' => 'same_account']))->assertOk()->assertSee('Same bank as')->assertDontSee('Someone Else (sample)');
    }

    /** Owner, 21 Dec 2026: On leave / Rejoined tabs and badges on the lists; Leave button on each attendance row. */
    public function test_on_leave_and_rejoined_tabs_and_attendance_leave_button(): void
    {
        $away = $this->staff('Away Guard (sample)');
        $back = $this->staff('Back Guard (sample)');
        $here = $this->staff('Here Guard (sample)');
        $away->leaves()->create(['agency_id' => $away->agency_id, 'from_date' => now()->subDays(3)->toDateString(), 'to_date' => now()->addDays(5)->toDateString()]);
        $back->leaves()->create(['agency_id' => $back->agency_id, 'from_date' => now()->subDays(20)->toDateString(), 'rejoin_date' => now()->subDays(2)->toDateString()]);

        $this->actingAs($this->admin)->get(route('employees.index'))->assertOk()->assertSee('On leave (1)')->assertSee('Rejoined (1)')
            ->assertSee('On leave till')->assertSee('Rejoined '.now()->subDays(2)->format('d.m.Y'));
        $this->actingAs($this->admin)->get(route('employees.index', ['leave' => 'on_leave']))->assertOk()
            ->assertSee('Away Guard (sample)')->assertDontSee('Back Guard (sample)')->assertDontSee('Here Guard (sample)');
        $this->actingAs($this->admin)->get(route('employees.index', ['leave' => 'rejoined']))->assertOk()
            ->assertSee('Back Guard (sample)')->assertDontSee('Away Guard (sample)');
        $this->actingAs($this->admin)->get(route('staff.index', ['leave' => 'on_leave']))->assertOk()
            ->assertSee('On leave (1)')->assertSee('Away Guard (sample)')->assertDontSee('Here Guard (sample)');

        // Leave from the attendance row: back to the attendance page
        $sheet = $this->sheet();
        $this->actingAs($this->admin)->get(route('attendance.show', $sheet))->assertOk()->assertSee('attLeaveModal')->assertSee(route('employees.leaves.store', $here), false);
        $this->actingAs($this->admin)->from(route('attendance.show', $sheet))->post(route('employees.leaves.store', $here), ['from_date' => '2026-10-05', 'to_date' => '2026-10-06', 'from_attendance' => '1'])
            ->assertRedirect(route('attendance.show', $sheet));
        $this->assertSame('LV', $sheet->entries()->where('employee_id', $here->id)->first()->codes[5]);
    }

    /** Owner, 21 Dec 2026: Sundays in red; overtime only on a day worked (P, 1, 2, 3, HD) - refused on SUN, leave, absent … */
    public function test_sundays_red_and_overtime_only_on_days_worked(): void
    {
        $e = $this->staff('OT Rules Guard (sample)');
        AgencyContext::unscoped(fn () => WageRule::query()->where('gem_contract_id', $this->project->gem_contract_id)->update(['extra_hour_mode' => 'fixed', 'extra_hour_rate' => '80']));
        $sheet = $this->sheet();
        $entry = $sheet->entries->firstWhere('employee_id', $e->id);
        $page = $this->actingAs($this->admin)->get(route('attendance.show', $sheet))->assertOk();
        $page->assertSee('class="att-sun"', false);   // 4 Oct 2026 is a Sunday
        $this->assertMatchesRegularExpression('/name="oth\['.$entry->id.'\]\[4\]"[^>]*disabled/', $page->getContent());   // OT box locked on SUN

        $codes = array_fill(1, 31, 'P');
        $codes[4] = 'SUN';
        $codes[9] = 'A';
        $this->actingAs($this->admin)->put(route('attendance.update', $sheet), ['codes' => [$entry->id => $codes], 'oth' => [$entry->id => [4 => '3']]])
            ->assertSessionHasErrors('attendance');
        $this->assertNull($entry->fresh()->ot_hours);
        $this->actingAs($this->admin)->put(route('attendance.update', $sheet), ['codes' => [$entry->id => $codes], 'oth' => [$entry->id => [9 => '2']]])
            ->assertSessionHasErrors('attendance');
        $codes[4] = 'P';   // worked on the Sunday: overtime allowed
        $this->actingAs($this->admin)->put(route('attendance.update', $sheet), ['codes' => [$entry->id => $codes], 'oth' => [$entry->id => [4 => '3']]])
            ->assertSessionHasNoErrors();
        $this->assertEquals([4 => 3], $entry->fresh()->ot_hours);
    }
}
