<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Owner, 30 Dec 2026: the dashboard figure boxes and payment figures open their records. */
class DashboardLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_figures_open_their_records(): void
    {
        $this->seed(DemoSeeder::class);
        $admin = User::factory()->create(['role' => 'admin']);
        $html = $this->actingAs($admin)->get(route('dashboard'))->assertOk()->getContent();
        preg_match_all('/class="kpi-go" href="([^"]+)"/', $html, $m);
        $paths = array_map(fn ($u) => parse_url(html_entity_decode($u), PHP_URL_PATH).'?'.parse_url(html_entity_decode($u), PHP_URL_QUERY), $m[1]);
        $this->assertCount(6, $paths);
        foreach (['/clients', '/contracts?tab=active', '/employees', '/posts?tab=vacant', '/invoices?month=', '/invoices?month=&status=unpaid'] as $i => $want) {
            $this->assertStringStartsWith(explode('?', $want)[0], (string) $paths[$i]);
            foreach (array_filter(explode('&', (string) parse_url($want, PHP_URL_QUERY))) as $part) {
                $this->assertStringContainsString($part, (string) $paths[$i]);
            }
        }
        foreach ($m[1] as $u) {
            $this->get(html_entity_decode($u))->assertOk();
        }
        $this->assertStringContainsString(e(route('payments.index', ['tab' => 'outstanding'])), $html);
        $this->get(route('payments.index', ['tab' => 'outstanding']))->assertOk();
    }
}
