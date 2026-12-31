<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Found on 31 Dec 2026: reading "2026-11" with today's day (31) rolled into December, so choosing November on the
 * Attendance and Make tax invoice pages showed December. A month is always read as its 1st day.
 */
class MonthOn31stTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_chosen_month_stays_that_month_on_the_31st(): void
    {
        $this->seed(DemoSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        foreach (['2026-12-31', '2027-03-30', '2027-03-31'] as $today) {
            $this->travelTo(CarbonImmutable::parse($today.' 10:00'));
            $this->actingAs($admin)->get('/attendance?month=2026-11')->assertOk()->assertSee('Attendance – November 2026')->assertDontSee('Attendance – December 2026');
            $this->get('/attendance?month=2027-02')->assertOk()->assertSee('Attendance – February 2027')->assertDontSee('Attendance – March 2027');
            $this->get('/tax-invoices/create?month=2026-11')->assertOk()->assertSee('2026-11', false);
        }
        $this->travelBack();
    }
}
