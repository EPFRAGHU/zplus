<?php

namespace Tests\Feature;

use App\Models\AttendanceSheet;
use App\Models\Employee;
use App\Models\GemContract;
use App\Models\Invoice;
use App\Models\Post;
use App\Models\User;
use App\Services\Masters\PostCapacity;
use App\Services\Payroll\SalaryPayoutSheet;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Man-days (owner, 2 Dec 2026): a 24-hour guard point = 1 post x 3 shifts = 3 guards, billed at a rate per man-day. */
class ManDaysTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Post $guard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->owner = $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $wo = GemContract::query()->firstOrFail();
        $person = Employee::query()->whereNotNull('post_id')->firstOrFail();
        $this->guard = $wo->projects()->create(['name' => 'Campus security', 'code' => 'SEC'])
            ->posts()->create(['designation' => 'Security Guard', 'sanctioned_qty' => 1, 'shifts_per_day' => 3, 'rate' => 750, 'man_day_rate' => true]);
        foreach ([1, 2, 3] as $i) {
            Employee::query()->create(['emp_code' => 'ZP-70'.$i, 'name' => 'Guard '.$i, 'agency_id' => $person->agency_id, 'client_id' => $person->client_id,
                'post_id' => $this->guard->id, 'status' => 'active', 'joining_date' => '2026-09-01']);
        }
    }

    public function test_one_post_with_three_shifts_holds_three_guards_and_no_more(): void
    {
        $this->assertSame(3, $this->guard->capacity());
        $this->assertSame('1 × 3 shifts', $this->guard->sanctionedLabel());
        $this->assertSame(93, $this->guard->manDays(31));
        $this->expectException(ValidationException::class);
        app(PostCapacity::class)->assertRoom($this->guard->fresh());   // a 4th guard
    }

    public function test_the_bill_is_rate_per_man_day_times_man_days_worked(): void
    {
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
        $bill = Invoice::query()->whereHas('project', fn ($q) => $q->where('code', 'SEC'))->with('lines')->firstOrFail();
        $this->assertSame('69750.00', number_format((float) $bill->wages, 2, '.', ''), '750 x 31 days x 3 guards = 93 man-days');
        $this->assertSame(['daily'], $bill->lines->pluck('rate_type')->unique()->values()->all());

        // The other projects of the same work order keep their monthly rates.
        $mph = Invoice::query()->whereHas('project', fn ($q) => $q->where('code', 'MPH'))->firstOrFail();
        $this->assertSame('86000.00', number_format((float) $mph->wages, 2, '.', ''));

        $page = $this->actingAs($this->owner)->get(route('invoices.show', $bill))->assertOk();
        $page->assertSee('Man-days')->assertSee('1 × 3 = 3')->assertSee('/man-day');
        // Days in month shown for the per-day rows too (owner, 3 Dec 2026), though the amount is rate x days worked.
        $this->assertMatchesRegularExpression('#/man-day</td>\s*<td class="num">31</td>#', $page->getContent());
        $html = view('pdf.invoice', \App\Http\Controllers\InvoiceController::pdfData($bill))->render();
        $this->assertStringContainsString('Man-days (Oct-2026)', $html);
        $this->assertMatchesRegularExpression('#<td class="c">93</td><td class="c">93</td>#', $html, '93 sanctioned, 93 worked');
        $this->assertStringContainsString('750.00 per man-day', $html);

        // Salary: each guard earns 750 x 31.
        $lines = app(SalaryPayoutSheet::class)->lines($bill->sheet);
        $this->assertSame([2325000, 2325000, 2325000], $lines->pluck('earned')->all());
    }

    public function test_the_post_form_saves_shifts_and_man_day_rate(): void
    {
        $post = Post::query()->where('designation', '!=', 'Security Guard')->firstOrFail();
        $this->actingAs($this->owner)->put(route('posts.update', $post), ['designation' => 'Sweeper', 'sanctioned_qty' => 2, 'shifts_per_day' => 2, 'rate' => $post->rate, 'man_day_rate' => '1'])
            ->assertSessionHasNoErrors();
        $post->refresh();
        $this->assertSame(2, $post->shifts_per_day);
        $this->assertTrue($post->man_day_rate);
        $this->assertSame(4, $post->capacity());
        // Without the boxes: back to a normal post.
        $this->put(route('posts.update', $post), ['designation' => 'Sweeper', 'sanctioned_qty' => 2, 'rate' => $post->rate])->assertSessionHasNoErrors();
        $this->assertSame(1, $post->fresh()->shifts_per_day);
        $this->assertFalse($post->fresh()->man_day_rate);
        // Cannot drop below the guards already on a shift post.
        $this->put(route('posts.update', $this->guard), ['designation' => 'Security Guard', 'sanctioned_qty' => 1, 'shifts_per_day' => 2, 'rate' => 750, 'man_day_rate' => '1'])
            ->assertSessionHasErrors('sanctioned_qty');
        $this->get(route('contracts.show', $this->guard->project->gem_contract_id))->assertOk()->assertSee('1 × 3 shifts')->assertSee('billed per man-day');
    }

    /** Owner, 3 Dec 2026: a bill of a daily-rate work order (e.g. Rs 565 per day) looks the same as a post ticked per man-day. */
    public function test_daily_rate_work_order_bills_show_man_days_too(): void
    {
        $wo = \App\Models\GemContract::query()->firstOrFail();
        $wo->update(['billing_type' => 'daily']);
        Post::query()->whereHas('project', fn ($q) => $q->where('gem_contract_id', $wo->id)->where('code', 'MPH'))->update(['rate' => 565]);
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
        $bill = Invoice::query()->whereHas('project', fn ($q) => $q->where('code', 'MPH'))->firstOrFail();
        $this->assertSame('daily', $bill->lines->first()->rate_type);

        $page = $this->actingAs($this->owner)->get(route('invoices.show', $bill))->assertOk();
        $page->assertSee('Days in month')->assertSee('₹565/man-day')->assertSee('Man-days');
        $this->assertMatchesRegularExpression('#/man-day</td>\s*<td class="num">31</td>#', $page->getContent());
        $html = view('pdf.invoice', \App\Http\Controllers\InvoiceController::pdfData($bill))->render();
        $this->assertStringContainsString('565/man-day', $html);
        $this->assertStringContainsString('Man-days (Oct-2026)', $html);
    }
}
