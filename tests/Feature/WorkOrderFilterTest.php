<?php

namespace Tests\Feature;

use App\Models\GemContract;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Work Orders list: Work order and Project filters like Attendance / Sub-bills (owner, 7 Dec 2026). */
class WorkOrderFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_work_order_and_project_filters_narrow_the_cards(): void
    {
        $this->seed(DemoSeeder::class);
        $owner = $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $first = GemContract::query()->withoutGlobalScopes()->firstOrFail();
        $other = GemContract::query()->withoutGlobalScopes()->create(['agency_id' => $first->agency_id, 'client_id' => $first->client_id, 'bid_no' => 'GEM/FILTER', 'contract_no' => 'GEMC-FILTER-0001']);
        $a = $other->projects()->create(['name' => 'Filter Alpha', 'code' => 'FALPHA']);
        $b = $other->projects()->create(['name' => 'Filter Beta', 'code' => 'FBETA']);

        $page = $this->actingAs($owner)->get(route('contracts.index'))->assertOk()
            ->assertSee('<span>Work order:</span>', false)->assertSee('<span>Project:</span>', false);
        $this->assertGreaterThanOrEqual(2, $page->viewData('contracts')->total());

        // Work order filter: only that card; the project list offers only its projects.
        $page = $this->get(route('contracts.index', ['contract' => $other->id]))->assertOk();
        $this->assertSame([$other->id], collect($page->viewData('contracts')->items())->map(fn ($r) => $r['contract']->id)->all());
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $page->viewData('projectOptions')->pluck('id')->all());

        // Project filter: the card shows only that project.
        $page = $this->get(route('contracts.index', ['project' => $b->id]))->assertOk();
        $rows = collect($page->viewData('contracts')->items());
        $this->assertCount(1, $rows);
        $this->assertSame([$b->id], $rows->first()['contract']->projects->pluck('id')->all());
        $page->assertSee('FBETA')->assertDontSee('FALPHA');
    }
}
