<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\Client;
use App\Models\Employee;
use App\Models\GemContract;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Services\Billing\InvoiceGenerator;
use App\Services\Billing\TaxInvoiceBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Proof that a Z Plus login can never add, change or delete SWACHHA data, and the other way round:
 * every action that writes data is tried against the other agency, and not one row may change.
 */
class CrossAgencyWriteTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = ['agencies', 'clients', 'gem_contracts', 'projects', 'posts', 'employees', 'employee_documents',
        'attendance_sheets', 'attendance_entries', 'invoices', 'invoice_lines', 'tax_invoices', 'users', 'client_user', 'project_user', 'project_incharges', 'signed_documents', 'sent_emails', 'monthly_papers', 'approvals', 'payment_receipts', 'payment_receipt_lines', 'post_replacements', 'wage_rules', 'wage_rule_posts', 'wage_extras', 'invoice_extra_lines', 'salary_payments', 'salary_payment_projects', 'employee_leaves'];

    private User $owner;

    private array $mine = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->owner = User::factory()->create(['role' => 'admin', 'name' => 'Owner']);
        $this->owner->forceFill(['is_super_admin' => true])->save();
    }

    /** One agency with a full chain of records. */
    private function agency(string $code, string $name): array
    {
        $this->actingAs($this->owner);
        $agency = Agency::query()->create(['code' => $code, 'name' => $name]);
        $client = Client::query()->create(['agency_id' => $agency->id, 'name' => "ICMR via {$code}", 'short_code' => 'ICMR']);
        $contract = GemContract::query()->create(['agency_id' => $agency->id, 'client_id' => $client->id, 'bid_no' => "GEM/{$code}", 'contract_no' => "GEMC-{$code}"]);
        $project = $contract->projects()->create(['name' => "P{$code}", 'code' => "P{$code}"]);
        $post = $project->posts()->create(['designation' => "Officer {$code}", 'sanctioned_qty' => 2, 'rate' => 20000]);
        $employee = Employee::query()->create(['emp_code' => "EMP-{$code}", 'name' => "Staff {$code}", 'agency_id' => $agency->id,
            'client_id' => $client->id, 'post_id' => $post->id, 'status' => 'active']);
        $document = $employee->documents()->create(['type' => 'pan', 'path' => "docs/{$code}.pdf", 'original_name' => "{$code}.pdf"]);
        $service = app(AttendanceService::class);
        $open = $service->open($project, CarbonImmutable::parse('2026-10-01'));
        $locked = $service->open($project, CarbonImmutable::parse('2026-09-01'));
        $service->lock($locked, $this->owner, null);
        $invoice = app(InvoiceGenerator::class)->generate($locked->fresh(), $this->owner);
        $second = $service->open($project, CarbonImmutable::parse('2026-08-01'));
        $service->lock($second, $this->owner, null);
        $invoice2 = app(InvoiceGenerator::class)->generate($second->fresh(), $this->owner);
        $tax = app(TaxInvoiceBuilder::class)->create($contract, CarbonImmutable::parse('2026-08-01'), [$invoice2->id], $this->owner);
        $admin = User::factory()->create(['role' => 'admin', 'name' => "{$code} Admin", 'agency_id' => $agency->id]);
        $pi = User::factory()->create(['role' => 'pi', 'name' => "{$code} PI", 'agency_id' => $agency->id]);
        $accounts = User::factory()->create(['role' => 'accounts', 'name' => "{$code} Accounts", 'agency_id' => $agency->id]);   // the maker (owner, 7 Dec 2026)
        $pi->projects()->attach($project->id);
        $viewer = User::factory()->create(['role' => 'client', 'name' => "{$code} AO", 'agency_id' => $agency->id, 'client_id' => $client->id]);   // client viewer (30 Dec 2026)
        $viewer->clients()->attach($client->id);
        $incharge = \App\Models\ProjectIncharge::query()->create(['agency_id' => $agency->id, 'name' => "Dr. {$code}", 'user_id' => $pi->id]);
        $project->update(['project_incharge_id' => $incharge->id]);

        $paper = \App\Models\MonthlyPaper::query()->create(['agency_id' => $agency->id, 'gem_contract_id' => $contract->id, 'month' => '2026-09-01', 'kind' => 'logbook',
            'path' => "papers/{$code}.pdf", 'original_name' => 'logbook.pdf']);

        $approval = \App\Models\Approval::query()->create(['agency_id' => $agency->id, 'type' => 'sub_bill', 'invoice_id' => $invoice->id, 'month' => '2026-10-01',
            'label' => "Sub-bill {$code}", 'fingerprint' => 'x', 'status' => 'pending', 'submitted_by' => $admin->id, 'submitted_at' => now()]);

        $payment = \App\Models\PaymentReceipt::query()->create(['agency_id' => $agency->id, 'client_id' => $client->id, 'gem_contract_id' => $contract->id, 'mode' => 'neft',
            'utr_no' => "UTR{$code}", 'credit_date' => '2026-10-20', 'amount' => '100.00', 'status' => 'pending', 'entered_by' => $admin->id]);
        $payment->lines()->create(['agency_id' => $agency->id, 'invoice_id' => $invoice->id, 'bill_amount' => $invoice->rounded_total, 'taxable' => $invoice->taxable, 'received' => '100.00']);

        // Z Plus pay rules (owner, 9 Dec 2026): each agency's work order has one, with a post bonus and an extra on the locked month
        \App\Models\WageRule::query()->create(['agency_id' => $agency->id, 'gem_contract_id' => $contract->id, 'day_cap' => true, 'epf_base' => 'wages', 'extra_hour_rate' => '100']);
        \App\Models\WageRulePost::query()->create(['agency_id' => $agency->id, 'post_id' => $post->id, 'bonus_monthly' => '1000']);
        \App\Models\WageExtra::query()->create(['agency_id' => $agency->id, 'attendance_sheet_id' => $locked->id, 'employee_id' => $employee->id, 'extra_hours' => '5']);
        $leave = \App\Models\EmployeeLeave::query()->create(['agency_id' => $agency->id, 'employee_id' => $employee->id, 'from_date' => '2026-12-01']);

        // Direct bill (owner, 9 Dec 2026): a bill that is the tax invoice, with a hand-added line
        $july = $service->open($project, CarbonImmutable::parse('2026-07-01'));
        $service->lock($july, $this->owner, null);
        $direct = app(InvoiceGenerator::class)->generate($july->fresh(), $this->owner);
        $direct->forceFill(['direct' => true])->save();
        $extraLine = \App\Models\InvoiceExtraLine::query()->create(['agency_id' => $agency->id, 'invoice_id' => $direct->id, 'description' => 'Uniform', 'quantity' => '1', 'rate' => '100', 'amount' => '100']);

        // Salary marked paid (owner, 14 Dec 2026), for a month with no other records so nothing else is locked.
        $salary = \App\Models\SalaryPayment::query()->create(['agency_id' => $agency->id, 'month' => '2026-06-01', 'paid_on' => '2026-07-05', 'mode' => 'neft', 'neft_reference' => "NEFT{$code}"]);
        $salary->projects()->create(['agency_id' => $agency->id, 'project_id' => $project->id, 'month' => '2026-06-01']);

        return compact('viewer', 'leave', 'salary', 'direct', 'extraLine', 'agency', 'client', 'contract', 'project', 'post', 'employee', 'document', 'open', 'locked', 'invoice', 'tax', 'admin', 'accounts', 'pi', 'incharge', 'paper', 'approval', 'payment');
    }

    private function fingerprint(): string
    {
        return md5(json_encode(collect(self::TABLES)->mapWithKeys(fn ($t) => [$t => DB::table($t)->orderBy('id')->get()])->all()));
    }

    /** Every write action, aimed at the other agency's records ($o). */
    private function attacks(array $o): array
    {
        $codes = $o['open']->entries()->get()->mapWithKeys(fn ($e) => [$e->id => array_fill(1, 31, 'A')])->all();
        $pdf = fn () => UploadedFile::fake()->create('x.pdf', 20, 'application/pdf');

        return [
            'edit their agency' => fn () => $this->put("/agencies/{$o['agency']->id}", ['name' => 'Hacked', 'code' => $o['agency']->code]),
            'add client under their agency' => fn () => $this->post('/clients', ['agency_id' => $o['agency']->id, 'name' => 'X', 'short_code' => 'XX', 'state_code' => '21', 'payment_term_days' => 30, 'status' => 'active']),
            'delete their client' => fn () => $this->delete("/clients/{$o['client']->id}"),
            'delete their work order' => fn () => $this->delete("/contracts/{$o['contract']->id}"),
            'delete their employee' => fn () => $this->delete("/employees/{$o['employee']->id}"),
            'delete their PI In-charge' => fn () => $this->delete("/incharges/{$o['incharge']->id}"),
            'delete their agency' => fn () => $this->delete("/agencies/{$o['agency']->id}"),
            'edit their client' => fn () => $this->put("/clients/{$o['client']->id}", ['agency_id' => $o['agency']->id, 'name' => 'Hacked', 'short_code' => 'ICMR', 'state_code' => '21', 'payment_term_days' => 30, 'status' => 'active']),
            'add contract for their client' => fn () => $this->post('/contracts', ['agency_id' => $o['agency']->id, 'client_id' => $o['client']->id, 'bid_no' => 'B', 'contract_no' => 'NEW-1', 'billing_type' => 'monthly', 'service_charge_percent' => 3.85, 'gst_percent' => 18, 'epf_percent' => 13, 'esic_percent' => 3.25, 'status' => 'active']),
            'edit their contract' => fn () => $this->put("/contracts/{$o['contract']->id}", ['agency_id' => $o['agency']->id, 'client_id' => $o['client']->id, 'bid_no' => 'Hacked', 'contract_no' => $o['contract']->contract_no, 'billing_type' => 'monthly', 'service_charge_percent' => 3.85, 'gst_percent' => 18, 'epf_percent' => 13, 'esic_percent' => 3.25, 'status' => 'active']),
            'add project to their contract' => fn () => $this->post("/contracts/{$o['contract']->id}/projects", ['name' => 'X', 'code' => 'X']),
            'edit their project' => fn () => $this->put("/projects/{$o['project']->id}", ['name' => 'Hacked', 'code' => 'H']),
            'delete their project' => fn () => $this->delete("/projects/{$o['project']->id}"),
            'add post to their project' => fn () => $this->post("/projects/{$o['project']->id}/posts", ['designation' => 'X', 'sanctioned_qty' => 1, 'rate' => 1]),
            'quick-add post under their contract' => fn () => $this->post('/posts/quick', ['agency_id' => $o['agency']->id, 'client_id' => $o['client']->id, 'contract_mode' => 'existing', 'gem_contract_id' => $o['contract']->id, 'project_mode' => 'existing', 'project_id' => $o['project']->id, 'designation' => 'X', 'sanctioned_qty' => 1, 'rate' => 1]),
            'edit their post' => fn () => $this->put("/posts/{$o['post']->id}", ['designation' => 'Hacked', 'sanctioned_qty' => 9, 'rate' => 1]),
            'delete their post' => fn () => $this->delete("/posts/{$o['post']->id}"),
            'fill a vacancy on their post' => fn () => $this->post("/posts/{$o['post']->id}/fill", ['name' => 'Intruder']),
            'replace staff on their post' => fn () => $this->post("/posts/{$o['post']->id}/replace", ['old_employee_id' => $o['employee']->id, 'last_working_day' => '2026-10-10', 'reason' => 'resigned', 'name' => 'Intruder', 'joining_date' => '2026-10-11']),
            'replace their staff from my post' => fn () => $this->post("/posts/{$this->mine['post']->id}/replace", ['old_employee_id' => $o['employee']->id, 'last_working_day' => '2026-10-10', 'reason' => 'resigned', 'name' => 'Intruder', 'joining_date' => '2026-10-11']),
            'add employee on their post' => fn () => $this->post('/employees', ['emp_code' => 'EMP-NEW', 'agency_id' => $o['agency']->id, 'client_id' => $o['client']->id, 'post_id' => $o['post']->id, 'name' => 'X', 'status' => 'active']),
            'add own-agency employee on their post' => fn () => $this->post('/employees', ['emp_code' => 'EMP-NEW2', 'agency_id' => '', 'post_id' => $o['post']->id, 'name' => 'X', 'status' => 'active']),
            'edit their employee' => fn () => $this->put("/employees/{$o['employee']->id}", ['emp_code' => $o['employee']->emp_code, 'agency_id' => $o['agency']->id, 'name' => 'Hacked', 'status' => 'active']),
            'switch EPF on their employee' => fn () => $this->patch("/employees/{$o['employee']->id}/statutory", ['pf_applicable' => '1']),
            'mark their employee pay by NEFT' => fn () => $this->patch("/employees/{$o['employee']->id}/pay-by-neft", ['pay_by_neft' => '1']),
            'upload document to their employee' => fn () => $this->post("/employees/{$o['employee']->id}/documents", ['type' => 'pan', 'file' => $pdf()]),
            'delete their employee document' => fn () => $this->delete("/documents/{$o['document']->id}"),
            'start a month for their project' => fn () => $this->post('/attendance', ['project_id' => $o['project']->id, 'month' => '2026-11']),
            'set admin charges on their employee' => fn () => $this->patch("/employees/{$o['employee']->id}/admin-charges", ['admin_charges' => '9999']),
            'pay their employee by hand' => fn () => $this->patch("/employees/{$o['employee']->id}/pay-by-hand", ['pay_by_hand' => '1']),
            'put their employee on leave' => fn () => $this->post("/employees/{$o['employee']->id}/leaves", ['from_date' => '2026-12-10']),
            'rejoin their leave' => fn () => $this->patch("/employee-leaves/{$o['leave']->id}/rejoin", ['rejoin_date' => '2026-12-20']),
            'remove their leave' => fn () => $this->delete("/employee-leaves/{$o['leave']->id}"),
            'enter day overtime on their month' => fn () => $this->put("/attendance/{$o['open']->id}", ['codes' => $codes, 'oth' => [$o['open']->entries()->value('id') => [1 => '8']]]),
            'enter overtime on their month' => fn () => $this->put("/attendance/{$o['open']->id}", ['codes' => $codes, 'ot' => [$o['employee']->id => '40']]),
            'change their attendance' => fn () => $this->put("/attendance/{$o['open']->id}", ['codes' => $codes]),
            'lock their month' => fn () => $this->post("/attendance/{$o['open']->id}/lock", ['certificate' => $pdf()]),
            'reset their month' => fn () => $this->post("/attendance/{$o['locked']->id}/reset", ['confirm' => 'RESET']),
            'unlock their month' => fn () => $this->post("/attendance/{$o['locked']->id}/unlock", ['remarks' => 'not mine to unlock']),
            'make a bill from their month' => fn () => $this->post('/invoices', ['attendance_sheet_id' => $o['open']->id]),
            'approve their bill' => fn () => $this->post("/invoices/{$o['invoice']->id}/status", ['status' => 'approved']),
            'set their submission date' => fn () => $this->post('/submission-date', ['agency' => $o['invoice']->agency_id, 'month' => '2026-10', 'date' => '2026-12-08']),
            'change their tax invoice number' => fn () => $this->post("/tax-invoices/{$o['tax']->id}/number", ['number' => 'HACKED/T1', 'confirm_sent' => '1']),
            'change their bill number' => fn () => $this->post("/invoices/{$o['invoice']->id}/number", ['invoice_no' => 'HACKED/1', 'confirm_sent' => '1']),
            'recalculate their bill' => fn () => $this->post("/invoices/{$o['invoice']->id}/recalculate"),
            'undo submit of their bill' => fn () => $this->post("/invoices/{$o['invoice']->id}/undo-submit", ['reason' => 'x', 'confirm' => 'UNDO']),
            'add their bill to a tax invoice' => fn () => $this->post("/invoices/{$o['invoice']->id}/add-to-tax-invoice"),
            'change pay rules of their work order' => fn () => $this->put("/contracts/{$o['contract']->id}/pay-rules", ['day_cap' => '0', 'epf_base' => 'per_day', 'epf_per_day' => '1', 'posts' => [$o['post']->id => ['bonus_monthly' => '99999']]]),
            'remove pay rules of their work order' => fn () => $this->delete("/contracts/{$o['contract']->id}/pay-rules"),
            'enter extra hours / recovery on their month' => fn () => $this->put("/attendance/{$o['locked']->id}/extras", ['rows' => [$o['employee']->id => ['extra_hours' => '50', 'recovery' => '5000', 'recovery_reason' => 'x']]]),
            'mark their salary paid' => fn () => $this->post('/salary-payments', ['agency' => $o['agency']->id, 'month' => '2026-09', 'paid_on' => '2026-10-05', 'mode' => 'neft', 'neft_reference' => 'HACK', 'projects' => [$o['project']->id]]),
            'mark their project paid under my company' => fn () => $this->post('/salary-payments', ['agency' => $this->mine['agency']->id, 'month' => '2026-09', 'paid_on' => '2026-10-05', 'mode' => 'neft', 'neft_reference' => 'HACK', 'projects' => [$o['project']->id]]),
            'reopen their salary month' => fn () => $this->post("/salary-payments/{$o['salary']->id}/reopen", ['reason' => 'not mine to reopen']),
            'add a line to their direct bill' => fn () => $this->post("/invoices/{$o['direct']->id}/extra-lines", ['description' => 'Hacked', 'quantity' => '1', 'rate' => '99999']),
            'remove a line from their direct bill' => fn () => $this->delete("/invoices/{$o['direct']->id}/extra-lines/{$o['extraLine']->id}"),
            'remove their line via my direct bill' => fn () => $this->delete("/invoices/{$this->mine['direct']->id}/extra-lines/{$o['extraLine']->id}"),
            'change their direct bill details' => fn () => $this->put("/invoices/{$o['direct']->id}/bill-details", ['invoice_date' => '2026-12-01', 'period_from' => '2026-07-01', 'period_to' => '2026-07-31', 'ref_no' => 'HACK']),
            'undo submit of their tax invoice' => fn () => $this->post("/tax-invoices/{$o['tax']->id}/undo-submit", ['reason' => 'x', 'confirm' => 'UNDO']),
            'upload signed copy to their bill' => fn () => $this->post("/invoices/{$o['invoice']->id}/signed", ['signed' => $pdf()]),
            'upload signed copy to their tax invoice' => fn () => $this->post("/tax-invoices/{$o['tax']->id}/signed", ['signed' => $pdf()]),
            'e-mail their bill' => fn () => $this->post("/invoices/{$o['invoice']->id}/email", ['to' => 'x@y.in', 'subject' => 's', 'message' => 'm']),
            'e-mail their tax invoice' => fn () => $this->post("/tax-invoices/{$o['tax']->id}/email", ['to' => 'x@y.in', 'subject' => 's', 'message' => 'm']),
            'read a contract PDF into their work order' => fn () => $this->post("/contracts/{$o['contract']->id}/import", ['contract_pdf' => $pdf()]),
            'save imported posts into their work order' => fn () => $this->post("/contracts/{$o['contract']->id}/import/save", ['project_id' => $o['project']->id, 'posts' => [['add' => 1, 'designation' => 'X', 'sanctioned_qty' => 1, 'rate' => 1]]]),
            'upload a monthly paper to their work order' => fn () => $this->post("/contracts/{$o['contract']->id}/papers", ['month' => '2026-09', 'kind' => 'logbook', 'paper' => [$pdf()]]),
            'remove their monthly paper' => fn () => $this->delete("/papers/{$o['paper']->id}"),
            'send their attendance for approval' => fn () => $this->post("/attendance/{$o['locked']->id}/send-for-approval"),
            'send their sub-bill for approval' => fn () => $this->post("/invoices/{$o['invoice']->id}/send-for-approval"),
            'send their tax invoice for approval' => fn () => $this->post("/tax-invoices/{$o['tax']->id}/send-for-approval"),
            'send their salary payout for approval' => fn () => $this->post('/bank-letters/send-for-approval', ['agency' => $o['agency']->id, 'month' => '2026-10']),
            'send their employee for approval' => fn () => $this->post("/employees/{$o['employee']->id}/send-for-approval"),
            'approve their pending item' => fn () => $this->post("/approvals/{$o['approval']->id}/approve"),
            'return their pending item' => fn () => $this->post("/approvals/{$o['approval']->id}/return", ['reason' => 'not mine to return']),
            'pull back their pending item' => fn () => $this->post("/approvals/{$o['approval']->id}/pull-back", ['remarks' => 'not mine to pull back']),
            'upload signed bank letter for their agency' => fn () => $this->post('/bank-letters/signed', ['agency' => $o['agency']->id, 'month' => '2026-09', 'signed' => $pdf()]),
            'delete their bill' => fn () => $this->delete("/invoices/{$o['invoice']->id}"),
            'make a tax invoice from their bill' => fn () => $this->post('/tax-invoices', ['gem_contract_id' => $o['contract']->id, 'month' => '2026-09', 'sub_bills' => [$o['invoice']->id], 'invoice_date' => '2026-10-05']),
            'tax invoice of their bill under my work order' => fn () => $this->post('/tax-invoices', ['month' => '2026-09', 'sub_bills' => [$o['invoice']->id], 'invoice_date' => '2026-10-05']),
            'change their tax invoice status' => fn () => $this->post("/tax-invoices/{$o['tax']->id}/status", ['status' => 'submitted']),
            'recalculate their tax invoice' => fn () => $this->post("/tax-invoices/{$o['tax']->id}/recalculate"),
            'delete their tax invoice' => fn () => $this->delete("/tax-invoices/{$o['tax']->id}"),
            'add a PI In-charge under their agency' => fn () => $this->post('/incharges', ['agency_id' => $o['agency']->id, 'name' => 'X', 'status' => 'active']),
            'edit their PI In-charge' => fn () => $this->put("/incharges/{$o['incharge']->id}", ['agency_id' => $o['agency']->id, 'name' => 'Hacked', 'status' => 'active']),
            'allot their project to my new PI' => fn () => $this->post('/incharges', ['name' => 'Mine', 'status' => 'active', 'projects' => [$o['project']->id]]),
            'set their PI on my project' => fn () => $this->put("/projects/{$this->mine['project']->id}", ['name' => 'Mine', 'code' => 'MINE', 'project_incharge_id' => $o['incharge']->id]),
            'add a login for their agency' => fn () => $this->post('/users', ['name' => 'X', 'email' => 'x@example.com', 'role' => 'supervisor', 'active' => '1', 'password' => 'Temp1234', 'agency_id' => $o['agency']->id]),
            'add a PI for their project' => fn () => $this->post('/users', ['name' => 'Y', 'email' => 'y@example.com', 'role' => 'pi', 'active' => '1', 'password' => 'Temp1234', 'projects' => [$o['project']->id]]),
            'add projects to their work order' => fn () => $this->post("/contracts/{$o['contract']->id}/setup", ['setup' => [['code' => 'HACK', 'name' => 'Hacked']]]),
            'move their project' => fn () => $this->post("/projects/{$o['project']->id}/move", ['gem_contract_id' => $o['contract']->id]),
            'merge their clients' => fn () => $this->post('/clients/merge', ['agency_id' => $o['agency']->id, 'target_id' => $o['client']->id, 'name' => 'Hacked', 'confirm' => 'MERGE']),
            'switch to their company' => fn () => $this->post('/choose-company', ['agency' => (string) $o['agency']->id]),
            'enter a payment for their work order' => fn () => $this->post('/payments', ['gem_contract_id' => $o['contract']->id, 'mode' => 'neft', 'utr_no' => 'X1', 'credit_date' => '2026-10-21', 'amount' => '10', 'lines' => [$o['invoice']->id => ['pick' => 1, 'received' => '10']]]),
            'pay their bill under my work order' => fn () => $this->post('/payments', ['gem_contract_id' => $this->mine['contract']->id, 'mode' => 'neft', 'utr_no' => 'X2', 'credit_date' => '2026-10-21', 'amount' => '10', 'lines' => [$o['invoice']->id => ['pick' => 1, 'received' => '10']]]),
            'pull back their payment' => fn () => $this->post("/payments/{$o['payment']->id}/pull-back", ['remarks' => 'not mine to pull back']),
            'change their payment' => fn () => $this->put("/payments/{$o['payment']->id}", ['mode' => 'neft', 'utr_no' => 'HACK', 'credit_date' => '2026-10-21', 'amount' => '100', 'lines' => [$o['invoice']->id => ['pick' => 1, 'received' => '100']]]),
            'approve their payment' => fn () => $this->post("/payments/{$o['payment']->id}/approve"),
            'return their payment' => fn () => $this->post("/payments/{$o['payment']->id}/return", ['note' => 'not mine']),
            'tick TDS on their payment' => fn () => $this->post("/payments/{$o['payment']->id}/checks", ['form16a' => [1, 2], 'gstr7a' => [1, 2]]),
            'delete their payment' => fn () => $this->delete("/payments/{$o['payment']->id}"),
            'add a client login for their client' => fn () => $this->post('/client-logins', ['name' => 'AO', 'email' => 'ao-hack@example.com', 'clients' => [$o['client']->id], 'password' => 'Temp1234', 'active' => '1']),
            'edit their client login' => fn () => $this->put("/client-logins/{$o['viewer']->id}", ['name' => 'Hacked', 'email' => $o['viewer']->email, 'clients' => [$this->mine['client']->id], 'active' => '0', 'password' => 'Hacked123']),
            'turn their admin into a client login' => fn () => $this->put("/client-logins/{$o['admin']->id}", ['name' => 'Hacked', 'email' => $o['admin']->email, 'clients' => [$this->mine['client']->id], 'active' => '1']),
            'edit their admin login' => fn () => $this->put("/users/{$o['admin']->id}", ['name' => 'Hacked', 'email' => $o['admin']->email, 'role' => 'admin', 'active' => '0']),
        ];
    }

    public function test_neither_agency_can_write_the_others_data(): void
    {
        $zps = $this->agency('ZPS', 'M/S Z Plus Surakhya Seva');
        $swh = $this->agency('SWH', 'SWACHHA');
        $results = [];

        foreach ([[$zps, $swh, 'Z Plus → SWACHHA'], [$swh, $zps, 'SWACHHA → Z Plus']] as [$me, $other, $direction]) {
            $this->mine = $me;
            foreach (['admin', 'accounts'] as $login) foreach ($this->attacks($other) as $what => $attack) {
                $this->actingAs($me[$login]);
                $what = $login === 'admin' ? $what : "{$what} (maker)";
                $before = $this->fingerprint();
                $status = $attack()->getStatusCode();
                $changed = $before !== $this->fingerprint();
                $results[] = sprintf('%-18s %-38s HTTP %d %s', $direction, $what, $status, $changed ? 'DATA CHANGED' : 'no change');
                $this->assertFalse($changed, "{$direction}: \"{$what}\" changed data (HTTP {$status})");
                $this->assertContains($status, [302, 403, 404, 422], "{$direction}: \"{$what}\" returned HTTP {$status}");
            }
            // Their PI cannot touch the other agency's attendance either.
            $this->actingAs($me['pi']);
            $before = $this->fingerprint();
            $this->put("/pi/attendance/{$other['open']->id}", ['codes' => []])->assertNotFound();
            $this->post("/pi/attendance/{$other['open']->id}/submit")->assertNotFound();
            $this->post("/pi/projects/{$other['project']->id}/months", ['month' => '2026-11'])->assertNotFound();
            $this->assertSame($before, $this->fingerprint());
        }
        fwrite(STDERR, "\n".implode("\n", $results)."\n");

        // The same actions on their own data still work (sanity check that the test is not trivially passing).
        $this->actingAs($zps['admin'])->put("/projects/{$zps['project']->id}", ['name' => 'Renamed', 'code' => 'PZPS'])->assertSessionHasNoErrors();
        $this->assertSame('Renamed', $zps['project']->fresh()->name);
        $this->post('/clients', ['name' => 'Own client', 'short_code' => 'OWN', 'state_code' => '21', 'payment_term_days' => 30, 'status' => 'active'])->assertSessionHasNoErrors();
        $this->assertSame($zps['agency']->id, Client::query()->where('short_code', 'OWN')->value('agency_id'));
    }

    /** New pages with staff and bank data: the other agency's records are "not found". */
    public function test_neither_agency_can_read_the_others_staff_payments_or_bank_letter(): void
    {
        $zps = $this->agency('ZPS', 'M/S Z Plus Surakhya Seva');
        $swh = $this->agency('SWH', 'SWACHHA');
        $this->actingAs($zps['admin']);
        $this->get("/attendance/{$swh['locked']->id}/bank-letter")->assertNotFound();
        $this->get('/staff?employee='.$swh['employee']->id)->assertOk()->assertDontSee('Staff SWH')->assertDontSee('Dr. SWH');
        $this->get('/incharges')->assertOk()->assertDontSee('Dr. SWH')->assertSee('Dr. ZPS');
        $this->get("/incharges/{$swh['incharge']->id}/edit")->assertNotFound();
        $this->get("/contracts/{$swh['contract']->id}")->assertNotFound();
        $this->get("/papers/{$swh['paper']->id}")->assertNotFound();
        $this->get('/approvals')->assertOk()->assertDontSee('Sub-bill SWH');
        $this->get("/contracts/{$swh['contract']->id}/bill-pack?month=2026-09")->assertNotFound();
        $this->get("/contracts/{$swh['contract']->id}/import")->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee($swh['contract']->contract_no);
        $this->get("/payments/{$swh['payment']->id}")->assertNotFound();
        $this->get("/payments/{$swh['payment']->id}/advice")->assertNotFound();
        $this->get("/salary-payments/{$swh['salary']->id}/proof")->assertNotFound();
        $this->get('/wage-register/slips?agency='.$swh['agency']->id.'&month=2026-06')->assertDontSee('NEFTSWH');
        $this->get('/payments?tab=receipts')->assertOk()->assertDontSee('UTRSWH')->assertSee('UTRZPS');
        $this->get('/payments')->assertOk()->assertDontSee('UTRSWH')->assertDontSee($swh['invoice']->invoice_no);   // work order-wise tab (owner, 10 Dec 2026)
        $this->get('/payments?tab=workorder&contract='.$swh['contract']->id)->assertNotFound();
        $this->get("/attendance/{$zps['locked']->id}/bank-letter")->assertOk()->assertHeader('content-type', 'application/pdf');
    }
}
