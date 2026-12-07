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

    private function replaceForm(array $over = []): array
    {
        return $over + ['old_employee_id' => $this->a->id, 'last_working_day' => '2026-11-10', 'reason' => 'resigned', 'note' => 'Letter dated 01.11.2026',
            'name' => 'Bina Replacement', 'mobile' => '9876543210', 'joining_date' => '2026-11-11', 'bank_name' => 'State Bank of India',
            'account_number' => '12345678901', 'tds_applicable' => '1'];
    }

    public function test_the_replace_pop_up_saves_both_in_one_step(): void
    {
        $owner = $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->actingAs($this->maker)->get(route('posts.index'))->assertOk()->assertSee('data-replace', false)->assertSee('Save replacement');

        // Refused: joining on the last working day, or someone not on this post.
        $this->post(route('posts.replace', $this->post), $this->replaceForm(['joining_date' => '2026-11-10']))->assertSessionHasErrors('joining_date', null, 'replace');
        $other = Employee::query()->where('post_id', '!=', $this->post->id)->firstOrFail();
        $this->post(route('posts.replace', $this->post), $this->replaceForm(['old_employee_id' => $other->id]))->assertSessionHasErrors('old_employee_id', null, 'replace');
        $this->assertNull($this->a->fresh()->exit_date);

        $this->post(route('posts.replace', $this->post), $this->replaceForm())->assertSessionHasNoErrors()->assertRedirect(route('posts.history', $this->post));
        $a = $this->a->fresh();
        $b = Employee::query()->where('name', 'Bina Replacement')->firstOrFail();
        $this->assertSame('2026-11-10', $a->exit_date->toDateString());
        $this->assertSame('active', $a->status, 'A stays Active until November is locked');
        $this->assertSame('inactive', $b->status, 'B waits for the owner');
        $this->assertSame($this->post->id, $b->post_id);
        $this->assertSame('2026-11-11', $b->joining_date->toDateString());
        $this->assertTrue((bool) $b->tds_applicable);
        $this->assertSame($b->id, $a->replacedBy->new_employee_id);
        $approval = Approval::query()->where('type', 'new_employee')->where('employee_id', $b->id)->where('status', 'pending')->firstOrFail();
        $this->assertStringContainsString("replacement for {$a->emp_code}", $approval->label);
        $this->assertTrue(\App\Models\ActivityLog::query()->where('note', 'like', '%replaced by%Bina Replacement%')->exists());

        // Only once per person leaving.
        $this->post(route('posts.replace', $this->post), $this->replaceForm(['name' => 'Third Person']))->assertSessionHasErrors('old_employee_id', null, 'replace');

        // The owner approves B; November is worked out; the PDFs say who replaced whom.
        app(Approvals::class)->approve($approval, $owner);
        $this->artisan('demo:full-month', ['month' => '2026-11', '--force' => true])->assertSuccessful();
        $bill = \App\Models\Invoice::query()->withoutGlobalScopes()->where('project_id', $this->post->project_id)->where('month', '2026-11-01')->firstOrFail();
        $sub = view('pdf.invoice', \App\Http\Controllers\InvoiceController::pdfData($bill))->render();
        $this->assertStringContainsString('replaced by Bina Replacement from 11.11.2026', $sub);
        $this->assertStringContainsString('in place of '.$a->name, $sub);
        $tax = TaxInvoice::query()->withoutGlobalScopes()->firstOrFail();
        $this->assertStringContainsString('replaced by Bina Replacement from 11.11.2026', view('pdf.tax-invoice', \App\Http\Controllers\TaxInvoiceController::pdfData($tax))->render());
        $this->actingAs($owner)->get(route('invoices.pdf', $bill))->assertOk();
        $this->get(route('posts.history', $this->post))->assertOk()->assertSee('Replacements on this post')->assertSee('Letter dated 01.11.2026');
        $this->get(route('employees.show', $a))->assertOk()->assertSee('Replaced by');
        $this->get(route('employees.show', $b))->assertOk()->assertSee('Replacement for');
        $this->get(route('replacements.index', ['month' => '2026-11']))->assertOk()->assertSee('Bina Replacement')->assertSee('10.11.2026');
        $this->get(route('replacements.index', ['month' => '2026-11', 'format' => 'excel']))->assertOk();
        $swh = \App\Models\Agency::query()->where('id', '!=', $this->post->project->contract->agency_id)->firstOrFail();
        $this->actingAs(User::factory()->create(['role' => 'accounts', 'agency_id' => $swh->id]))->get(route('replacements.index'))->assertOk()->assertDontSee('Bina Replacement');
    }

    public function test_a_locked_month_is_refused(): void
    {
        $owner = $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->artisan('demo:full-month', ['month' => '2026-11', '--force' => true])->assertSuccessful();   // November locked, A present all month
        // Last day 10 Nov, but the locked attendance pays A after it: refused, nothing saved.
        $this->actingAs($this->maker)->post(route('posts.replace', $this->post), $this->replaceForm(['joining_date' => '2026-12-01']))
            ->assertSessionHasErrors('last_working_day', null, 'replace');
        $this->assertStringContainsString('Unlock to correct', session('errors')->getBag('replace')->first('last_working_day'));
        // B joining inside locked November could not be paid: refused.
        $this->post(route('posts.replace', $this->post), $this->replaceForm(['last_working_day' => '2026-11-30', 'joining_date' => '2026-11-30']))
            ->assertSessionHasErrors('joining_date', null, 'replace');
        $this->assertNull($this->a->fresh()->exit_date);
        $this->assertFalse(Employee::query()->where('name', 'Bina Replacement')->exists());
    }

    /** Owner, 7 Dec 2026: replacement allowed after the attendance is locked, for last month only. */
    public function test_last_month_locked_replacement_is_allowed_when_attendance_agrees(): void
    {
        $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->artisan('demo:full-month', ['month' => '2026-11', '--force' => true])->assertSuccessful();   // November locked
        $bill = \App\Models\Invoice::query()->withoutGlobalScopes()->where('project_id', $this->post->project_id)->where('month', '2026-11-01')->firstOrFail();
        $before = [$bill->grand_total, $bill->lines()->count(), $bill->status];

        $this->actingAs($this->maker)->post(route('posts.replace', $this->post), $this->replaceForm(['last_working_day' => '2026-11-30', 'joining_date' => '2026-12-01']))
            ->assertSessionHasNoErrors();
        $a = $this->a->fresh();
        $this->assertSame('2026-11-30', $a->exit_date->toDateString());
        $this->assertSame('inactive', $a->status, 'November already locked: Inactive at once');
        $b = Employee::query()->where('name', 'Bina Replacement')->firstOrFail();
        $this->assertSame('2026-12-01', $b->joining_date->toDateString());
        $this->assertSame($b->id, $a->replacedBy->new_employee_id);
        $fresh = $bill->fresh();
        $this->assertSame($before, [$fresh->grand_total, $fresh->lines()->count(), $fresh->status], 'Locked bill unchanged');
        $this->assertTrue(\App\Models\ActivityLog::query()->where('note', 'like', '%after November 2026 attendance was locked%')->exists());
    }

    public function test_an_older_locked_month_is_still_refused(): void
    {
        $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();   // October locked = two months back
        $this->actingAs($this->maker)->post(route('posts.replace', $this->post), $this->replaceForm(['last_working_day' => '2026-10-31', 'joining_date' => '2026-12-01']))
            ->assertSessionHasErrors('last_working_day', null, 'replace');
        $this->assertStringContainsString('allowed for November 2026 only', session('errors')->getBag('replace')->first('last_working_day'));
        $this->assertNull($this->a->fresh()->exit_date);
    }

    /** Owner, 8 Dec 2026: "last month" also means the month before the pinned month. */
    public function test_the_month_before_the_pinned_month_is_allowed_after_locking(): void
    {
        $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();   // October locked, full month paid
        $form = $this->replaceForm(['last_working_day' => '2026-10-31', 'joining_date' => '2026-12-01']);

        $this->maker->forceFill(['pinned_month' => '2026-12-01'])->save();   // pinned December: the month before is November, October still refused
        $this->actingAs($this->maker->fresh())->post(route('posts.replace', $this->post), $form)->assertSessionHasErrors('last_working_day', null, 'replace');
        $this->assertStringContainsString('October 2026 attendance of this project is already locked', session('errors')->getBag('replace')->first('last_working_day'));

        $this->maker->forceFill(['pinned_month' => '2026-11-01'])->save();   // pinned November: October allowed
        $this->actingAs($this->maker->fresh())->post(route('posts.replace', $this->post), $form)->assertSessionHasNoErrors();
        $this->assertSame('2026-10-31', $this->a->fresh()->exit_date->toDateString());
        $this->assertSame('inactive', $this->a->fresh()->status);
    }

    /** Owner, 3 Dec 2026: "Fill vacancy" pop-up on the work order page and the Posts page. */
    public function test_fill_vacancy_adds_people_until_the_post_is_full(): void
    {
        $this->post->update(['sanctioned_qty' => 3]);   // 1 on it, 2 vacant
        $contract = $this->post->project->contract;
        $this->actingAs($this->maker)->get(route('contracts.show', $contract))->assertOk()->assertSee('Fill vacancy')->assertSee('2 due')->assertDontSee('@else', false);
        $this->get(route('posts.index'))->assertOk()->assertSee('data-fill', false);

        $this->post(route('posts.fill', $this->post), ['name' => 'Chitra Fill', 'mobile' => '9876543210', 'joining_date' => '2026-12-01', 'tds_applicable' => '1'])
            ->assertSessionHasNoErrors()->assertSessionHas('fill_again', $this->post->id);
        $c = Employee::query()->where('name', 'Chitra Fill')->firstOrFail();
        $this->assertSame($this->post->id, $c->post_id);
        $this->assertSame($contract->client_id, $c->client_id);
        $this->assertSame('inactive', $c->status, 'waits for the owner');
        $this->assertMatchesRegularExpression('/^[A-Z]+-\d+$/', $c->emp_code);
        $this->assertTrue(Approval::query()->where('type', 'new_employee')->where('employee_id', $c->id)->where('status', 'pending')->exists());
        $this->get(route('contracts.show', $contract))->assertSee('waiting for approval');
        $this->get(route('posts.index'))->assertSee('1 waiting');

        $this->post(route('posts.fill', $this->post), ['name' => 'chitra fill'])->assertSessionHasErrors('name', null, 'fill');   // same name on the post
        $this->post(route('posts.fill', $this->post), ['name' => 'Dipti Fill'])->assertSessionHasNoErrors()->assertSessionMissing('fill_again');
        $this->post(route('posts.fill', $this->post), ['name' => 'Extra Person'])->assertSessionHasErrors('name', null, 'fill');   // full, counting the waiting ones
        $this->assertFalse(Employee::query()->where('name', 'Extra Person')->exists());

        // Only Accounts / Super Admins; a Supervisor cannot.
        $this->actingAs(User::factory()->create(['role' => 'supervisor', 'agency_id' => $contract->agency_id]))
            ->post(route('posts.fill', $this->post), ['name' => 'Not Allowed'])->assertForbidden();
    }

    /** Owner, 3 Dec 2026: once a project has its designations, Add post is greyed out on the Posts page, full or with vacancies. */
    public function test_add_post_is_greyed_out_once_the_project_has_its_posts(): void
    {
        $this->actingAs($this->maker)->get(route('posts.index'))->assertOk()->assertSee('sanctioned places are filled as per the work order')->assertSee('disabled', false);
        $this->post->update(['sanctioned_qty' => 2]);
        $this->get(route('posts.index'))->assertSee('1 vacant: use Fill on the post row')->assertSee('already entered as per the work order')
            ->assertDontSee('data-bs-target="#addPostModal" data-agency=', false);
    }

    /** Owner, 3 Dec 2026: on the Work Orders page Add Project is greyed out once the work order has its projects; a new work order keeps it. */
    public function test_add_project_is_greyed_out_once_the_work_order_has_its_projects(): void
    {
        $this->actingAs($this->maker)->get(route('contracts.index'))->assertOk()
            ->assertSee('The projects of this work order are already entered')->assertSee('sanctioned places are filled.')
            ->assertDontSee('#add-project"><i class="bi bi-plus-lg me-1"></i>Add Project</a>', false);
        $this->post->update(['sanctioned_qty' => 3]);
        $this->get(route('contracts.index'))->assertSee('vacant: open the work order and use Fill vacancy');
        $k = $this->post->project->contract->replicate(['contract_no']);
        $k->contract_no = 'GEMC-NEW-EMPTY';
        $k->save();
        $this->get(route('contracts.index'))->assertSee('href="'.route('contracts.show', $k).'#add-project"', false);
    }

    /** Owner, 3 Dec 2026: Project In-charge cards show project chips, the filled bar, the month's sub-bills and attendance, with a month picker. */
    public function test_project_incharge_cards_show_month_figures(): void
    {
        $project = $this->post->project;
        $pi = \App\Models\ProjectIncharge::query()->create(['agency_id' => $project->contract->agency_id, 'name' => 'Dr. Card Test']);
        $project->update(['project_incharge_id' => $pi->id]);
        $this->actingAs($this->maker)->get(route('incharges.index', ['month' => '2026-08']))->assertOk()
            ->assertSee('data-month-picker', false)->assertSee('value="2026-08"', false)->assertSee('August 2026')
            ->assertSee('pi-chip full', false)->assertSee('2/2 filled')
            ->assertSee('Aug 2026 sub-bills')->assertSee('0/1 made')->assertSee('1 not started');

        \App\Models\AttendanceSheet::query()->create(['project_id' => $project->id, 'month' => '2026-08-01', 'status' => 'submitted']);
        $this->post->update(['sanctioned_qty' => 2]);
        $this->get(route('incharges.index', ['month' => '2026-08']))->assertSee('1 waiting')->assertSee('pi-chip part', false)->assertSee('2/3 filled');
    }
}

