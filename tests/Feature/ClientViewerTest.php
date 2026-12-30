<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\Client;
use App\Models\GemContract;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Client viewer logins (owner, 30 Dec 2026): read only, one client. Created by Super Admins and the Accounts makers for
 * their own agency's clients; the officer sees only their client and never reaches an agency page.
 */
class ClientViewerTest extends TestCase
{
    use RefreshDatabase;

    private array $a = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['SWH' => 'SWACHHA', 'ZPS' => 'M/S Z Plus Surakhya Seva'] as $code => $name) {
            $agency = Agency::query()->create(['code' => $code, 'name' => $name]);
            $icmr = Client::query()->create(['agency_id' => $agency->id, 'name' => "ICMR via {$code}", 'short_code' => 'ICMR']);
            $other = Client::query()->create(['agency_id' => $agency->id, 'name' => "Other client of {$code}", 'short_code' => 'OTH']);
            $mine = GemContract::query()->create(['agency_id' => $agency->id, 'client_id' => $icmr->id, 'bid_no' => "GEM/{$code}/1", 'contract_no' => "GEMC-{$code}-ICMR"]);
            $mine->projects()->create(['name' => "Hub project {$code}", 'code' => "HUB{$code}"]);
            $theirs = GemContract::query()->create(['agency_id' => $agency->id, 'client_id' => $other->id, 'bid_no' => "GEM/{$code}/2", 'contract_no' => "GEMC-{$code}-OTHER"]);
            $theirs->projects()->create(['name' => "Secret project {$code}", 'code' => "SEC{$code}"]);
            $this->a[$code] = ['agency' => $agency, 'icmr' => $icmr, 'other' => $other,
                'accounts' => User::factory()->create(['role' => 'accounts', 'agency_id' => $agency->id]),
                'operator' => User::factory()->create(['role' => 'supervisor', 'agency_id' => $agency->id])];
        }
    }

    private function add(User $by, Client $client, string $email = 'ao@example.test'): \Illuminate\Testing\TestResponse
    {
        $response = $this->actingAs($by)->post(route('client-logins.store'), ['name' => 'S. Mishra, Administrative Officer', 'email' => $email,
            'clients' => [$client->id], 'password' => 'Temp1234', 'active' => '1']);
        $this->flushSession();   // the next login signs in on its own session (AuthenticateSession checks the password hash)

        return $response;
    }

    public function test_accounts_adds_a_view_only_login_for_its_own_client(): void
    {
        $swh = $this->a['SWH'];
        $this->actingAs($swh['accounts'])->get(route('client-logins.index'))->assertOk()->assertSee('Add client login');
        $this->get(route('client-logins.create'))->assertOk()->assertSee($swh['icmr']->name)->assertDontSee($this->a['ZPS']['icmr']->name);
        $this->add($swh['accounts'], $swh['icmr'])->assertRedirect(route('client-logins.index'))->assertSessionHasNoErrors();

        $ao = User::query()->where('email', 'ao@example.test')->sole();
        $this->assertSame(['client', $swh['icmr']->id, $swh['agency']->id, true, false, false, [$swh['icmr']->id]],
            [$ao->role, $ao->client_id, $ao->agency_id, $ao->must_change_password, (bool) $ao->is_super_admin, (bool) $ao->is_developer, $ao->clients()->pluck('clients.id')->all()]);
        $this->get(route('client-logins.index'))->assertSee('S. Mishra, Administrative Officer')->assertSee('Temporary password');

        // Accounts of the other company cannot see or change it, nor add one for this client.
        $zps = $this->a['ZPS'];
        $this->actingAs($zps['accounts'])->get(route('client-logins.index'))->assertOk()->assertDontSee('S. Mishra');
        $this->get(route('client-logins.edit', $ao->id))->assertNotFound();
        $this->add($zps['accounts'], $swh['icmr'], 'other@example.test');
        $this->assertNull(User::query()->where('email', 'other@example.test')->first());

        // An operator cannot manage client logins; client logins only ever reach client viewers.
        $this->actingAs($swh['operator'])->get(route('client-logins.index'))->assertForbidden();
        $this->actingAs($swh['accounts'])->get(route('client-logins.edit', $swh['operator']->id))->assertNotFound();
    }

    public function test_the_officer_sees_only_their_client_and_never_an_agency_page(): void
    {
        $swh = $this->a['SWH'];
        $this->add($swh['accounts'], $swh['icmr']);
        $ao = User::query()->where('email', 'ao@example.test')->sole();
        $ao->forceFill(['must_change_password' => false])->save();

        $this->actingAs($ao)->get(route('client.home'))->assertOk()
            ->assertSee($swh['icmr']->name)->assertSee('GEMC-SWH-ICMR')->assertSee('Hub project SWH')
            ->assertDontSee('GEMC-SWH-OTHER')->assertDontSee('Secret project SWH')->assertDontSee('GEMC-ZPS')->assertDontSee('Hub project ZPS')
            ->assertSee('Client view')->assertDontSee('Admin console');

        // Agency pages send the officer back to their own page; writes are refused.
        foreach (['dashboard', 'employees.index', 'invoices.index', 'tax-invoices.index', 'payments.index', 'bank-letters.index', 'staff.index', 'client-logins.index', 'users.index'] as $route) {
            $this->get(route($route))->assertRedirect(route('client.home'));
        }
        $this->get(route('pi.home'))->assertRedirect(route('client.home'));
        $this->post(route('client-logins.store'), ['name' => 'X', 'email' => 'x@example.test', 'clients' => [$swh['icmr']->id], 'password' => 'Temp1234'])->assertForbidden();
        $this->post('/payments', ['gem_contract_id' => 1])->assertForbidden();
        $this->assertSame(1, User::query()->where('role', 'client')->count());

        // Switched off: cannot use the app any more.
        $ao->forceFill(['active' => false])->save();
        $this->get(route('client.home'))->assertRedirect();
        $this->assertNotSame(200, $this->get(route('client.home'))->getStatusCode());
    }

    public function test_reset_password_and_switch_off_from_the_client_logins_page(): void
    {
        $swh = $this->a['SWH'];
        $this->add($swh['accounts'], $swh['icmr']);
        $ao = User::query()->where('email', 'ao@example.test')->sole();
        $ao->forceFill(['must_change_password' => false])->save();
        $this->actingAs($swh['accounts'])->put(route('client-logins.update', $ao->id), ['name' => $ao->name, 'email' => $ao->email, 'clients' => [$swh['icmr']->id],
            'password' => 'Newpass99'])->assertRedirect(route('client-logins.index'));
        $ao->refresh();
        $this->assertFalse($ao->active);
        $this->assertTrue($ao->must_change_password);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('Newpass99', $ao->password));
        $this->assertSame('client', $ao->role);   // the role cannot be changed here

        // A login whose client was removed sees nothing.
        $ao->forceFill(['active' => true, 'must_change_password' => false, 'client_id' => null])->save();
        $ao->clients()->detach();
        $this->flushSession();
        $this->actingAs($ao)->get(route('client.home'))->assertForbidden();
    }

    /** Step 2 (owner, 30 Dec 2026): staff on post with UAN / ESIC IP, vacancies, replacements and approved attendance only. */
    public function test_officer_sees_staff_and_approved_attendance_of_their_client_only(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $swh = $this->a['SWH'];
        $admin = User::factory()->create(['role' => 'admin', 'agency_id' => $swh['agency']->id]);
        $project = \App\Models\Project::query()->where('code', 'HUBSWH')->sole();
        $post = $project->posts()->create(['designation' => 'Data Entry Operator', 'sanctioned_qty' => 3, 'rate' => 20000]);
        $make = fn (array $x) => \App\Models\Employee::query()->create($x + ['agency_id' => $swh['agency']->id, 'client_id' => $swh['icmr']->id, 'post_id' => $post->id,
            'status' => 'active', 'joining_date' => '2026-09-01', 'bank_name' => 'State Bank of India', 'account_number' => '30111222333444', 'ifsc' => 'SBIN0000001',
            'pan' => 'ABCPM1234Z', 'aadhaar' => '987654321012', 'mobile' => '9876501234', 'address' => 'Secret Lane 7']);
        $main = $make(['emp_code' => 'SW-1001', 'name' => 'Rina Das (sample)', 'uan' => '100200300400', 'esic_ip' => '3300112233']);
        $make(['emp_code' => 'SW-1002', 'name' => 'Bapi Reliever (sample)', 'is_reliever' => true]);
        $gone = $make(['emp_code' => 'SW-1003', 'name' => 'Old Hand (sample)', 'status' => 'inactive', 'exit_date' => '2026-10-15']);
        \App\Models\PostReplacement::query()->create(['agency_id' => $swh['agency']->id, 'post_id' => $post->id, 'old_employee_id' => $gone->id, 'new_employee_id' => $main->id,
            'last_working_day' => '2026-10-15', 'joining_date' => '2026-10-16', 'reason' => 'resigned']);
        // Staff of the other client and of the other company: never shown.
        $secretPost = \App\Models\Project::query()->where('code', 'SECSWH')->sole()->posts()->create(['designation' => 'Secret post', 'sanctioned_qty' => 1, 'rate' => 1]);
        \App\Models\Employee::query()->create(['emp_code' => 'SW-9001', 'name' => 'Other Client Staff (sample)', 'agency_id' => $swh['agency']->id, 'client_id' => $swh['other']->id, 'post_id' => $secretPost->id, 'status' => 'active']);
        $zpsPost = \App\Models\Project::query()->where('code', 'HUBZPS')->sole()->posts()->create(['designation' => 'Guard', 'sanctioned_qty' => 1, 'rate' => 1]);
        \App\Models\Employee::query()->create(['emp_code' => 'ZP-9001', 'name' => 'Z Plus Staff (sample)', 'agency_id' => $this->a['ZPS']['agency']->id, 'client_id' => $this->a['ZPS']['icmr']->id, 'post_id' => $zpsPost->id, 'status' => 'active']);

        $this->actingAs($admin);
        $service = app(\App\Services\Attendance\AttendanceService::class);
        $locked = $service->open($project, \Carbon\CarbonImmutable::parse('2026-10-01'));
        $service->lock($locked, $admin, null);
        $draft = $service->open($project, \Carbon\CarbonImmutable::parse('2026-11-01'));
        $otherSheet = $service->open(\App\Models\Project::query()->where('code', 'SECSWH')->sole(), \Carbon\CarbonImmutable::parse('2026-10-01'));
        $service->lock($otherSheet, $admin, null);
        $this->flushSession();

        $this->add($swh['accounts'], $swh['icmr']);
        $ao = User::query()->where('email', 'ao@example.test')->sole();
        $ao->forceFill(['must_change_password' => false])->save();
        $this->actingAs($ao);

        $staff = $this->get(route('client.staff'))->assertOk()
            ->assertSee('Data Entry Operator')->assertSee('SW-1001')->assertSee('Rina Das (sample)')->assertSee('100200300400')->assertSee('3300112233')
            ->assertSee('Bapi Reliever (sample) (R)')->assertDontSee('Old Hand (sample)')
            ->assertDontSee('Other Client Staff')->assertDontSee('Z Plus Staff')->assertDontSee('Secret post');
        foreach (['30111222333444', '3444', 'ABCPM1234Z', '987654321012', '9876501234', 'Secret Lane', 'SBIN0000001', '20,000', '20000'] as $never) {
            $staff->assertDontSee($never);
        }
        // 3 places, 1 filled (the reliever holds no place), 2 vacant
        $this->assertMatchesRegularExpression('/Data Entry Operator<\/td><td class="text-center"[^>]*>3<\/td>\s*<td class="text-center"[^>]*>1<\/td><td class="text-center text-danger fw-semibold"[^>]*>2<\/td>/', $staff->getContent());
        $this->get(route('client.staff', ['show' => 'left']))->assertOk()->assertSee('Old Hand (sample)')->assertSee('15 Oct 2026')->assertDontSee('Rina Das');
        $this->get(route('client.replacements'))->assertOk()->assertSee('Old Hand (sample)')->assertSee('Rina Das (sample)')->assertSee('16 Oct 2026');

        $this->get(route('client.attendance'))->assertOk()->assertSee('October 2026')->assertDontSee('November 2026')->assertDontSee('Secret project');
        $this->get(route('client.sheet', $locked->id))->assertOk()->assertSee('Rina Das (sample)')->assertSee('Bapi Reliever (sample) (R)')->assertDontSee('30111222333444');
        $this->get(route('client.certificate', $locked->id))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('client.sheet', $draft->id))->assertNotFound();
        $this->get(route('client.sheet', $otherSheet->id))->assertNotFound();
        $this->get(route('client.certificate', $otherSheet->id))->assertNotFound();
        $this->get(route('client.signed', $locked->id))->assertNotFound();   // nothing uploaded yet

        \Illuminate\Support\Facades\Storage::disk('local')->put('certificates/2026-10/signed.pdf', '%PDF-1.4 signed');
        $locked->forceFill(['certificate_path' => 'certificates/2026-10/signed.pdf'])->save();
        $this->get(route('client.attendance'))->assertSee('Signed copy');
        $this->get(route('client.signed', $locked->id))->assertOk();

        // The AO of the other company's ICMR record sees none of this.
        $this->flushSession();
        $this->add($this->a['ZPS']['accounts'], $this->a['ZPS']['icmr'], 'zps-ao@example.test');
        $zao = User::query()->where('email', 'zps-ao@example.test')->sole();
        $zao->forceFill(['must_change_password' => false])->save();
        $this->actingAs($zao)->get(route('client.staff'))->assertOk()->assertDontSee('Rina Das')->assertSee('Z Plus Staff');
        $this->get(route('client.sheet', $locked->id))->assertNotFound();
        $this->get(route('client.signed', $locked->id))->assertNotFound();
    }

    /** Step 3 (owner, 30 Dec 2026): sent tax invoices and sub-bills with PDFs and approved payments only; never drafts. */
    public function test_officer_sees_sent_bills_and_approved_payments_only(): void
    {
        $swh = $this->a['SWH'];
        $admin = User::factory()->create(['role' => 'admin', 'agency_id' => $swh['agency']->id]);
        $hub = \App\Models\Project::query()->where('code', 'HUBSWH')->sole();
        $sec = \App\Models\Project::query()->where('code', 'SECSWH')->sole();
        foreach ([$hub, $sec] as $p) {
            $post = $p->posts()->create(['designation' => 'DEO '.$p->code, 'sanctioned_qty' => 1, 'rate' => 20000]);
            \App\Models\Employee::query()->create(['emp_code' => 'SW-'.$p->id, 'name' => 'Staff '.$p->code, 'agency_id' => $swh['agency']->id,
                'client_id' => $p->contract->client_id, 'post_id' => $post->id, 'status' => 'active', 'joining_date' => '2026-08-01']);
        }
        $this->actingAs($admin);
        $service = app(\App\Services\Attendance\AttendanceService::class);
        $bill = function ($project, string $month) use ($service, $admin) {
            $sheet = $service->open($project, \Carbon\CarbonImmutable::parse($month));
            $service->lock($sheet, $admin, null);

            return app(\App\Services\Billing\InvoiceGenerator::class)->generate($sheet->fresh(), $admin);
        };
        $oct = $bill($hub, '2026-10-01');
        $tax = app(\App\Services\Billing\TaxInvoiceBuilder::class)->create($hub->contract, \Carbon\CarbonImmutable::parse('2026-10-01'), [$oct->id], $admin);
        $oct->forceFill(['status' => 'submitted'])->saveQuietly();
        $tax->forceFill(['status' => 'submitted'])->saveQuietly();
        $nov = $bill($hub, '2026-11-01');   // draft: never shown
        $draftTax = app(\App\Services\Billing\TaxInvoiceBuilder::class)->create($hub->contract, \Carbon\CarbonImmutable::parse('2026-11-01'), [$nov->id], $admin);
        $other = $bill($sec, '2026-10-01');   // the other client's bill
        $other->forceFill(['status' => 'submitted'])->saveQuietly();

        $pay = function (string $utr, string $status, string $received) use ($swh, $hub, $oct, $admin) {
            $r = \App\Models\PaymentReceipt::query()->create(['agency_id' => $swh['agency']->id, 'client_id' => $swh['icmr']->id, 'gem_contract_id' => $hub->gem_contract_id,
                'mode' => 'neft', 'utr_no' => $utr, 'credit_date' => '2026-12-01', 'amount' => $received, 'status' => $status, 'entered_by' => $admin->id]);
            $r->lines()->create(['agency_id' => $swh['agency']->id, 'invoice_id' => $oct->id, 'bill_amount' => $oct->rounded_total, 'taxable' => $oct->taxable, 'received' => $received]);
        };
        $pay('UTRAPPROVED1', 'approved', '1000.00');
        $pay('UTRWAITING2', 'pending', '500.00');
        $this->flushSession();

        $this->add($swh['accounts'], $swh['icmr']);
        $ao = User::query()->where('email', 'ao@example.test')->sole();
        $ao->forceFill(['must_change_password' => false])->save();
        $this->actingAs($ao);

        $due = (float) $oct->rounded_total - 1000;
        $this->get(route('client.bills'))->assertOk()
            ->assertSee('Tax invoice '.$tax->number)->assertSee($oct->invoice_no)->assertSee('UTRAPPROVED1')->assertSee('01 Dec 2026')
            ->assertSee('Part received')->assertSee('due '.inr($due, true))
            ->assertDontSee('UTRWAITING2')->assertDontSee($draftTax->number)->assertDontSee($nov->invoice_no)->assertDontSee($other->invoice_no)->assertDontSee('November 2026');
        $this->get(route('client.tax-pdf', $tax->id))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('client.bill-pdf', $oct->id))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('client.payment-status', $tax->id))->assertOk()->assertHeader('content-type', 'application/pdf');
        $html = view('pdf.tax-payment-status', ['tax' => $tax->fresh(['subBills.project', 'contract', 'agency', 'client']), 'agency' => $tax->agency, 'client' => $tax->client,
            's' => \App\Services\Payments\TaxPaymentStatus::for($tax->fresh('subBills'), approvedOnly: true)])->render();
        $this->assertStringContainsString('UTRAPPROVED1', $html);
        $this->assertStringNotContainsString('UTRWAITING2', $html);

        $this->get(route('client.tax-pdf', $draftTax->id))->assertNotFound();
        $this->get(route('client.payment-status', $draftTax->id))->assertNotFound();
        $this->get(route('client.bill-pdf', $nov->id))->assertNotFound();
        $this->get(route('client.bill-pdf', $other->id))->assertNotFound();

        // The other company's officer sees none of it.
        $this->flushSession();
        $this->add($this->a['ZPS']['accounts'], $this->a['ZPS']['icmr'], 'zps-ao@example.test');
        $zao = User::query()->where('email', 'zps-ao@example.test')->sole();
        $zao->forceFill(['must_change_password' => false])->save();
        $this->actingAs($zao)->get(route('client.bills'))->assertOk()->assertDontSee($tax->number)->assertSee('No bills sent yet');
        $this->get(route('client.tax-pdf', $tax->id))->assertNotFound();
        $this->get(route('client.bill-pdf', $oct->id))->assertNotFound();
    }

    /** Step 4 (owner, 30 Dec 2026): EPF / ESIC challans, logbooks and feedback of the client's work orders; never salary proof. */
    public function test_officer_sees_challans_but_never_salary_proof_or_other_clients_papers(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $swh = $this->a['SWH'];
        $mine = GemContract::query()->where('contract_no', 'GEMC-SWH-ICMR')->sole();
        $theirs = GemContract::query()->where('contract_no', 'GEMC-SWH-OTHER')->sole();
        $paper = function (GemContract $c, string $kind, string $name) {
            \Illuminate\Support\Facades\Storage::disk('local')->put("papers/{$name}", '%PDF-1.4 '.$name);

            return \App\Models\MonthlyPaper::query()->create(['agency_id' => $c->agency_id, 'gem_contract_id' => $c->id, 'month' => '2026-10-01', 'kind' => $kind,
                'path' => "papers/{$name}", 'original_name' => $name]);
        };
        $epf = $paper($mine, 'epf_challan', 'ecr-oct.pdf');
        $esi = $paper($mine, 'esi_challan', 'esic-oct.pdf');
        $salary = $paper($mine, 'salary_proof', 'salary-bank-statement.pdf');
        $other = $paper($mine, 'other', 'internal-note.pdf');
        $foreign = $paper($theirs, 'epf_challan', 'other-client-ecr.pdf');

        $this->add($swh['accounts'], $swh['icmr']);
        $ao = User::query()->where('email', 'ao@example.test')->sole();
        $ao->forceFill(['must_change_password' => false])->save();
        $this->actingAs($ao)->get(route('client.papers'))->assertOk()
            ->assertSee('October 2026')->assertSee('EPF challan (ECR)')->assertSee('ESIC challan')->assertSee('ecr-oct.pdf')->assertSee('esic-oct.pdf')
            ->assertDontSee('salary-bank-statement.pdf')->assertDontSee('internal-note.pdf')->assertDontSee('other-client-ecr.pdf');
        $this->get(route('client.paper', $epf->id))->assertOk();
        $this->get(route('client.paper', $esi->id))->assertOk();
        foreach ([$salary, $other, $foreign] as $hidden) {
            $this->get(route('client.paper', $hidden->id))->assertNotFound();
        }

        $this->flushSession();
        $this->add($this->a['ZPS']['accounts'], $this->a['ZPS']['icmr'], 'zps-ao@example.test');
        $zao = User::query()->where('email', 'zps-ao@example.test')->sole();
        $zao->forceFill(['must_change_password' => false])->save();
        $this->actingAs($zao)->get(route('client.papers'))->assertOk()->assertDontSee('ecr-oct.pdf')->assertSee('No challans or papers uploaded yet');
        $this->get(route('client.paper', $epf->id))->assertNotFound();
    }

    /** Owner, 30 Dec 2026: one AO login linked to both companies' ICMR records, switching between them. */
    public function test_one_login_switches_between_both_companies_icmr_records(): void
    {
        [$swh, $zps] = [$this->a['SWH'], $this->a['ZPS']];
        $this->add($swh['accounts'], $swh['icmr']);
        $ao = User::query()->where('email', 'ao@example.test')->sole();

        // Z Plus Accounts sees the login (it is linked to... nothing of theirs yet): not found until a Super Admin or they link it.
        $this->actingAs($zps['accounts'])->get(route('client-logins.edit', $ao->id))->assertNotFound();
        // A Super Admin working for both companies links the Z Plus ICMR record too.
        $owner = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $this->flushSession();
        $this->actingAs($owner)->get(route('client-logins.edit', $ao->id))->assertOk()->assertSee($zps['icmr']->name)->assertSee($swh['icmr']->name);
        $this->put(route('client-logins.update', $ao->id), ['name' => $ao->name, 'email' => $ao->email, 'clients' => [$swh['icmr']->id, $zps['icmr']->id], 'active' => '1'])
            ->assertRedirect(route('client-logins.index'));
        $this->assertEqualsCanonicalizing([$swh['icmr']->id, $zps['icmr']->id], \App\Support\Agency\AgencyContext::unscoped(fn () => $ao->clients()->pluck('clients.id')->all()));

        // Z Plus Accounts now sees the login, ticks only its own clients, and keeps SWACHHA's link.
        $this->flushSession();
        $this->actingAs($zps['accounts'])->get(route('client-logins.edit', $ao->id))->assertOk()->assertSee('Also linked by the other company')->assertSee($swh['icmr']->name);
        $this->put(route('client-logins.update', $ao->id), ['name' => $ao->name, 'email' => $ao->email, 'clients' => [$zps['icmr']->id, $zps['other']->id], 'active' => '1'])
            ->assertRedirect(route('client-logins.index'));
        $this->assertEqualsCanonicalizing([$swh['icmr']->id, $zps['icmr']->id, $zps['other']->id], \App\Support\Agency\AgencyContext::unscoped(fn () => $ao->clients()->pluck('clients.id')->all()));
        // and cannot reset the password or rename / switch off a login shared with the other company (it could then sign
        // in as the officer and read SWACHHA's records); the form says so
        $this->get(route('client-logins.edit', $ao->id))->assertSee('Here you can only tick or untick');
        $this->put(route('client-logins.update', $ao->id), ['name' => 'Taken over', 'email' => 'mine@example.test', 'password' => 'Hijack123', 'clients' => [$zps['icmr']->id, $zps['other']->id]]);
        $fresh = $ao->fresh();
        $this->assertSame(['S. Mishra, Administrative Officer', 'ao@example.test', true], [$fresh->name, $fresh->email, (bool) $fresh->active]);
        $this->assertFalse(\Illuminate\Support\Facades\Hash::check('Hijack123', $fresh->password));
        // and may not tick SWACHHA's client itself
        $this->put(route('client-logins.update', $ao->id), ['name' => $ao->name, 'email' => $ao->email, 'clients' => [$swh['other']->id], 'active' => '1']);
        $this->assertNotContains($swh['other']->id, \App\Support\Agency\AgencyContext::unscoped(fn () => $ao->clients()->pluck('clients.id')->all()));

        // Z Plus Accounts adds "a new login" with the same e-mail: its client is linked to the existing login instead.
        $ao->clients()->detach($zps['other']->id);
        $this->flushSession();
        $this->actingAs($zps['accounts'])->post(route('client-logins.store'), ['name' => 'Someone else', 'email' => 'ao@example.test', 'clients' => [$zps['other']->id], 'password' => 'Other1234', 'active' => '1'])
            ->assertRedirect(route('client-logins.index'))->assertSessionHas('status', fn ($m) => str_contains($m, 'already had a client login'));
        $this->assertSame(1, User::query()->where('email', 'ao@example.test')->count());
        $this->assertSame(['S. Mishra, Administrative Officer', true], [$ao->fresh()->name, \Illuminate\Support\Facades\Hash::check('Temp1234', $ao->fresh()->password)]);
        $this->assertEqualsCanonicalizing([$swh['icmr']->id, $zps['icmr']->id, $zps['other']->id], \App\Support\Agency\AgencyContext::unscoped(fn () => $ao->clients()->pluck('clients.id')->all()));
        // but an e-mail of a staff login is still refused
        $this->actingAs($zps['accounts'])->post(route('client-logins.store'), ['name' => 'X', 'email' => $zps['operator']->email, 'clients' => [$zps['icmr']->id], 'password' => 'Temp1234', 'active' => '1'])
            ->assertSessionHasErrors('email');
        $this->assertSame('supervisor', $zps['operator']->fresh()->role);

        // The officer: starts on SWACHHA's ICMR, switches to Z Plus's, never to an unlinked client.
        $ao->refresh()->forceFill(['must_change_password' => false])->save();
        $this->flushSession();
        $this->actingAs($ao)->get(route('client.home'))->assertOk()->assertSee('GEMC-SWH-ICMR')->assertDontSee('GEMC-ZPS-ICMR')->assertSee('Showing');
        $this->post(route('client.switch'), ['client' => $zps['icmr']->id])->assertRedirect(route('client.home'));
        $this->assertSame([$zps['icmr']->id, $zps['agency']->id], [(int) $ao->fresh()->client_id, (int) $ao->fresh()->agency_id]);
        $this->actingAs($ao->fresh())->get(route('client.home'))->assertOk()->assertSee('GEMC-ZPS-ICMR')->assertDontSee('GEMC-SWH-ICMR')->assertSee('M/S Z Plus Surakhya Seva');
        $this->post(route('client.switch'), ['client' => $swh['other']->id])->assertNotFound();
        $this->assertSame($zps['icmr']->id, (int) $ao->fresh()->client_id);

        // A link removed: the officer moves to a client they may still see.
        $ao->clients()->detach($zps['icmr']->id);
        $this->actingAs($ao->fresh())->get(route('client.home'))->assertOk();
        $this->assertContains((int) $ao->fresh()->client_id, [$swh['icmr']->id, $zps['other']->id]);
    }

    public function test_developer_users_page_sends_client_logins_to_their_own_page(): void
    {
        $swh = $this->a['SWH'];
        $this->add($swh['accounts'], $swh['icmr']);
        $ao = User::query()->where('email', 'ao@example.test')->sole();
        $dev = $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->actingAs($dev)->get(route('users.edit', $ao))->assertRedirect(route('client-logins.edit', $ao->id));
        $this->put(route('users.update', $ao), ['name' => 'X', 'email' => $ao->email, 'role' => 'admin', 'active' => '1'])->assertNotFound();
        $this->assertSame('client', $ao->fresh()->role);
    }
}
