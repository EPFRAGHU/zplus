<?php

namespace Tests\Feature;

use App\Models\GemContract;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Ready-made logbook and service feedback forms for the GeM bill pack (owner, 2 Dec 2026). */
class MonthlyFormsTest extends TestCase
{
    use RefreshDatabase;

    public function test_logbook_and_feedback_form_list_the_staff_and_days_of_the_month(): void
    {
        $this->seed(DemoSeeder::class);
        $dev = $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
        $wo = GemContract::query()->firstOrFail();
        $q = ['contract' => $wo, 'month' => '2026-10'];

        $this->actingAs($dev)->get(route('contracts.show', ['contract' => $wo, 'month' => '2026-10']))->assertOk()
            ->assertSee('Make logbook')->assertSee('Make feedback form')->assertSee(route('contracts.logbook', $q), false);

        // The Word copy is the same page as the PDF: read its HTML to check the content.
        $html = function (string $route, string $month) use ($wo) {
            $body = $this->get(route($route, ['contract' => $wo, 'month' => $month]).'&format=word')->assertOk()->getContent();
            preg_match('/document\.htm\r\n\r\n(.+?)\r\n--/s', $body, $m);

            return preg_replace('/\s+/', ' ', strip_tags(base64_decode(preg_replace('/\s+/', '', $m[1]))));
        };
        $log = $html('contracts.logbook', '2026-10');
        foreach (['LOGBOOK OF MANPOWER DEPLOYED – OCTOBER 2026', $wo->contract_no, 'Amit Kumar (sample)', 'Academic Programme Manager', 'Academic Programme Manager 31', 'Signature of the Project In-charge'] as $t) {
            $this->assertStringContainsString($t, $log, $t);
        }
        $fb = $html('contracts.feedback-form', '2026-10');
        foreach (['Feedback on manpower services for the month of October 2026', 'Excellent', 'Poor', 'Office seal', 'MPH'] as $t) {
            $this->assertStringContainsString($t, $fb, $t);
        }
        // November not entered yet: the staff now on the project, days left blank to fill in.
        $this->assertStringContainsString('attendance of the month not entered yet', $html('contracts.logbook', '2026-11'));

        foreach (['contracts.logbook', 'contracts.feedback-form'] as $route) {
            $this->get(route($route, $q))->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->get(route($route, $q).'&format=word')->assertOk()->assertHeader('content-type', 'application/msword');
        }
        $this->get(route('contracts.logbook', ['contract' => $wo]))->assertSessionHasErrors('month');

    }

    public function test_only_billing_staff_of_the_same_agency(): void
    {
        $this->seed(DemoSeeder::class);
        $wo = GemContract::query()->firstOrFail();
        $swh = \App\Models\Agency::query()->where('code', 'SWH')->firstOrFail();
        $q = ['contract' => $wo, 'month' => '2026-10'];
        $this->actingAs(User::factory()->create(['role' => 'supervisor', 'agency_id' => $wo->agency_id]))->get(route('contracts.logbook', $q))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'accounts', 'agency_id' => $swh->id]))->get(route('contracts.feedback-form', $q))->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'accounts', 'agency_id' => $wo->agency_id]))->get(route('contracts.feedback-form', $q))->assertOk();
    }
}
