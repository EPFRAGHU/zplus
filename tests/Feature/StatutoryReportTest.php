<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\Employee;
use App\Models\Project;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Owner, 3 Dec 2026: EPF / ESIC / TDS deduction reports, each its own PDF / Word / Excel, per work order or project. */
class StatutoryReportTest extends TestCase
{
    use RefreshDatabase;

    private function locked(): \App\Models\AttendanceSheet
    {
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $service = app(AttendanceService::class);
        $sheet = $service->open(Project::query()->where('code', 'MPH')->firstOrFail(), CarbonImmutable::parse('2026-10-01'));
        $service->lock($sheet, User::factory()->create(['role' => 'admin']), null);

        return $sheet->fresh('project.contract');
    }

    public function test_epf_esic_and_tds_reports(): void
    {
        $sheet = $this->locked();
        $agency = $sheet->project->contract->agency_id;
        $apm = Employee::query()->whereHas('post', fn ($q) => $q->where('designation', 'Academic Programme Manager'))->firstOrFail();
        Employee::query()->update(['pf_applicable' => false, 'esic_applicable' => false, 'tds_applicable' => false]);
        $apm->update(['pf_applicable' => true, 'tds_applicable' => true, 'uan' => '100200300400', 'pan' => null]);
        $q = ['agency' => $agency, 'month' => '2026-10'];

        $admin = User::factory()->create(['role' => 'admin']);
        // EPF: 55,000 earned, ceiling 25,000 → employee 3,000 (as on the payout sheet), employer 13% = 3,250
        $this->actingAs($admin)->get(route('statutory.show', $q))->assertOk()
            ->assertSee('Statutory deductions – October 2026')->assertSee('EPF (1)')->assertSee('ESIC (0)')->assertSee('TDS (1)')
            ->assertSee('100200300400')->assertSee('3,000.00')->assertSee('3,250.00')->assertSee('6,250.00')->assertSee($sheet->project->contract->contract_no);
        // TDS: 2% of 55,000 = 1,100; PAN missing is marked
        $this->get(route('statutory.show', $q + ['tab' => 'tds']))->assertSee('1,100.00')->assertSee('missing');

        $this->get(route('statutory.pdf', ['kind' => 'epf'] + $q))->assertOk()->assertHeader('content-type', 'application/pdf');
        $word = $this->get(route('statutory.pdf', ['kind' => 'tds', 'format' => 'word'] + $q))->assertOk()->assertHeader('content-type', 'application/msword');
        preg_match('/Content-Location: file:\/\/\/C:\/document\.htm\r\n\r\n(.+?)\r\n--/s', $word->getContent(), $m);
        $html = base64_decode(preg_replace('/\s+/', '', $m[1]));
        $this->assertStringContainsString('TDS DEDUCTION REPORT – OCTOBER 2026', $html);
        $this->assertStringContainsString('Total TDS deducted: ₹1,100.00', $html);
        $this->get(route('statutory.excel', ['kind' => 'epf', 'contract' => $sheet->project->contract->id, 'project' => $sheet->project_id] + $q))->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        // Nobody with ESIC on: no empty file
        $this->get(route('statutory.pdf', ['kind' => 'esic'] + $q))->assertNotFound();
        $this->get('/statutory/pf/pdf')->assertNotFound();
        // An earlier, not locked month has nothing
        $this->get(route('statutory.show', ['agency' => $agency, 'month' => '2026-09']))->assertOk()->assertSee('No approved (locked) attendance month yet');
    }

    public function test_other_agency_and_non_billing_logins_are_kept_out(): void
    {
        $sheet = $this->locked();
        $other = Agency::query()->whereKeyNot($sheet->project->contract->agency_id)->firstOrFail();
        $outsider = User::factory()->create(['role' => 'accounts', 'agency_id' => $other->id]);
        $this->actingAs($outsider)->get(route('statutory.show', ['month' => '2026-10', 'contract' => $sheet->project->contract->id]))->assertNotFound();
        $this->get(route('statutory.show', ['month' => '2026-10', 'agency' => $sheet->project->contract->agency_id]))->assertOk()
            ->assertDontSee($sheet->project->contract->contract_no);

        $this->actingAs(User::factory()->create(['role' => 'supervisor']))->get(route('statutory.show'))->assertForbidden();
    }
}
