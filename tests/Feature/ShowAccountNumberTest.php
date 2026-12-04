<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Agency;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "Show" button for the full bank account number (owner, 4 Dec 2026). Made-up numbers only. */
class ShowAccountNumberTest extends TestCase
{
    use RefreshDatabase;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->employee = Employee::query()->firstOrFail();
        $this->employee->forceFill(['account_number' => '012300004567186', 'ifsc' => 'SBIN0RRVCGB'])->save();
    }

    public function test_full_number_is_not_in_the_page_and_is_shown_on_click_and_logged(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        foreach (['/employees/'.$this->employee->id.'/edit', '/employees/'.$this->employee->id] as $page) {
            $this->actingAs($admin)->get($page)->assertOk()->assertSee('••••7186')->assertSee('acct-reveal', false)
                ->assertDontSee('012300004567186');
        }

        $this->postJson(route('employees.account-number', $this->employee))->assertOk()
            ->assertExactJson(['account_number' => '012300004567186']);
        $this->assertStringContainsString('no-store', $this->postJson(route('employees.account-number', $this->employee))->headers->get('Cache-Control'));
        $log = ActivityLog::query()->where('action', 'viewed')->where('section', 'Employee')->latest('id')->firstOrFail();
        $this->assertSame('Full bank account number shown', $log->note);
        $this->assertStringNotContainsString('4567186', json_encode($log->toArray()));
    }

    public function test_others_cannot_see_it(): void
    {
        $sup = User::factory()->create(['role' => 'supervisor']);
        $this->actingAs($sup)->postJson(route('employees.account-number', $this->employee))->assertForbidden();

        // A login of the other agency gets 404 (agency scope).
        $other = Agency::query()->where('id', '!=', $this->employee->agency_id)->firstOrFail();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'agency_id' => $other->id]))
            ->postJson(route('employees.account-number', $this->employee))->assertNotFound();

        $this->post('/logout');
        $this->postJson(route('employees.account-number', $this->employee))->assertUnauthorized();
    }
}
