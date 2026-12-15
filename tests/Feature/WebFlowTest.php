<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\AttendanceSheet;
use App\Models\Client;
use App\Models\Employee;
use App\Models\GemContract;
use App\Models\GeneratedDocument;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Services\Billing\InvoiceGenerator;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebFlowTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    public function test_guests_are_sent_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Sign in');
    }

    public function test_login_with_wrong_password_is_rejected(): void
    {
        $user = $this->user('admin');
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_every_page_renders_for_admin(): void
    {
        $this->seed(DemoSeeder::class);
        $admin = $this->makeDeveloper($this->user('admin'));   // '/import' is the developer's (19 Nov 2026)
        $employee = Employee::query()->first();

        foreach (['/', '/agencies', '/agencies/create', '/clients', '/clients/create', '/contracts', '/contracts/create', '/contracts/1',
            '/contracts/1/edit', '/employees', '/employees/create', "/employees/{$employee->id}", "/employees/{$employee->id}/edit",
            '/attendance', '/invoices', '/import'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }

    public function test_full_october_flow_through_the_screens(): void
    {
        $this->withoutOwnerApproval();   // billing rules before owner approvals; see ApprovalTest
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $accounts = $this->user('accounts');

        // Start the sheet with the October holidays.
        $this->actingAs($accounts)->post('/attendance', ['project_id' => 1, 'month' => '2026-10', 'holidays' => '2, 19, 20'])
            ->assertRedirect('/attendance/1');
        $sheet = AttendanceSheet::query()->firstOrFail();
        $this->get('/attendance/1')->assertOk()->assertSee('Amit Kumar (sample)');
        $this->get('/attendance/1/certificate')->assertOk()->assertHeader('content-type', 'application/pdf');

        // Locking needs the signed certificate.
        $this->post('/attendance/1/lock')->assertSessionHasErrors('certificate');
        // Locking (approving) makes the sub-bill straight away.
        $this->post('/attendance/1/lock', ['certificate' => UploadedFile::fake()->create('signed.pdf', 200, 'application/pdf')])
            ->assertSessionHasNoErrors()->assertRedirect('/invoices/1');
        $this->assertTrue($sheet->fresh()->isLocked());
        $invoice = Invoice::query()->firstOrFail();
        $this->assertSame('ZP/001/26-27(MPH)', $invoice->invoice_no);
        $this->assertSame('104791.00', $invoice->rounded_total);
        $this->get('/invoices/1')->assertOk()->assertSee('₹1,04,791.00')->assertSee('One Lakh Four Thousand Seven Hundred Ninety One');
        $this->get('/invoices/1/pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get('/invoices/1/covering-letter')->assertOk()->assertHeader('content-type', 'application/pdf');

        // Two levels only (19 Nov 2026): draft -> submitted -> paid; skipping a step or the old internal approve is refused.
        $this->post('/invoices/1/status', ['status' => 'paid'])->assertSessionHasErrors('status');
        $this->post('/invoices/1/status', ['status' => 'approved'])->assertSessionHasErrors('status');
        $this->post('/invoices/1/status', ['status' => 'submitted'])->assertSessionHasNoErrors();
        // Security audit M3 (26 Nov 2026): only a Super Admin marks a bill paid by hand.
        $this->post('/invoices/1/status', ['status' => 'paid', 'paid_on' => '2026-12-10'])->assertSessionHasErrors('status');
        $this->assertSame('submitted', $invoice->fresh()->status);
        auth()->user()->forceFill(['is_super_admin' => true, 'role' => 'admin'])->save();
        $this->post('/invoices/1/status', ['status' => 'paid', 'paid_on' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->assertSame('paid', $invoice->fresh()->status);
    }

    public function test_supervisor_cannot_bill_import_or_edit_masters(): void
    {
        $this->seed(DemoSeeder::class);
        $sup = $this->user('supervisor');

        $this->actingAs($sup)->get('/import')->assertForbidden();
        $this->get('/employees/create')->assertForbidden();
        $this->post('/clients', ['name' => 'X', 'short_code' => 'X', 'state_code' => '21', 'payment_term_days' => 30, 'status' => 'active'])->assertForbidden();
        $this->post('/invoices', ['attendance_sheet_id' => 1])->assertForbidden();
        // Supervisors do run attendance.
        $this->post('/attendance', ['project_id' => 1, 'month' => '2026-10'])->assertRedirect('/attendance/1');
    }

    public function test_bank_account_number_is_never_sent_back_to_the_browser(): void
    {
        $this->seed(DemoSeeder::class);
        $employee = Employee::query()->firstOrFail();
        $employee->update(['account_number' => '2957101004245']);

        $html = $this->actingAs($this->user('admin'))->get("/employees/{$employee->id}/edit")->assertOk()->getContent();
        $this->assertStringNotContainsString('2957101004245', $html);
        $this->assertStringContainsString('••••4245', $html);

        // Saving the form with the field left blank keeps the stored number.
        $this->put("/employees/{$employee->id}", ['emp_code' => $employee->emp_code, 'agency_id' => $employee->agency_id, 'name' => $employee->name, 'status' => 'active', 'account_number' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame('2957101004245', $employee->fresh()->account_number);
    }

    public function test_invalid_ifsc_is_rejected_with_a_clear_message(): void
    {
        $this->seed(DemoSeeder::class);
        $employee = Employee::query()->firstOrFail();
        $this->actingAs($this->user('admin'))
            ->put("/employees/{$employee->id}", ['emp_code' => $employee->emp_code, 'agency_id' => $employee->agency_id, 'name' => $employee->name, 'status' => 'active', 'ifsc' => 'BARB0VJNIVI00000'])
            ->assertSessionHasErrors(['ifsc' => 'An IFSC has 11 characters: 4 letters, a zero, then 6 letters or digits.']);
    }

    public function test_appointment_letter_gets_a_number_once(): void
    {
        $this->seed(DemoSeeder::class);
        $employee = Employee::query()->firstOrFail();
        $admin = $this->user('admin');

        $this->actingAs($admin)->get("/employees/{$employee->id}/appointment-letter")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get("/employees/{$employee->id}/appointment-letter")->assertOk();
        $this->get("/employees/{$employee->id}")->assertSee('ZPS/NIHR/MPH/001/26');   // three-digit serial (owner, 22 Nov 2026)
        $this->assertSame(1, GeneratedDocument::query()->count());
    }

    public function test_empty_bills_page_explains_how_to_make_a_bill_and_lists_unlocked_months(): void
    {
        $this->seed(DemoSeeder::class);
        $admin = $this->user('admin');
        $this->actingAs($admin)->get('/invoices')->assertOk()->assertSee('How a bill is made')->assertSee('No attendance is waiting to be locked');

        $this->post('/attendance', ['project_id' => 1, 'month' => '2026-10']);
        $this->get('/invoices')->assertOk()->assertSee('Attendance started but not locked yet')->assertSee('Open and lock');
    }

    public function test_attendance_shows_and_filters_by_agency_and_client(): void
    {
        $this->seed(DemoSeeder::class);
        $admin = $this->user('admin');
        $zps = Agency::query()->where('code', 'ZPS')->firstOrFail();
        $swh = Agency::query()->where('code', 'SWH')->firstOrFail();

        $this->actingAs($admin)->get('/attendance?month=2026-10')->assertOk()
            ->assertSee('id="f-agency"', false)->assertSee('id="f-client"', false)->assertSee('MPH')->assertSee('M/S Z Plus Surakhya Seva');
        $this->get('/attendance?month=2026-10&agency='.$swh->id)->assertOk()->assertDontSee('data-project="MPH"', false);
        $this->get('/attendance?month=2026-10&agency='.$zps->id)->assertOk()->assertSee('data-project="MPH"', false);

        $this->post('/attendance', ['project_id' => 1, 'month' => '2026-10']);
        $this->get('/attendance/1')->assertSee('Agency:')->assertSee('M/S Z Plus Surakhya Seva')->assertSee('ICMR-NIHR (RMRCBB), Bhubaneswar');
        $this->get('/attendance/1/certificate')->assertOk();
    }

    public function test_bills_show_and_filter_by_agency_and_client(): void
    {
        $this->withoutOwnerApproval();   // billing rules before owner approvals; see ApprovalTest
        $this->seed(DemoSeeder::class);
        $admin = $this->user('admin');
        $zps = Agency::query()->where('code', 'ZPS')->firstOrFail();
        $swh = Agency::query()->where('code', 'SWH')->firstOrFail();
        $sheet = app(AttendanceService::class)->open(Project::query()->firstOrFail(), CarbonImmutable::parse('2026-10-01'));
        app(AttendanceService::class)->lock($sheet, $admin, null);

        $this->actingAs($admin)->get('/invoices')->assertOk()->assertSee('Ready to bill')->assertSee('M/S Z Plus Surakhya Seva')->assertSee('ICMR-NIHR (RMRCBB), Bhubaneswar');
        $this->post('/invoices', ['attendance_sheet_id' => $sheet->id]);

        $this->get('/invoices?month=')->assertSee('id="f-agency"', false)->assertSee('id="f-client"', false)->assertSee('ZP/001/26-27(MPH)');
        $this->get('/invoices?month=&agency='.$swh->id)->assertDontSee('ZP/001/26-27(MPH)');
        $this->get('/invoices?month=&agency='.$zps->id)->assertSee('ZP/001/26-27(MPH)');
        $this->get('/invoices/1')->assertSee('Agency:')->assertSee('M/S Z Plus Surakhya Seva')->assertSee('Client:');
    }

    public function test_dashboard_shows_and_filters_by_agency_and_client(): void
    {
        $this->seed(DemoSeeder::class);
        $admin = $this->user('admin');
        $zps = Agency::query()->where('code', 'ZPS')->firstOrFail();
        $swh = Agency::query()->where('code', 'SWH')->firstOrFail();
        $sheet = app(AttendanceService::class)->open(Project::query()->firstOrFail(), CarbonImmutable::parse(now()->subMonthNoOverflow()->startOfMonth()->toDateString()));
        app(AttendanceService::class)->lock($sheet, $admin, null);
        app(InvoiceGenerator::class)->generate($sheet->fresh(), $admin);

        $all = $this->actingAs($admin)->get('/')->assertOk()
            ->assertSee('id="f-agency"', false)->assertSee('id="f-client"', false)
            ->assertSee('By agency and client')->assertSee('M/S Z Plus Surakhya Seva')->assertSee('SWACHHA')->assertSee('₹1,04,791');

        // SWACHHA has no staff or bills in the demo data, so its view shows zero billed.
        $this->get('/?agency='.$swh->id)->assertOk()->assertSee('Showing SWACHHA')->assertDontSee('ZP/001/26-27(MPH)');
        $this->get('/?agency='.$zps->id)->assertOk()->assertSee('ZP/001/26-27(MPH)')->assertSee('₹1,04,791');
    }

    public function test_bill_pdf_names_the_agency_and_client(): void
    {
        $this->seed(DemoSeeder::class);
        $admin = $this->user('admin');
        $service = app(AttendanceService::class);
        $sheet = $service->open(Project::query()->firstOrFail(), CarbonImmutable::parse('2026-10-01'));
        $service->lock($sheet, $admin, null);
        $invoice = app(InvoiceGenerator::class)->generate($sheet->fresh(), $admin);

        // Render the PDF templates as HTML to check their content.
        $html = view('pdf.invoice', ['invoice' => $invoice->load('lines'), 'agency' => $invoice->contract->agency,
            'client' => $invoice->contract->client, 'project' => $invoice->project, 'contract' => $invoice->contract])->render();
        $this->assertStringContainsString('M/S Z PLUS SURAKHYA SEVA', $html);                 // agency in the header
        $this->assertStringContainsString('The Administrative Officer', $html);               // client in "To,"
        $this->assertStringContainsString('Total Monthly Wages', $html);

        $letter = view('pdf.covering-letter', ['invoice' => $invoice, 'agency' => $invoice->contract->agency,
            'client' => $invoice->contract->client, 'project' => $invoice->project, 'contract' => $invoice->contract])->render();
        $this->assertStringContainsString('<b>Agency:</b> M/S Z Plus Surakhya Seva', $letter);
        $this->assertStringContainsString('<b>Client:</b> ICMR-NIHR (RMRCBB), Bhubaneswar', $letter);

        $this->actingAs($admin)->get("/invoices/{$invoice->id}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_appointment_letter_is_a_government_style_order_with_statutory_deductions(): void
    {
        $this->seed(DemoSeeder::class);
        $employee = Employee::query()->with('post.project.contract')->firstOrFail();
        $employee->forceFill(['pf_applicable' => true, 'esic_applicable' => false, 'tds_applicable' => true, 'rate_override' => null])->save();
        $employee->post->update(['rate' => 25000]);

        $pdf = $this->actingAs($this->user('admin'))->get("/employees/{$employee->id}/appointment-letter")->assertOk()
            ->assertHeader('content-type', 'application/pdf')->getContent();
        $text = preg_replace('/\s+/', ' ', (new \Smalot\PdfParser\Parser)->parseContent($pdf)->getText());

        $this->assertStringContainsString('APPOINTMENT ORDER', $text);
        $this->assertStringContainsString('No. ZPS/NIHR/MPH/001/26', $text);
        $this->assertStringContainsString('M/S Z Plus Surakhya Seva', $text);          // agency
        $this->assertStringContainsString('ICMR-NIHR (RMRCBB), Bhubaneswar', $text);   // client
        $this->assertMatchesRegularExpression('/EPF, employee share @ 12%.*Applicable 3,000/', $text);   // 12% of 25,000 (ceiling from 17.09.2026)
        $this->assertMatchesRegularExpression('/ESI, employee share @ 0.75% Not applicable –/u', $text);
        $this->assertMatchesRegularExpression('/TDS @ 2% Applicable 500/', $text);
        $this->assertStringContainsString('21,500', $text);                             // net for a full month: 25,000 − 3,000 − 500
        $this->assertStringContainsString('ACCEPTANCE OF APPOINTMENT', $text);
        $this->assertStringContainsString('Your Appointment Order No. ZPS/NIHR/MPH/001/26', $text);
        $this->assertStringContainsString('(Signature of the appointee)', $text);
    }

    public function test_attendance_certificate_names_the_agency_and_client(): void
    {
        $this->seed(DemoSeeder::class);
        $sheet = app(AttendanceService::class)->open(Project::query()->firstOrFail(), CarbonImmutable::parse('2026-10-01'));
        $sheet->load('entries.employee.post', 'project.contract.client', 'project.contract.agency');

        $html = view('pdf.attendance-certificate', ['sheet' => $sheet, 'showBank' => false])->render();
        $this->assertStringContainsString('<b>Agency:</b> M/S Z Plus Surakhya Seva (ZPS)', $html);
        $this->assertStringContainsString('<b>Client:</b> ICMR-NIHR (RMRCBB), Bhubaneswar', $html);
        $this->assertStringContainsString('<b>GeM contract:</b> GEMC-511687731718030', $html);
    }

    public function test_attendance_filters_by_contract_and_project(): void
    {
        $this->seed(DemoSeeder::class);
        $admin = $this->user('admin');
        $contract = GemContract::query()->firstOrFail();
        $other = $contract->projects()->create(['name' => 'Second Project', 'code' => 'SECOND']);

        $this->actingAs($admin)->get('/attendance?month=2026-10')->assertOk()
            ->assertSee('<th>Work order</th>', false)->assertSee('<th>Project In-charge</th>', false)
            ->assertSee('id="f-contract"', false)->assertSee('id="f-project"', false)
            ->assertSee('Second Project')->assertSee('GEMC-511687731718030</a>', false);
        $this->get('/attendance?month=2026-10&contract='.$contract->id)->assertSee('Second Project');
        $mph = Project::query()->where('code', 'MPH')->firstOrFail();
        $this->get('/attendance?month=2026-10&project='.$mph->id)->assertDontSee('data-project="Second Project"', false);
    }

    public function test_attendance_locked_count_only_covers_listed_projects(): void
    {
        $this->seed(DemoSeeder::class);
        $admin = $this->user('admin');
        $service = app(AttendanceService::class);
        $sheet = $service->open(Project::query()->where('code', 'MPH')->firstOrFail(), CarbonImmutable::parse('2026-10-01'));
        $service->lock($sheet, $admin, null);
        $swh = Agency::query()->where('code', 'SWH')->firstOrFail();

        $this->actingAs($admin)->get('/attendance?month=2026-10')->assertSee('1 of 1 projects locked');
        $this->get('/attendance?month=2026-10&agency='.$swh->id)->assertSee('0 of 0 projects locked');   // MPH is Z Plus's
    }

    public function test_bills_show_and_filter_by_contract_and_project(): void
    {
        $this->seed(DemoSeeder::class);
        $admin = $this->user('admin');
        $service = app(AttendanceService::class);
        $mph = Project::query()->where('code', 'MPH')->firstOrFail();
        $sheet = $service->open($mph, CarbonImmutable::parse('2026-10-01'));
        $service->lock($sheet, $admin, null);
        app(InvoiceGenerator::class)->generate($sheet->fresh(), $admin);
        $other = $mph->contract->projects()->create(['name' => 'Second Project', 'code' => 'SECOND']);

        $this->actingAs($admin)->get('/invoices?month=')->assertOk()
            ->assertSee('<th>Bill no.</th><th>Project</th><th>Month</th><th class="text-center">Staff</th><th class="num">Wages</th>', false)   // work order heads its group; Staff column (22 Nov 2026)
            ->assertSee('GEMC-511687731718030</a>', false)->assertSee('PI: Dr. S. Kanungo')->assertSee('Total GEMC-511687731718030')
            ->assertSee('id="f-contract"', false)->assertSee('id="f-project"', false);
        $this->get('/invoices?month=&contract='.$mph->gem_contract_id)->assertSee('ZP/001/26-27(MPH)');
        $this->get('/invoices?month=&project='.$other->id)->assertDontSee('ZP/001/26-27(MPH)</a>', false);
    }

    public function test_dashboard_shows_and_filters_by_contract_and_project(): void
    {
        $this->seed(DemoSeeder::class);
        $admin = $this->user('admin');
        $service = app(AttendanceService::class);
        $mph = Project::query()->where('code', 'MPH')->firstOrFail();
        $sheet = $service->open($mph, CarbonImmutable::parse(now()->subMonthNoOverflow()->startOfMonth()->toDateString()));
        $service->lock($sheet, $admin, null);
        app(InvoiceGenerator::class)->generate($sheet->fresh(), $admin);
        $other = $mph->contract->projects()->create(['name' => 'Second Project', 'code' => 'SECOND']);

        $this->actingAs($admin)->get('/')->assertOk()
            ->assertSee('id="f-contract"', false)->assertSee('id="f-project"', false)
            ->assertSee('By work order and project')->assertSee('Second Project')->assertSee('Billed</span>', false);
        // Narrowed to the other project: nothing billed, MPH not in the project table.
        $this->get('/?project='.$other->id)->assertOk()->assertSee('₹0')->assertDontSee('PI: Dr. S. Kanungo');
        $this->get('/?contract='.$mph->gem_contract_id)->assertOk()->assertSee('₹1,04,791');
    }

    public function test_attendance_is_split_into_agency_blocks(): void
    {
        $this->seed(DemoSeeder::class);
        $admin = $this->user('admin');
        $swh = Agency::query()->where('code', 'SWH')->firstOrFail();
        $swhClient = Client::query()->where('agency_id', $swh->id)->firstOrFail();
        $k = GemContract::query()->create(['agency_id' => $swh->id, 'client_id' => $swhClient->id, 'bid_no' => 'GEM/2026/B/1', 'contract_no' => 'GEMC-1']);
        $k->projects()->create(['name' => 'AAA Swachha Project', 'code' => 'AAA']);
        $service = app(AttendanceService::class);
        $sheet = $service->open(Project::query()->where('code', 'MPH')->firstOrFail(), CarbonImmutable::parse('2026-10-01'));
        $service->lock($sheet, $admin, null);

        $html = $this->actingAs($admin)->get('/attendance?month=2026-10')->assertOk()->getContent();
        // Work Orders style (owner, 23 Nov 2026): one card per project, agencies in order, each card naming its agency and client.
        $mph = strpos($html, 'data-project="MPH"');
        $aaa = strpos($html, 'data-project="AAA Swachha Project"');
        $this->assertNotFalse($mph);
        $this->assertGreaterThan($mph, $aaa);   // M/S Z Plus before SWACHHA
        // Columns (owner, 2 Dec 2026): a dark row per agency and client above its projects.
        $this->assertStringContainsString('<b>SWACHHA</b>', $html);
        $this->assertStringContainsString('<b>M/S Z Plus Surakhya Seva</b>', $html);
        $this->assertStringNotContainsString('<span class="wo-type off">ZPS</span>', $html);   // no SWH / ZPS badge (owner, 15 Dec 2026)
        $this->assertStringContainsString('1 of 2 projects locked', $html);
        $this->assertStringContainsString('Locked (1)', $html);
        $this->assertStringContainsString('Not started (1)', $html);
    }

    public function test_bills_are_split_into_agency_blocks(): void
    {
        $user = $this->user('admin');
        $service = app(AttendanceService::class);
        foreach (['SWH' => 'SWACHHA', 'ZPS' => 'M/S Z Plus Surakhya Seva'] as $code => $name) {
            $agency = Agency::query()->create(['name' => $name, 'code' => $code]);
            $client = Client::query()->create(['name' => 'ICMR', 'short_code' => 'ICMR', 'agency_id' => $agency->id]);
            $k = GemContract::query()->create(['agency_id' => $agency->id, 'client_id' => $client->id, 'bid_no' => "B-{$code}", 'contract_no' => "C-{$code}"]);
            $project = $k->projects()->create(['name' => "Proj {$code}", 'code' => "P{$code}"]);
            $post = $project->posts()->create(['designation' => 'PTS', 'sanctioned_qty' => 1, 'rate' => 30000]);
            Employee::query()->create(['emp_code' => "E-{$code}", 'name' => "Staff {$code}", 'post_id' => $post->id, 'agency_id' => $agency->id]);
            $sheet = $service->open($project, CarbonImmutable::parse('2026-10-01'));
            $service->lock($sheet, $user, null);
            app(InvoiceGenerator::class)->generate($sheet->fresh(), $user);
        }

        $html = $this->actingAs($user)->get('/invoices?month=')->assertOk()->getContent();
        $zps = strpos($html, '<b class="fs-6">M/S Z Plus Surakhya Seva</b>');
        $swh = strpos($html, '<b class="fs-6">SWACHHA</b>');
        $this->assertNotFalse($zps);
        $this->assertNotFalse($swh);
        $this->assertLessThan($swh, $zps);                                   // agencies in name order
        $this->assertStringContainsString('1 bill · ₹36,555 billed · ₹0 awaiting payment', $html);
        $this->assertGreaterThan($swh, strpos($html, '>SW/001/26-27(PSWH)</a>'));   // SWACHHA's bill under its heading
    }

    public function test_dashboard_tables_use_agency_blocks(): void
    {
        $this->seed(DemoSeeder::class);
        $admin = $this->user('admin');
        $service = app(AttendanceService::class);
        $sheet = $service->open(Project::query()->where('code', 'MPH')->firstOrFail(), CarbonImmutable::parse(now()->subMonthNoOverflow()->startOfMonth()->toDateString()));
        $service->lock($sheet, $admin, null);
        app(InvoiceGenerator::class)->generate($sheet->fresh(), $admin);

        $html = $this->actingAs($admin)->get('/')->assertOk()->getContent();
        // Z Plus heading appears once per table (clients, projects, recent bills); SWACHHA in the clients table.
        $this->assertSame(3, substr_count($html, '<b class="fs-6">M/S Z Plus Surakhya Seva</b>'));
        $this->assertGreaterThanOrEqual(1, substr_count($html, '<b class="fs-6">SWACHHA</b>'));
        $this->assertStringContainsString('1 client · 1 contract · 2 staff · ₹1,04,791 billed', $html);
        $this->assertStringContainsString('1 project · 2 / 2 staff · 1 locked · 1 billed for', $html);
    }

    public function test_every_list_shows_client_blocks_inside_agency_blocks(): void
    {
        $this->seed(DemoSeeder::class);
        $admin = $this->user('admin');
        $service = app(AttendanceService::class);
        $sheet = $service->open(Project::query()->where('code', 'MPH')->firstOrFail(), CarbonImmutable::parse('2026-10-01'));
        $service->lock($sheet, $admin, null);
        app(InvoiceGenerator::class)->generate($sheet->fresh(), $admin);

        foreach (['/agencies', '/clients', '/contracts', '/posts', '/employees', '/attendance?month=2026-10', '/invoices?month='] as $url) {
            $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();
            if (! in_array($url, ['/agencies', '/contracts', '/posts', '/employees', '/attendance?month=2026-10'], true)) {   // agency details / Work Orders style cards instead (owner, 21 and 23 Nov 2026)
                $this->assertStringContainsString('client-block', $html, "No client block on {$url}");
            }
            if (! in_array($url, ['/contracts', '/posts', '/employees', '/attendance?month=2026-10'], true)) {   // Work Orders style pages name the agency on each card or group row instead (owner, 22 and 23 Nov 2026)
                $this->assertStringContainsString('<b class="fs-6">M/S Z Plus Surakhya Seva</b>', $html, "No agency block on {$url}");
            }
            $this->assertDoesNotMatchRegularExpression('/@(else|endif|endforeach|endcan)\b/', strip_tags($html), "Stray template code on {$url}");
        }
        $this->get('/employees')->assertSee('2 employees · 2 placed on posts');
        $this->get('/invoices?month=')->assertSee('1 bill · ₹1,04,791 billed · ₹0 awaiting payment');
    }
}
