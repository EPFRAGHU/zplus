<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\AttendanceSheet;
use App\Models\User;
use App\Services\Payroll\SalaryPayoutSheet;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Month-wise payments for all employees (owner, 7 Dec 2026): Employee Management list + the Month-wise payments page. */
class MonthPaymentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_month_pay_on_employee_management_and_month_wise_page(): void
    {
        $this->seed(DemoSeeder::class);
        $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
        $sheet = AttendanceSheet::query()->withoutGlobalScopes()->where('status', 'locked')->firstOrFail();
        $line = app(SalaryPayoutSheet::class)->lines($sheet)->first();
        $emp = $line['employee'];
        $me = User::factory()->create(['role' => 'accounts', 'agency_id' => $sheet->project->contract->agency_id]);

        // Employee Management: the month's pay beside every employee, mobile under the name.
        $res = $this->actingAs($me)->get(route('staff.index', ['month' => '2026-10']))->assertOk()
            ->assertSee('October 2026 · attendance and pay')->assertSee('Month-wise payments')->assertSee(inr($line['net'] / 100, true));
        file_put_contents('/tmp/claude-0/-home-user/11a2c33d-7b38-5c9c-b3ca-1b8a154923ae/scratchpad/em.html', $res->getContent());
        $this->get(route('staff.index', ['month' => '2026-08']))->assertOk()->assertSee('No attendance in Aug 2026');

        // Month-wise payments page: same net, totals, filters.
        $res = $this->get(route('staff.payments', ['from' => '2026-09', 'to' => '2026-10']))->assertOk()
            ->assertSee('Month-wise payments – Sep 2026 to Oct 2026')->assertSee($emp->emp_code)->assertSee(inr($line['net'] / 100, true));
        $total = app(SalaryPayoutSheet::class)->lines($sheet)->sum('net');
        $this->assertSame($total, $res->viewData('totals')['net']);
        file_put_contents('/tmp/claude-0/-home-user/11a2c33d-7b38-5c9c-b3ca-1b8a154923ae/scratchpad/mwp.html', $res->getContent());
        $this->get(route('staff.payments', ['from' => '2026-10', 'to' => '2026-10', 'q' => 'nobody-xyz']))->assertSee('No attendance for these months');
        $this->get(route('staff.payments', ['from' => '2026-10', 'to' => '2026-10', 'state' => 'open']))->assertSee('No attendance for these months');

        // The other agency sees none of it.
        $other = Agency::query()->withoutGlobalScopes()->where('id', '!=', $me->agency_id)->firstOrFail();
        $this->actingAs(User::factory()->create(['role' => 'accounts', 'agency_id' => $other->id]))
            ->get(route('staff.payments', ['from' => '2026-10', 'to' => '2026-10']))->assertOk()->assertDontSee($emp->emp_code);
    }
}
