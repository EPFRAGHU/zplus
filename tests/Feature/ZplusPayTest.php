<?php

namespace Tests\Feature;

use App\Models\AttendanceSheet;
use App\Models\Agency;
use App\Models\Employee;
use App\Models\Project;
use App\Models\User;
use App\Models\WageExtra;
use App\Models\WageRule;
use App\Models\WageRulePost;
use App\Services\Attendance\AttendanceService;
use App\Services\Payroll\SalaryPayoutSheet;
use App\Support\Agency\AgencyContext;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Owner, 9 Dec 2026: Z Plus pay rules per work order, checked against the owner's own October 2026 wage sheets:
 * CRPF (EPF on days × ₹500, bonus ₹57.72 a day), CPWD BBSR (extra hours ₹114.75, at most 50), OCC (double duty, monthly
 * bonus + allowance pro rata), the 26 / 27 day cap, and the owner's recovery from salary.
 */
class ZplusPayTest extends TestCase
{
    use RefreshDatabase;

    /** ASI US-I work order with 2 staff at $rate a day, October 2026 locked, then the days set per person. */
    private function month(string $rate, array $days, array $staff = []): AttendanceSheet
    {
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $this->artisan('zplus:setup-asi', ['--apply' => true])->assertSuccessful();
        $project = AgencyContext::unscoped(fn () => Project::query()->with('posts', 'contract')->where('code', 'ASI-US-I')->firstOrFail());
        $project->posts->first()->update(['rate' => $rate, 'sanctioned_qty' => count($days)]);
        foreach (array_keys($days) as $i) {
            Employee::query()->create($staff + ['name' => 'Worker '.($i + 1).' (sample)', 'emp_code' => Employee::nextCode(), 'agency_id' => $project->contract->agency_id,
                'client_id' => $project->contract->client_id, 'post_id' => $project->posts->first()->id, 'joining_date' => '2026-10-01', 'status' => 'active',
                'pf_applicable' => true, 'esic_applicable' => true, 'tds_applicable' => false, 'bank_name' => 'SBI', 'account_number' => '3000000000'.$i]);
        }
        $service = app(AttendanceService::class);
        $sheet = $service->open($project, CarbonImmutable::parse('2026-10-01'));
        $service->lock($sheet, User::factory()->create(['role' => 'admin']), null);
        $sheet = $sheet->fresh('entries.employee');
        foreach ($sheet->entries->sortBy('employee.name')->values() as $i => $entry) {
            $entry->update(['paid_days' => $days[$i]]);
        }

        return $sheet->fresh();
    }

    private function rule(AttendanceSheet $sheet): WageRule
    {
        return AgencyContext::unscoped(fn () => WageRule::query()->where('gem_contract_id', $sheet->project->gem_contract_id)->firstOrFail());
    }

    private function lines(AttendanceSheet $sheet): array
    {
        return app(SalaryPayoutSheet::class)->lines($sheet->fresh())->map(fn ($l) => array_map(fn ($v) => is_int($v) ? $v / 100 : $v,
            array_intersect_key($l, array_flip(['paid_days', 'basic', 'extra', 'bonus', 'allowance', 'epf', 'esic', 'tds', 'recovery', 'net']))))->all();
    }

