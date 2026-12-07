<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\Employee;
use App\Models\User;
use App\Support\SafeDelete;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Owner, 8 Dec 2026: see which Employee IDs are used in attendance / sub-bills, to delete migration duplicates. */
class EmployeeUsageTest extends TestCase
{
    use RefreshDatabase;

    public function test_used_and_unused_records_and_duplicate_names_are_shown(): void
    {
        $this->seed(DemoSeeder::class);
        $owner = $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
        $real = Employee::query()->whereNotNull('post_id')->orderBy('emp_code')->firstOrFail();
        $dupe = Employee::query()->create(['emp_code' => 'ZP-9009', 'name' => '  '.strtoupper($real->name).' ', 'agency_id' => $real->agency_id,
            'client_id' => $real->client_id, 'post_id' => $real->post_id, 'status' => 'active']);

        $this->actingAs($owner);
        $this->get(route('employees.index', ['use' => 'unused']))->assertOk()->assertSee('ZP-9009')->assertDontSee($real->emp_code)->assertSee('Not used');
        $this->get(route('employees.index', ['use' => 'used']))->assertOk()->assertSee($real->emp_code)->assertDontSee('ZP-9009')->assertSee('1 mo attendance');
        $this->get(route('employees.index', ['use' => 'duplicate']))->assertOk()->assertSee($real->emp_code)->assertSee('ZP-9009');

        // Same rule as the Delete button.
        $this->assertNull(SafeDelete::employee($dupe));
        $this->assertNotNull(SafeDelete::employee($real));

        $this->get(route('employees.show', $real))->assertOk()->assertSee('Where this employee is used')->assertSee('Oct 2026')
            ->assertSee('ZP/001/26-27')->assertSee('Same name:')->assertSee('ZP-9009');
        $this->get(route('employees.show', $dupe))->assertOk()->assertSee('this record can be deleted');

        // The other agency sees neither.
        $other = Agency::query()->where('id', '!=', $real->agency_id)->firstOrFail();
        $this->actingAs(User::factory()->create(['role' => 'accounts', 'agency_id' => $other->id]))
            ->get(route('employees.index', ['use' => 'duplicate']))->assertOk()->assertDontSee('ZP-9009')->assertDontSee($real->emp_code);
    }
}
