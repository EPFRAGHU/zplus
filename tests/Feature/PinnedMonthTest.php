<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\TaxInvoice;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pin-month bar (owner, 7 Dec 2026): per user, kept across sign-in/sign-out, every month page opens on it. */
class PinnedMonthTest extends TestCase
{
    use RefreshDatabase;

    public function test_pin_is_per_user_and_month_pages_open_on_it(): void
    {
        $this->seed(DemoSeeder::class);
        $me = User::factory()->create(['role' => 'admin']);
        $other = User::factory()->create(['role' => 'admin']);

        $this->actingAs($me)->get(route('dashboard'))->assertOk()->assertSee('id="monthBar"', false)->assertSee('No month pinned');
        $this->post(route('pinned-month'), ['month' => '2026-09'])->assertRedirect()->assertSessionHas('status');
        $this->assertSame('2026-09-01', $me->fresh()->pinned_month->toDateString());
        $this->assertDatabaseHas('activity_logs', ['section' => 'Pin month', 'note' => 'Pinned month September 2026']);

        // Pages without ?month open on the pinned month; a month in the address still wins.
        $this->assertSame('2026-09', $this->get(route('attendance.index'))->assertOk()->viewData('month')->format('Y-m'));
        $this->assertSame('2026-08', $this->get(route('attendance.index', ['month' => '2026-08']))->viewData('month')->format('Y-m'));
        $this->get(route('invoices.index'))->assertOk()->assertSee('value="2026-09"', false);
        $this->get(route('tax-invoices.index'))->assertOk()->assertSee('value="2026-09"', false);
        $this->get(route('dashboard'))->assertSee('Sep 2026');

        // Kept after signing out and in again; the other user still opens on last month.
        auth()->logout();
        $this->actingAs($me->fresh())->get(route('attendance.index'))->assertOk();
        $this->assertSame('2026-09', $this->get(route('attendance.index'))->viewData('month')->format('Y-m'));
        $last = now('Asia/Kolkata')->subMonthNoOverflow()->format('Y-m');
        $this->actingAs($other)->assertSame($last, $this->get(route('attendance.index'))->viewData('month')->format('Y-m'));

        // A new pin replaces the old one; unpin goes back to last month.
        $this->actingAs($me)->post(route('pinned-month'), ['month' => '2026-10']);
        $this->assertSame('2026-10-01', $me->fresh()->pinned_month->toDateString());
        $this->post(route('pinned-month'), ['month' => '']);
        $this->assertNull($me->fresh()->pinned_month);
        $this->assertSame($last, $this->actingAs($me->fresh())->get(route('attendance.index'))->viewData('month')->format('Y-m'));

        $this->post(route('pinned-month'), ['month' => '13/2026'])->assertSessionHasErrors('month');
    }

    public function test_statuses_and_panel_follow_real_data_of_my_agency_only(): void
    {
        $this->seed(DemoSeeder::class);
        $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
        $tax = TaxInvoice::query()->withoutGlobalScopes()->orderBy('id')->firstOrFail();
        $mine = User::factory()->create(['role' => 'accounts', 'agency_id' => $tax->agency_id]);

        $json = $this->actingAs($mine)->getJson(route('month-bar.statuses', ['fy' => 2026]))->assertOk()->json();
        $this->assertSame('FY 2026-27', $json['label']);
        $this->assertCount(12, $json['months']);
        $this->assertSame(['2026-04', '2027-03'], [$json['months'][0]['key'], $json['months'][11]['key']]);
        $oct = collect($json['months'])->firstWhere('key', '2026-10');
        $this->assertContains($oct['status'], ['draft', 'pending', 'done']);
        $this->assertSame('none', collect($json['months'])->firstWhere('key', '2027-03')['status']);

        $this->get(route('month-bar.panel', ['month' => '2026-10']))->assertOk()
            ->assertSee('October 2026')->assertSee($tax->number)->assertSee('Prepare · Attendance')->assertSee('📌 Pin month');
        $this->get(route('month-bar.panel', ['month' => 'x']))->assertSessionHasErrors('month');

        // Owner, 10 Dec 2026: the panel names what is still in draft; a finished month says Submitted, then Paid.
        $draft = \App\Models\Invoice::query()->where('month', '2026-10-01')->firstOrFail();
        $draft->forceFill(['status' => 'draft'])->save();
        $oct = fn () => collect($this->getJson(route('month-bar.statuses', ['fy' => 2026]))->json('months'))->firstWhere('key', '2026-10');
        $this->assertSame('draft', $oct()['status']);
        $this->assertStringContainsString('in draft', $oct()['text']);
        $this->get(route('month-bar.panel', ['month' => '2026-10']))->assertSee('Still in draft')->assertSee('Sub-bill '.$draft->invoice_no);
        \App\Models\AttendanceSheet::query()->where('month', '2026-10-01')->update(['status' => 'locked']);
        \App\Models\Invoice::query()->where('month', '2026-10-01')->update(['status' => 'submitted']);
        \App\Models\TaxInvoice::query()->where('month', '2026-10-01')->update(['status' => 'submitted']);
        if ($oct()['status'] === 'done') {
            $this->assertSame('Submitted', $oct()['short']);
            $this->get(route('month-bar.panel', ['month' => '2026-10']))->assertDontSee('Still in draft')->assertSee('Submitted');
            \App\Models\Invoice::query()->where('month', '2026-10-01')->update(['status' => 'paid']);
            $this->assertSame('Paid', $oct()['short']);
        }

        // The other agency's login sees nothing of these bills.
        $otherAgency = Agency::query()->withoutGlobalScopes()->where('id', '!=', $tax->agency_id)->firstOrFail();
        $theirs = User::factory()->create(['role' => 'accounts', 'agency_id' => $otherAgency->id]);
        $this->actingAs($theirs)->get(route('month-bar.panel', ['month' => '2026-10']))->assertOk()->assertDontSee($tax->number);
        $hasOwn = TaxInvoice::query()->withoutGlobalScopes()->where('agency_id', $otherAgency->id)->where('month', '2026-10-01')->exists();
        if (! $hasOwn) {
            $this->assertNotSame('done', collect($this->getJson(route('month-bar.statuses', ['fy' => 2026]))->json('months'))->firstWhere('key', '2026-10')['status']);
        }
    }

    public function test_pi_login_has_no_bar(): void
    {
        $this->seed(DemoSeeder::class);
        $pi = User::factory()->create(['role' => 'pi']);
        $this->actingAs($pi)->getJson(route('month-bar.statuses'))->assertForbidden();
        $this->post(route('pinned-month'), ['month' => '2026-10'])->assertForbidden();
    }
}