    public function test_crpf_epf_on_days_times_500_and_bonus_a_day(): void
    {
        $sheet = $this->month('693', ['26.0', '10.0']);
        $this->rule($sheet)->update(['epf_base' => 'per_day', 'epf_per_day' => '500', 'bonus_per_day' => '57.72']);
        [$a, $b] = $this->lines($sheet);
        // To the paisa, as in the owner's sheet: 26 days: basic 18,018; bonus 26 × 57.72 = 1,500.72; EPF 12% of 13,000 = 1,560; ESIC 0.75% of 18,018 = 135.14
        $this->assertSame(['paid_days' => '26.0', 'basic' => 18018, 'extra' => 0, 'bonus' => 1500.72, 'allowance' => 0, 'epf' => 1560, 'esic' => 135.14, 'tds' => 0, 'recovery' => 0, 'net' => 17823.58], $a);
        // 10 days, no work no pay: EPF on 10 × 500 = 5,000 → 600 (pro rata, not 1,560)
        $this->assertSame([6930, 577.2, 600, 51.98, 6855.22], [$b['basic'], $b['bonus'], $b['epf'], $b['esic'], $b['net']]);

        // Whole rupees when the rule says so (as before), and TDS 2% only when the rule has it on
        $this->rule($sheet)->update(['pay_paise' => false]);
        $this->assertSame([1501, 136, 17823], [$this->lines($sheet)[0]['bonus'], $this->lines($sheet)[0]['esic'], $this->lines($sheet)[0]['net']]);
        $sheet->entries->each(fn ($e) => $e->employee->update(['tds_applicable' => true]));
        $this->assertSame(0, $this->lines($sheet)[0]['tds']);   // rule: TDS off (owner)
        $this->rule($sheet)->update(['tds' => true]);
        $this->assertSame(360, $this->lines($sheet)[0]['tds']);   // 2% of 18,018 = 360.36 → 360
    }

    public function test_cpwd_bbsr_extra_hours_at_most_50(): void
    {
        $sheet = $this->month('918', ['26.0'], ['esic_applicable' => false]);
        $this->rule($sheet)->update(['extra_hour_mode' => 'fixed', 'extra_hour_rate' => '114.75', 'extra_hours_max' => 50, 'epf_base' => 'fixed', 'epf_fixed' => '15000']);
        WageExtra::query()->create(['agency_id' => $sheet->project->contract->agency_id, 'attendance_sheet_id' => $sheet->id,
            'employee_id' => $sheet->entries->first()->employee_id, 'extra_hours' => '60']);
        [$a] = $this->lines($sheet);
        // 60 hours entered, 50 paid: 50 × 114.75 = 5,737.50; EPF 12% of the fixed 15,000 = 1,800; ESIC off
        $this->assertSame([23868, 5737.5, 1800, 0, 27805.5], [$a['basic'], $a['extra'], $a['epf'], $a['esic'], $a['net']]);
    }

    public function test_asi_extra_hours_at_double_rate(): void
    {
        $sheet = $this->month('483', ['27.0']);   // the ASI set-up gives double-rate extra hours
        WageExtra::query()->create(['agency_id' => $sheet->project->contract->agency_id, 'attendance_sheet_id' => $sheet->id,
            'employee_id' => $sheet->entries->first()->employee_id, 'extra_hours' => '4']);
        [$a] = $this->lines($sheet);
        // ASI wage sheet: rate ÷ 4 an hour = 120.75; 4 hours = 483
        $this->assertSame([13041, 483], [$a['basic'], $a['extra']]);
    }

    public function test_occ_double_duty_bonus_and_allowance_paid_on_top(): void
    {
        $sheet = $this->month('522', ['34.0', '25.0']);
        $this->rule($sheet)->update(['day_cap' => false]);
        WageRulePost::query()->create(['agency_id' => $sheet->project->contract->agency_id, 'post_id' => $sheet->entries->first()->employee->post_id,
            'bonus_monthly' => '1131', 'allowance_monthly' => '1000']);
        [$a, $b] = $this->lines($sheet);
        // 34 days (double duty, no cap): 17,748; bonus / allowance capped at 26 days: 1,131 + 1,000; EPF 2,129.76; ESIC 133.11
        $this->assertSame(['34.0', 17748, 1131, 1000, 2129.76, 133.11, 17616.13], [$a['paid_days'], $a['basic'], $a['bonus'], $a['allowance'], $a['epf'], $a['esic'], $a['net']]);
        // 25 days: bonus 1,131 × 25 / 26 = 1,087.50; allowance 961.54
        $this->assertSame([13050, 1087.5, 961.54], [$b['basic'], $b['bonus'], $b['allowance']]);
    }

