<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\Client;
use App\Models\Employee;
use App\Models\GemContract;
use App\Models\Project;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Services\Payroll\SalaryPayoutSheet;
use App\Support\Agency\AgencyContext;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Owner, 9 Dec 2026: the 7 ASI work orders (Z Plus) and the Register of Wages, Form X. */
class WageRegisterTest extends TestCase
{
    use RefreshDatabase;

    private const NOS = ['GEMC-511687779673659', 'GEMC-511687766773118', 'GEMC-511687762780449', 'GEMC-511687722775736',
        'GEMC-511687772493629', 'GEMC-511687739931758', 'GEMC-511687715503614'];

    public function test_setup_command_previews_then_creates_seven_work_orders_once(): void
    {
        $this->seed(DemoSeeder::class);
        $this->artisan('zplus:setup-asi')->assertSuccessful();
        $this->assertSame(0, AgencyContext::unscoped(fn () => GemContract::query()->whereIn('contract_no', self::NOS)->count()));

        $this->artisan('zplus:setup-asi', ['--apply' => true])->assertSuccessful();
        AgencyContext::unscoped(function () {
            $zps = Agency::query()->where('code', 'ZPS')->firstOrFail();
            $contracts = GemContract::query()->with('projects.posts')->whereIn('contract_no', self::NOS)->get();
            $this->assertCount(7, $contracts);
            $this->assertTrue($contracts->every(fn ($c) => $c->agency_id === $zps->id && $c->billing_type === 'daily' && $c->projects->count() === 1));
            $us1 = $contracts->firstWhere('contract_no', 'GEMC-511687779673659');
            $post = $us1->projects->first()->posts->first();
            $this->assertSame('ASI-US-I', $us1->projects->first()->code);
            $this->assertSame([2, '556.00', true], [(int) $post->sanctioned_qty, number_format((float) $post->rate, 2, '.', ''), (bool) $post->man_day_rate]);
            $this->assertSame(14, $contracts->sum(fn ($c) => $c->projects->first()->posts->first()->sanctioned_qty));
            $this->assertSame('ASI', Client::query()->find($us1->client_id)->short_name ?? 'ASI');
        });

        // Running again adds nothing
        $this->artisan('zplus:setup-asi', ['--apply' => true])->assertSuccessful();
        $this->assertSame(7, AgencyContext::unscoped(fn () => GemContract::query()->whereIn('contract_no', self::NOS)->count()));
    }

    private function asiLocked(): \App\Models\AttendanceSheet
    {
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $this->artisan('zplus:setup-asi', ['--apply' => true])->assertSuccessful();
        $project = AgencyContext::unscoped(fn () => Project::query()->with('posts', 'contract')->where('code', 'ASI-US-I')->firstOrFail());
        foreach (['Worker One (sample)', 'Worker Two (sample)'] as $i => $name) {
            Employee::query()->create(['name' => $name, 'emp_code' => Employee::nextCode(), 'agency_id' => $project->contract->agency_id, 'client_id' => $project->contract->client_id,
                'post_id' => $project->posts->first()->id, 'joining_date' => '2026-10-01', 'status' => 'active', 'pf_applicable' => true, 'esic_applicable' => true,
                'bank_name' => 'State Bank of India', 'account_holder' => strtoupper($name), 'account_number' => '3000000000'.$i, 'ifsc' => 'SBIN0000001']);
        }
        $service = app(AttendanceService::class);
        $sheet = $service->open($project, CarbonImmutable::parse('2026-10-01'));
        $service->lock($sheet, User::factory()->create(['role' => 'admin']), null);

        return $sheet->fresh('project.contract');
    }

    public function test_register_shows_payout_figures_in_page_pdf_word_and_excel(): void
    {
        $sheet = $this->asiLocked();
        $contract = $sheet->project->contract;
        $q = ['agency' => $contract->agency_id, 'month' => '2026-10'];
        $lines = app(SalaryPayoutSheet::class)->lines($sheet)->all();
        $this->assertCount(2, $lines);
        $net = array_sum(array_column($lines, 'net'));
        $gross = array_sum(array_column($lines, 'earned'));

        $this->actingAs(User::factory()->create(['role' => 'accounts']))->get(route('wage-register.show', $q))->assertOk()
            ->assertSee('Register of wages – October 2026')->assertSee('GEMC-511687779673659')->assertSee('Worker One (sample)')
            ->assertSee(number_format($net / 100, 2))->assertSee(number_format($gross / 100, 2))->assertSee('••••0000')->assertDontSee('30000000000');

        $this->get(route('wage-register.pdf', $q))->assertOk()->assertHeader('content-type', 'application/pdf');
        $word = $this->get(route('wage-register.pdf', $q + ['format' => 'word']))->assertOk()->assertHeader('content-type', 'application/msword');
        preg_match('/Content-Location: file:\/\/\/C:\/document\.htm\r\n\r\n(.+?)\r\n--/s', $word->getContent(), $m);
        $html = base64_decode(preg_replace('/\s+/', '', $m[1]));
        $this->assertStringContainsString('REGISTER OF WAGES', $html);
        $this->assertStringContainsString('CONTRACT NO-GEMC-511687779673659', $html);
        $this->assertStringContainsString('October-2026', $html);
        $this->assertStringContainsString('30000000000', $html);        // Accounts may see full account numbers
        $this->assertStringContainsString('M/S Z PLUS SURAKHYA SEVA', $html);
        $this->assertStringNotContainsString('M/S M/S', $html);
        $this->assertStringContainsString(number_format($net / 100, 2), $html);

        $this->get(route('wage-register.excel', $q + ['contract' => $contract->id, 'project' => $sheet->project_id]))->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        // A month with nothing locked: no empty file
        $this->get(route('wage-register.pdf', ['agency' => $contract->agency_id, 'month' => '2026-09']))->assertNotFound();
    }

