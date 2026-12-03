<?php

namespace Tests\Feature;

use App\Models\Approval;
use App\Models\Employee;
use App\Models\Post;
use App\Models\TaxInvoice;
use App\Models\User;
use App\Services\Approvals\Approvals;
use App\Services\Billing\TaxInvoiceBuilder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * A replacement on a single post within a month (owner, 3 Dec 2026): A's last working day 10.11.2026, B joins on
 * 11.11.2026. B can be added straight away, A stays Active for November and turns Inactive by itself when November is
 * locked, the tax invoice shows "1 (2 persons, replacement)" and the post's history lists A with November.
 */
class PostReplacementTest extends TestCase
{
    use RefreshDatabase;

    private Post $post;

    private Employee $a;

    private User $maker;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-03 10:00:00');
        $this->seed(DemoSeeder::class);   // MPH: each post 1 sanctioned, 1 filled
        $this->post = Post::query()->where('designation', 'Academic Programme Manager')->firstOrFail();
        $this->a = Employee::query()->where('post_id', $this->post->id)->firstOrFail();
        $this->a->update(['joining_date' => '2026-10-01']);
        $this->maker = User::factory()->create(['role' => 'accounts', 'agency_id' => $this->post->project->contract->agency_id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function staff(string $code, string $joining): array
    {
        return ['emp_code' => $code, 'name' => 'Person '.$code, 'status' => 'active', 'joining_date' => $joining,
            'agency_id' => $this->post->project->contract->agency_id, 'post_id' => $this->post->id];
    }

    public function test_the_place_frees_after_the_last_working_day_only(): void
    {
        $this->actingAs($this->maker)->post('/employees', $this->staff('ZP-6001', '2026-11-11'))->assertSessionHasErrors('post_id');   // A has no exit date yet

        $this->a->update(['exit_date' => '2026-11-10']);
        $this->post('/employees', $this->staff('ZP-6002', '2026-11-10'))->assertSessionHasErrors('post_id');   // same day as A's last day: still A's
        $this->post('/employees', $this->staff('ZP-6003', '2026-11-11'))->assertSessionHasNoErrors();
        $this->assertSame('active', $this->a->fresh()->status, 'A stays Active: nobody has to set A Inactive');

        // The owner approves B: the place is still free for a joining date after A's last day.
        $approval = Approval::query()->where('type', 'new_employee')->where('status', 'pending')->firstOrFail();
        app(Approvals::class)->approve($approval, $this->makeDeveloper(User::factory()->create(['role' => 'admin'])));
        $this->assertSame('active', Employee::query()->where('emp_code', 'ZP-6003')->value('status'));

        // A third person is refused: B holds the place now.
        $this->post('/employees', $this->staff('ZP-6004', '2026-12-01'))->assertSessionHasErrors('post_id');

        // The Posts page counts B only (A's last day has passed), so the post is not shown over-filled.
        $this->assertSame(1, $this->post->fresh()->activeEmployees()->count());
    }

    public function test_november_bills_a_and_b_as_one_place_and_a_turns_inactive(): void
    {
        $owner = $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->a->update(['exit_date' => '2026-11-10']);
        $b = Employee::query()->create($this->staff('ZP-6005', '2026-11-11') + ['client_id' => $this->post->project->contract->client_id]);
        $this->artisan('demo:full-month', ['month' => '2026-11', '--force' => true])->assertSuccessful();

        $this->assertSame('inactive', $this->a->fresh()->status, 'Inactive once November is locked');
        $this->assertSame('active', $b->fresh()->status);

        $tax = TaxInvoice::query()->withoutGlobalScopes()->firstOrFail();
        $p = TaxInvoiceBuilder::particulars(TaxInvoiceBuilder::totals($tax->subBills()->get(), $tax->contract), '13');
        $row = collect($p['rows'])->firstWhere('designation', 'Academic Programme Manager');
        $this->assertSame(1, $row['manpower']);
        $this->assertSame(2, $row['persons']);
        $others = collect($p['rows'])->reject(fn ($r) => $r['designation'] === 'Academic Programme Manager');
        $this->assertTrue($others->every(fn ($r) => $r['manpower'] === $r['persons']), 'other posts unchanged');

        $html = view('pdf.tax-invoice', \App\Http\Controllers\TaxInvoiceController::pdfData($tax))->render();
        $this->assertStringContainsString('(2 persons, replacement)', $html);
        $pdf = $this->actingAs($owner)->get(route('tax-invoices.pdf', $tax))->assertOk()->getContent();
        $this->assertSame(1, preg_match_all('#/Type\s*/Page[^s]#', $pdf), 'still one page');

        // History of the post: A with November, last working day and Inactive from 01.12.2026; B on the post now.
        $this->get(route('posts.history', $this->post))->assertOk()
            ->assertSee($this->a->name)->assertSee('10.11.2026')->assertSee('01.12.2026')->assertSee('November 2026')
            ->assertSee('Inactive')->assertSee($b->name)->assertSee('On the post now');
    }

    public function test_another_agency_cannot_open_the_history(): void
    {
        $other = \App\Models\Agency::query()->where('id', '!=', $this->post->project->contract->agency_id)->firstOrFail();
        $this->actingAs(User::factory()->create(['role' => 'accounts', 'agency_id' => $other->id]))
            ->get(route('posts.history', $this->post))->assertNotFound();
    }
}