    public function test_day_cap_26_or_27_days_and_rules_off_means_as_before(): void
    {
        $sheet = $this->month('556', ['31.0', '20.0']);
        [$a, $b] = $this->lines($sheet);
        $this->assertSame(['27.0', 15012], [$a['paid_days'], $a['basic']]);   // 31-day month: at most 27 days
        $this->assertSame(['20.0', 11120], [$b['paid_days'], $b['basic']]);
        $this->assertSame(26, WageRule::maxDays(CarbonImmutable::parse('2026-11-01')));
        $this->assertSame(24, WageRule::maxDays(CarbonImmutable::parse('2027-02-01')));

        $this->rule($sheet)->delete();   // no rule: paid as before, all 31 days
        $this->assertSame('31.0', app(SalaryPayoutSheet::class)->lines($sheet->fresh())->first()['paid_days']);
    }

    public function test_recovery_by_the_owner_only_comes_off_the_salary(): void
    {
        $sheet = $this->month('556', ['26.0']);
        $employee = $sheet->entries->first()->employee_id;
        $before = $this->lines($sheet)[0]['net'];
        $accounts = User::factory()->create(['role' => 'accounts']);
        $owner = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);

        // Accounts can open the page but a recovery typed by them is ignored
        $this->actingAs($accounts)->get(route('attendance.extras', $sheet))->assertOk()->assertSee('Only the owner (Super Admin) can enter a recovery');
        $this->put(route('attendance.extras.update', $sheet), ['rows' => [$employee => ['recovery' => '500', 'recovery_reason' => 'x']]])->assertRedirect();
        $this->assertSame(0, (int) WageExtra::query()->where('employee_id', $employee)->value('recovery'));

        // The owner must give a reason
        $this->actingAs($owner)->put(route('attendance.extras.update', $sheet), ['rows' => [$employee => ['recovery' => '500']]])->assertSessionHasErrors();
        $this->put(route('attendance.extras.update', $sheet), ['rows' => [$employee => ['recovery' => '500', 'recovery_reason' => 'Uniform']]])->assertRedirect(route('attendance.extras', $sheet));
        $this->assertSame($before - 500, $this->lines($sheet)[0]['net']);
        $this->assertSame(500, $this->lines($sheet)[0]['recovery']);