    public function test_other_agency_and_non_billing_logins_are_kept_out(): void
    {
        $sheet = $this->asiLocked();
        $contract = $sheet->project->contract;
        $other = Agency::query()->withoutGlobalScopes()->whereKeyNot($contract->agency_id)->firstOrFail();
        $outsider = User::factory()->create(['role' => 'accounts', 'agency_id' => $other->id]);
        $this->actingAs($outsider)->get(route('wage-register.show', ['month' => '2026-10', 'contract' => $contract->id]))->assertNotFound();
        $this->get(route('wage-register.pdf', ['month' => '2026-10', 'contract' => $contract->id]))->assertNotFound();
        $this->get(route('wage-register.show', ['month' => '2026-10', 'agency' => $contract->agency_id]))->assertOk()->assertDontSee($contract->contract_no);

        $this->actingAs(User::factory()->create(['role' => 'supervisor']))->get(route('wage-register.show'))->assertForbidden();
    }
    public function test_client_desk_shows_every_step_for_the_chosen_client(): void
    {
        $sheet = $this->asiLocked();
        $contract = $sheet->project->contract;
        $client = $contract->client_id;
        $user = User::factory()->create(['role' => 'accounts']);

        $this->actingAs($user)->get(route('client-desk.show'))->assertOk()->assertSee('Choose a client above')->assertSee('Archaeological Survey of India');
        $page = $this->get(route('client-desk.show', ['client' => $client, 'month' => '2026-10']))->assertOk()
            ->assertSee('Client desk – Archaeological Survey of India')->assertSee('1 · Work order')->assertSee('3 · Register of wages')->assertSee('4 · Bill (= tax invoice)')->assertSee('5 · Payment')
            ->assertSee('ASI-US-I')->assertSee('ASI-US-VII')->assertSee('Approved')->assertSee('Not started – start')
            ->assertSee(route('wage-register.pdf', ['client' => $client, 'month' => '2026-10']));
        foreach (self::NOS as $no) {
            $page->assertSee($no);
        }
        $this->assertMatchesRegularExpression('/Attendance approved\s*1\s*\/\s*7/', strip_tags($page->getContent()));   // attendance approved 1 of 7 projects

        // The register for the whole client: only ASI work orders
        $word = $this->get(route('wage-register.pdf', ['client' => $client, 'month' => '2026-10', 'format' => 'word']))->assertOk();
        preg_match('/Content-Location: file:\/\/\/C:\/document\.htm\r\n\r\n(.+?)\r\n--/s', $word->getContent(), $m);
        $this->assertStringContainsString('CONTRACT NO-GEMC-511687779673659', base64_decode(preg_replace('/\s+/', '', $m[1])));
        // a work order of another client with this client: left out (the client's own work orders are shown; owner, 21 Dec 2026)
        $icmr = AgencyContext::unscoped(fn () => GemContract::query()->whereNotIn('contract_no', self::NOS)->firstOrFail());
        $this->get(route('wage-register.show', ['client' => $client, 'contract' => $icmr->id, 'month' => '2026-10']))->assertOk()->assertDontSee($icmr->contract_no);

        // Other agency and non-billing logins
        $other = Agency::query()->withoutGlobalScopes()->whereKeyNot($contract->agency_id)->firstOrFail();
        $this->actingAs(User::factory()->create(['role' => 'accounts', 'agency_id' => $other->id]))
            ->get(route('client-desk.show', ['client' => $client]))->assertNotFound();
        $this->get(route('client-desk.show'))->assertOk()->assertDontSee('Archaeological Survey of India');
        $this->get(route('wage-register.pdf', ['client' => $client, 'month' => '2026-10']))->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'supervisor']))->get(route('client-desk.show'))->assertForbidden();
    }
}
