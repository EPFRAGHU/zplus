<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Project;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Support\Agency\AgencyContext;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Owner, 21 Dec 2026: the Employees page filters on Employee Management, Statutory deductions, Register of wages and Clients. */
class EmployeeFiltersTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_employee_filters_on_the_other_pages(): void
    {
        Storage::fake('local');
        $this->withoutOwnerApproval();
        $this->seed(DemoSeeder::class);
        $admin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $mph = AgencyContext::unscoped(fn () => Project::query()->where('code', 'MPH')->firstOrFail());
        Employee::query()->where('name', 'Amit Kumar (sample)')->update(['pf_applicable' => true, 'esic_applicable' => true, 'tds_applicable' => true]);
        Employee::query()->where('name', 'Ritu Panda (sample)')->update(['pf_applicable' => true, 'esic_applicable' => true, 'tds_applicable' => true]);
        $service = app(AttendanceService::class);
        $sheet = $service->open($mph, CarbonImmutable::parse('2026-10-01'));
        $service->lock($sheet, $admin, null);
        $this->actingAs($admin);

        // Employee Management: status tabs, search
        $this->get(route('staff.index', ['month' => '2026-10']))->assertOk()->assertSee('<span>Used in bills</span>', false)->assertSee('Amit Kumar (sample)')->assertSee('Ritu Panda (sample)');
        $this->get(route('staff.index', ['month' => '2026-10', 'q' => 'Ritu']))->assertOk()->assertSee('Ritu Panda (sample)')->assertDontSee('Amit Kumar (sample)');
        $this->get(route('staff.index', ['status' => 'inactive']))->assertOk()->assertDontSee('Amit Kumar (sample)');

        // Statutory deductions and Register of wages: rows (and files) follow the search
        $this->get(route('statutory.show', ['month' => '2026-10', 'tab' => 'epf']))->assertOk()->assertSee('<span>Bank details</span>', false)->assertSee('Amit Kumar (sample)');
        $this->get(route('statutory.show', ['month' => '2026-10', 'tab' => 'epf', 'q' => 'Ritu']))->assertOk()->assertSee('Ritu Panda (sample)')->assertDontSee('Amit Kumar (sample)');
        $this->get(route('wage-register.show', ['month' => '2026-10']))->assertOk()->assertSee('Amit Kumar (sample)');
        $this->get(route('wage-register.show', ['month' => '2026-10', 'q' => 'Ritu']))->assertOk()->assertSee('Ritu Panda (sample)')->assertDontSee('Amit Kumar (sample)');

        // Clients: client / work order / project
        $this->get(route('clients.index'))->assertOk()->assertSee('<span>Work order</span>', false);
        $this->get(route('clients.index', ['project' => $mph->id]))->assertOk()->assertSee($mph->contract->contract_no);
    }
}