        $word = $this->get(route('wage-register.pdf', ['contract' => $sheet->project->gem_contract_id, 'month' => '2026-10', 'format' => 'word']))->assertOk();
        preg_match('/Content-Location: file:\/\/\/C:\/document\.htm\r\n\r\n(.+?)\r\n--/s', $word->getContent(), $m);
        $html = base64_decode(preg_replace('/\s+/', '', $m[1]));
        $this->assertStringContainsString('Recovery: Uniform', $html);
        $this->assertStringContainsString('at most 27 days this month', $html);
    }

    public function test_pay_rules_page_owner_only_and_other_agency_kept_out(): void
    {
        $sheet = $this->month('556', ['26.0']);
        $contract = $sheet->project->contract;
        $post = $sheet->entries->first()->employee->post_id;
        $accounts = User::factory()->create(['role' => 'accounts']);
        $owner = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $form = ['day_cap' => '1', 'epf_base' => 'per_day', 'epf_per_day' => '500', 'bonus_per_day' => '57.72', 'extra_hour_mode' => 'fixed', 'pay_paise' => '1',
            'bill_sc_percent' => '3.85', 'bill_sc_base' => 'subtotal', 'bill_sc_incl_gst' => '1', 'bill_epf' => 'split', 'bill_esi' => 'percent', 'bill_period_start' => '28', 'bill_ref' => 'ZP/{n}/CRPF',
            'posts' => [$post => ['bonus_monthly' => '1131', 'allowance_monthly' => '']]];

        // Accounts may change them, held for a Super Admin's approval (owner, 21 Dec 2026)
        $before = $this->rule($sheet)->only(['epf_base', 'bill_ref']);
        $this->actingAs($accounts)->get(route('contracts.pay-rule', $contract))->assertOk()->assertSee('Your changes go to a Super Admin for approval')->assertSee('Send for approval');
        $this->put(route('contracts.pay-rule.update', $contract), array_merge($form, ['epf_per_day' => '']))->assertSessionHasErrors('epf_per_day');   // checked before sending
        $this->put(route('contracts.pay-rule.update', $contract), $form)->assertRedirect(route('contracts.pay-rule', $contract))->assertSessionHas('status');
        $this->assertSame($before, $this->rule($sheet)->fresh()->only(['epf_base', 'bill_ref']));   // nothing changed yet
        $waiting = \App\Models\Approval::query()->where('type', 'pay_rule')->where('status', 'pending')->firstOrFail();
        $this->assertSame(['wages', 'per_day'], $waiting->changes['EPF worked out on']);
        $this->assertSame([null, '1131.00'], $waiting->changes['Bonus a month – '.\App\Models\Post::query()->find($post)->designation]);
        $this->actingAs($accounts)->get(route('contracts.pay-rule', $contract))->assertSee('Waiting for Super Admin approval');
        $this->actingAs($owner)->get(route('approvals.index'))->assertOk()->assertSee('Pay rules change')->assertSee('EPF worked out on');
        $this->post(route('approvals.approve', $waiting))->assertRedirect();
        $this->assertSame('approved', $waiting->fresh()->status);
        $this->assertSame(['per_day', 'ZP/{n}/CRPF'], [$this->rule($sheet)->fresh()->epf_base, $this->rule($sheet)->fresh()->bill_ref]);
        $this->assertSame('1131.00', WageRulePost::query()->where('post_id', $post)->value('bonus_monthly'));
        $this->rule($sheet)->update(['epf_base' => 'wages', 'epf_per_day' => null, 'bill_ref' => null]);   // back, for the owner's own save below

        $this->actingAs($owner)->get(route('contracts.pay-rule', $contract))->assertOk()->assertSee('CPWD Berhampur')->assertSee('The bill (tax invoice)');
        $this->put(route('contracts.pay-rule.update', $contract), array_merge($form, ['epf_per_day' => '']))->assertSessionHasErrors('epf_per_day');
        $this->put(route('contracts.pay-rule.update', $contract), $form)->assertRedirect(route('contracts.pay-rule', $contract));
        $rule = $this->rule($sheet);
        $this->assertSame(['per_day', '500.00', '57.72', 28, 'ZP/{n}/CRPF', false], [$rule->epf_base, $rule->epf_per_day, $rule->bonus_per_day, $rule->bill_period_start, $rule->bill_ref, $rule->tds]);
        $this->put(route('contracts.pay-rule.update', $contract), array_merge($form, ['bill_esi' => 'fixed']))->assertSessionHasErrors('bill_esi_fixed');
        $this->assertSame('1131.00', WageRulePost::query()->where('post_id', $post)->value('bonus_monthly'));
        // a post of another work order is refused
        $foreign = AgencyContext::unscoped(fn () => \App\Models\Post::query()->whereHas('project', fn ($q) => $q->where('gem_contract_id', '<>', $contract->id))->value('id'));
        $this->put(route('contracts.pay-rule.update', $contract), ['posts' => [$foreign => ['bonus_monthly' => '1']]] + $form)->assertNotFound();
        $this->delete(route('contracts.pay-rule.destroy', $contract))->assertRedirect();
        $this->assertNull($contract->fresh()->wageRule);

        $other = Agency::query()->withoutGlobalScopes()->whereKeyNot($contract->agency_id)->firstOrFail();
        $outsider = User::factory()->create(['role' => 'admin', 'is_super_admin' => true, 'agency_id' => $other->id]);
        $this->actingAs($outsider)->get(route('contracts.pay-rule', $contract))->assertNotFound();
        $this->put(route('contracts.pay-rule.update', $contract), $form)->assertNotFound();
        $this->get(route('attendance.extras', $sheet))->assertNotFound();
    }
}
