<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\GemContract;
use App\Models\Invoice;
use App\Models\ProjectIncharge;
use App\Models\SalaryPayment;
use App\Models\SalaryPaymentProject;
use App\Models\TaxInvoice;
use App\Models\User;
use App\Support\Agency\AgencyContext;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Owner, 21 Dec 2026: Month / Client / Work order / Project on every list page, plus Project In-charge, Post, search
 * (bill no., UTR) and, on the Bank Letter, the salary batch (SBI DCR / NEFT).
 */
class CommonFiltersTest extends TestCase
{
    use RefreshDatabase;

    private GemContract $contract;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $first = GemContract::query()->firstOrFail();
        $person = Employee::query()->whereNotNull('post_id')->firstOrFail();
        $this->contract = GemContract::query()->create(['agency_id' => $first->agency_id, 'client_id' => $first->client_id, 'bid_no' => 'GEM/9', 'contract_no' => 'GEMC-000000000000009']);
        foreach (['AAA' => 'Night Guard', 'BBB' => 'Field Worker'] as $code => $designation) {
            $post = $this->contract->projects()->create(['name' => 'Project '.$code, 'code' => $code])->posts()->create(['designation' => $designation, 'sanctioned_qty' => 1, 'rate' => 20000]);
            Employee::query()->create(['emp_code' => 'ZP-9'.$code, 'name' => 'Worker '.$code, 'agency_id' => $person->agency_id, 'client_id' => $person->client_id, 'post_id' => $post->id, 'status' => 'active',
                'bank_account_no' => '1234567890'.strlen($code), 'ifsc' => 'SBIN0000001', 'bank_name' => 'SBI']);
        }
        $this->admin = User::factory()->create(['role' => 'admin', 'is_super_admin' => true]);
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
    }

    private function project(string $code)
    {
        return $this->contract->projects()->where('code', $code)->firstOrFail();
    }

    public function test_sub_bills_by_project_incharge_post_and_bill_number(): void
    {
        $pi = ProjectIncharge::query()->create(['agency_id' => $this->contract->agency_id, 'name' => 'Dr. Filter PI', 'status' => 'active']);
        $this->project('AAA')->update(['project_incharge_id' => $pi->id]);
        [$a, $b] = [Invoice::query()->where('project_id', $this->project('AAA')->id)->firstOrFail(), Invoice::query()->where('project_id', $this->project('BBB')->id)->firstOrFail()];
        $this->actingAs($this->admin);

        $this->get(route('invoices.index', ['month' => '2026-10', 'pi' => $pi->id]))->assertOk()->assertSee($a->invoice_no)->assertDontSee($b->invoice_no)->assertSee('Dr. Filter PI');
        $this->get(route('invoices.index', ['month' => '2026-10', 'post' => 'night guard']))->assertOk()->assertSee($a->invoice_no)->assertDontSee($b->invoice_no);
        $this->get(route('invoices.index', ['month' => '2026-10', 'q' => '(BBB)']))->assertOk()->assertSee($b->invoice_no)->assertDontSee($a->invoice_no);
        // a PI with no project shows nothing, not everything
        $empty = ProjectIncharge::query()->create(['agency_id' => $this->contract->agency_id, 'name' => 'Dr. Nobody', 'status' => 'active']);
        $this->get(route('invoices.index', ['month' => '2026-10', 'pi' => $empty->id]))->assertOk()->assertDontSee($a->invoice_no)->assertDontSee($b->invoice_no);
        // attendance and employees follow the same filters
        $this->get(route('attendance.index', ['month' => '2026-10', 'post' => 'Night Guard']))->assertOk()->assertSee('data-project="Project AAA"', false)->assertDontSee('data-project="Project BBB"', false);
        $this->get(route('employees.index', ['pi' => $pi->id]))->assertOk()->assertSee('Worker AAA')->assertDontSee('Worker BBB');
        $this->get(route('staff.index', ['post' => 'Field Worker', 'month' => '2026-10']))->assertOk()->assertSee('Worker BBB')->assertDontSee('Worker AAA');
    }

    public function test_tax_invoices_by_work_order_and_number(): void
    {
        $this->actingAs($this->admin);
        $mine = TaxInvoice::query()->where('gem_contract_id', $this->contract->id)->firstOrFail();
        $other = TaxInvoice::query()->where('gem_contract_id', '!=', $this->contract->id)->firstOrFail();
        $this->get(route('tax-invoices.index', ['month' => '2026-10', 'contract' => $this->contract->id]))->assertOk()
            ->assertSee($mine->number)->assertDontSee('>'.$other->number.'<', false)->assertSee('<span>Work order</span>', false);
        $this->get(route('tax-invoices.index', ['month' => '2026-10', 'project' => $this->project('AAA')->id]))->assertOk()->assertSee($mine->number);
    }

    public function test_bank_letter_by_salary_batch(): void
    {
        $this->actingAs($this->admin);
        $agency = $this->contract->agency_id;
        $batch = AgencyContext::unscoped(fn () => SalaryPayment::query()->create(['agency_id' => $agency, 'month' => '2026-10-01', 'status' => 'paid', 'paid_on' => '2026-11-07',
            'mode' => 'dcr', 'sbi_reference' => 'DCR-7788', 'employees' => 1, 'total_paise' => 100]));
        AgencyContext::unscoped(fn () => SalaryPaymentProject::query()->create(['salary_payment_id' => $batch->id, 'agency_id' => $agency, 'project_id' => $this->project('AAA')->id, 'month' => '2026-10-01']));

        $this->get(route('bank-letters.index', ['agency' => $agency, 'month' => '2026-10']))->assertOk()->assertSee('Salary batch')->assertSee('DCR-7788')->assertSee('Worker AAA')->assertSee('Worker BBB');
        $this->get(route('bank-letters.index', ['agency' => $agency, 'month' => '2026-10', 'batch' => $batch->id]))->assertOk()->assertSee('Worker AAA')->assertDontSee('Worker BBB');
        // The same SBI batch number on a second entry (another project) - accepted, and one choice shows both (owner, 21 Dec 2026)
        $second = AgencyContext::unscoped(fn () => SalaryPayment::query()->create(['agency_id' => $agency, 'month' => '2026-10-01', 'status' => 'paid', 'paid_on' => '2026-11-07',
            'mode' => 'dcr', 'sbi_reference' => ' dcr-7788 ', 'employees' => 1, 'total_paise' => 100]));
        $mph = \App\Models\Project::query()->where('gem_contract_id', '!=', $this->contract->id)->whereHas('contract', fn ($q) => $q->where('agency_id', $agency))->firstOrFail();
        AgencyContext::unscoped(fn () => SalaryPaymentProject::query()->create(['salary_payment_id' => $second->id, 'agency_id' => $agency, 'project_id' => $mph->id, 'month' => '2026-10-01']));
        $this->get(route('bank-letters.index', ['agency' => $agency, 'month' => '2026-10']))->assertOk()->assertSee('SBI batch DCR-7788 · 2 entries', false);
        $both = $this->get(route('bank-letters.index', ['agency' => $agency, 'month' => '2026-10', 'batch' => 'ref:DCR-7788', 'client' => '', 'contract' => '']))->assertOk();
        $both->assertSee('Worker AAA')->assertDontSee('Worker BBB');
        $mphStaff = Employee::query()->whereHas('post', fn ($q) => $q->where('project_id', $mph->id))->where('status', 'active')->firstOrFail()->name;
        $both->assertSee($mphStaff);
        $this->get(route('bank-letters.index', ['agency' => $agency, 'month' => '2026-10', 'batch' => $batch->id, 'client' => '', 'contract' => '']))->assertOk()->assertDontSee($mphStaff);
        $this->get(route('staff.payments', ['from' => '2026-10', 'to' => '2026-10', 'batch' => 'ref:dcr-7788']))->assertOk()->assertSee('SBI batch DCR-7788', false)->assertSee('Worker AAA')->assertDontSee('Worker BBB');
        $this->get(route('bank-letters.index', ['agency' => $agency, 'month' => '2026-10', 'batch' => 'none']))->assertOk()->assertSee('Worker BBB')->assertDontSee('Worker AAA');
    }

    public function test_every_list_page_takes_the_common_filters(): void
    {
        $this->actingAs($this->admin);
        $f = ['client' => $this->contract->client_id, 'contract' => $this->contract->id, 'project' => $this->project('AAA')->id, 'pi' => '', 'post' => 'Night Guard'];
        foreach (['payments.index' => ['tab' => 'receipts', 'q' => 'UTR1'], 'month-tracker.index' => ['month' => '2026-10'], 'staff.payments' => ['from' => '2026-10', 'to' => '2026-10'],
            'incharges.index' => [], 'approvals.index' => [], 'replacements.index' => [], 'tax-invoices.index' => ['month' => '2026-10'],
            'statutory.show' => ['month' => '2026-10'], 'wage-register.show' => ['month' => '2026-10']] as $route => $extra) {
            $this->get(route($route, $f + $extra))->assertOk()->assertSee('<span>Project</span>', false);
        }
        foreach (['payments.index', 'month-tracker.index', 'workorder' => 'payments.index'] as $tab => $route) {
            $this->get(route($route, $f + (is_string($tab) ? ['tab' => $tab] : [])))->assertOk();
        }
        // Month Tracker narrows to the chosen project; Month-wise payments to the chosen client
        $this->get(route('month-tracker.index', ['month' => '2026-10', 'project' => $this->project('BBB')->id, 'client' => '', 'contract' => '']))->assertOk()->assertSee('BBB')->assertDontSee('>AAA<', false);
        $this->get(route('staff.payments', ['from' => '2026-10', 'to' => '2026-10', 'client' => $this->contract->client_id]))->assertOk()->assertSee('<span>Client</span>', false);
    }
}
