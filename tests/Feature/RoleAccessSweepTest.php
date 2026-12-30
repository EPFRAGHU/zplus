<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Tests\TestCase;

/**
 * Role-based access, every page at once (owner, 30 Dec 2026: "one user can't see other user's data"). Every GET page
 * of the app is opened as each outside login: a PI and a client viewer never get an agency staff page, staff and PIs
 * never get the client view, and nobody but a PI gets the PI portal. New pages are covered automatically.
 */
class RoleAccessSweepTest extends TestCase
{
    use RefreshDatabase;

    /** GET routes behind the given role list, with every {parameter} filled with an id. */
    private function pages(string $roleMiddleware): array
    {
        return collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn (Route $r) => in_array('GET', $r->methods(), true) && in_array($roleMiddleware, $r->gatherMiddleware(), true))
            ->map(fn (Route $r) => '/'.ltrim(preg_replace('/\{[^}]+\}/', '1', $r->uri()), '/'))
            ->unique()->values()->all();
    }

    public function test_every_page_refuses_the_wrong_kind_of_login(): void
    {
        $agency = Agency::query()->create(['code' => 'SWH', 'name' => 'SWACHHA']);
        $client = Client::query()->create(['agency_id' => $agency->id, 'name' => 'ICMR via SWH', 'short_code' => 'ICMR']);
        $pi = User::factory()->create(['role' => 'pi', 'agency_id' => $agency->id]);
        $viewer = User::factory()->create(['role' => 'client', 'agency_id' => $agency->id, 'client_id' => $client->id]);
        $viewer->clients()->attach($client->id);
        $operator = User::factory()->create(['role' => 'supervisor', 'agency_id' => $agency->id]);

        $staffPages = $this->pages('role:admin,accounts,supervisor');
        $clientPages = $this->pages('role:client');
        $piPages = $this->pages('role:pi');
        $this->assertGreaterThan(100, count($staffPages), 'the sweep must find the staff pages');
        $this->assertGreaterThan(5, count($clientPages));

        $leaks = [];
        foreach (['PI' => [$pi, array_merge($staffPages, $clientPages)], 'client viewer' => [$viewer, array_merge($staffPages, $piPages)],
            'staff (operator)' => [$operator, array_merge($clientPages, $piPages)]] as $who => [$user, $pages]) {
            $this->flushSession();
            $this->actingAs($user);
            foreach ($pages as $url) {
                $status = $this->get($url)->getStatusCode();
                if ($status === 200) {
                    $leaks[] = "{$who} opened {$url}";
                }
            }
        }
        $this->assertSame([], $leaks, "Pages opened by the wrong kind of login:\n".implode("\n", $leaks));
    }

    public function test_signed_out_visitors_get_no_page(): void
    {
        $leaks = [];
        foreach (array_merge($this->pages('role:admin,accounts,supervisor'), $this->pages('role:client'), $this->pages('role:pi')) as $url) {
            if ($this->get($url)->getStatusCode() === 200) {
                $leaks[] = $url;
            }
        }
        $this->assertSame([], $leaks, "Pages open without signing in:\n".implode("\n", $leaks));
    }
}
