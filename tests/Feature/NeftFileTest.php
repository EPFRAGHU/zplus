<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** NEFT intimation file for the bank's bulk upload, in the owner's sheet layout (owner, 26 Nov 2026). Made-up data only. */
class NeftFileTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Agency $agency;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->owner = $this->makeDeveloper(User::factory()->create(['role' => 'admin']));
        $this->agency = Agency::query()->where('code', 'ZPS')->firstOrFail();
        $this->agency->update(['bank_corp_id' => '123456', 'bank_corp_name' => 'zpss', 'bank_account_no' => '10000000001', 'bank_address_code' => 'bbsr']);
        $staff = Employee::query()->where('agency_id', $this->agency->id)->whereNotNull('post_id')->orderBy('emp_code')->get();
        $this->assertGreaterThanOrEqual(2, $staff->count());
        Employee::query()->where('agency_id', $this->agency->id)->update(['account_number' => null, 'ifsc' => null]);
        $staff[0]->forceFill(['account_holder' => 'Test  Person One', 'account_number' => '20000000001', 'ifsc' => 'SBIN0000001', 'bank_name' => 'SBI'])->save();
        $staff[1]->forceFill(['account_holder' => 'Test Person Two', 'account_number' => '012345678901234567', 'ifsc' => 'cnrb0000002', 'bank_name' => 'Canara'])->save();
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();   // locks the month, payout approved "(demo)"
    }

    public function test_excel_has_the_owners_columns_and_one_row_per_paid_employee(): void
    {
        $q = ['agency' => $this->agency->id, 'month' => '2026-10'];
        $this->actingAs($this->owner)->get(route('bank-letters.index', $q))->assertOk()
            ->assertSee('NEFT file (Excel)')->assertSee('NEFT file (PDF)')->assertSee(route('bank-letters.neft-excel'));

        $response = $this->get(route('bank-letters.neft-excel', $q))->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $ws = IOFactory::load($response->getFile()->getPathname())->getActiveSheet();
        $this->assertSame('Sheet1', $ws->getTitle());
        $this->assertSame(['sn', 'corp id', 'corp name', 'corp acct no', 'product code', 'benf name', 'benf acct no', 'amount', 'ifsc', 'remarks', 'CURRENCY', 'ADDRESS'],
            $ws->rangeToArray('A1:L1')[0]);
        $this->assertTrue($ws->getStyle('A1')->getFont()->getBold());

        $letter = app(\App\Services\Payroll\BankLetter::class);
        $data = $letter->build($this->agency, \Carbon\CarbonImmutable::parse('2026-10-01'), $letter->sheets($this->agency, \Carbon\CarbonImmutable::parse('2026-10-01'))[0]);
        $this->assertSame(2, $data['sbi']->count() + $data['neft']->count(), 'only staff with bank details');

        // NEFT accounts only (owner, 4 Dec 2026): the SBI account is not in the file, it is paid through the letter.
        $this->assertSame([1, 123456, 'ZPSS', 10000000001, 'NEFT', 'TEST PERSON TWO'], array_slice($ws->rangeToArray('A2:L2', null, false, false)[0], 0, 6));
        $this->assertSame('012345678901234567', $ws->getCell('G2')->getValue(), 'an 18-digit account with a leading zero stays exact as text');
        $this->assertSame('CNRB0000002', $ws->getCell('I2')->getValue());
        $this->assertSame(['SAL OCT 2026', 'INR', 'BBSR'], [$ws->getCell('J2')->getValue(), $ws->getCell('K2')->getValue(), $ws->getCell('L2')->getValue()]);
        $this->assertSame((int) round($data['neft']->first()['net'] / 100), $ws->getCell('H2')->getValue(), 'whole rupees as on the payout sheet');
        $this->assertNull($ws->getCell('A3')->getValue(), 'no SBI (DCR) row');
        $this->assertSame(['Total', (int) round($data['neft']->first()['net'] / 100)], [$ws->getCell('G3')->getValue(), $ws->getCell('H3')->getValue()], 'total under amount (owner, 7 Dec 2026)');
        $this->assertTrue($ws->getStyle('H3')->getFont()->getBold());
        $this->assertStringNotContainsString('TEST PERSON ONE', json_encode($ws->toArray()));

        $pdf = $this->get(route('bank-letters.neft-pdf', $q))->assertOk()->assertHeader('content-type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);
        $html = view('pdf.neft-file', ['rows' => app(\App\Services\Payroll\NeftFile::class)->rows($data), 'agency' => $this->agency, 'month' => $data['month'], 'reference' => $data['reference']])->render();
        foreach (['corp acct no', 'TEST PERSON TWO', 'CNRB0000002', 'SAL OCT 2026', '1 transfers', 'NEFT only', '<b>Total</b>'] as $t) {
            $this->assertStringContainsString($t, $html);
        }
    }

    public function test_agency_codes_are_entered_on_the_agency_and_checked(): void
    {
        $this->actingAs($this->owner)->get(route('agencies.edit', $this->agency))->assertOk()->assertSee('Bank salary upload (NEFT file)');
        $this->put(route('agencies.update', $this->agency), ['name' => $this->agency->name, 'code' => 'ZPS', 'bank_corp_id' => '12 34;=cmd'])->assertSessionHasErrors('bank_corp_id');
        $this->agency->update(['bank_corp_id' => null]);
        $this->get(route('bank-letters.index', ['agency' => $this->agency->id, 'month' => '2026-10']))->assertSee('The NEFT file needs the agency');
    }

    public function test_same_rules_as_the_bank_letter(): void
    {
        config(['approvals.types' => ['attendance' => true, 'sub_bill' => true, 'tax_invoice' => true, 'payout' => true]]);   // the old rules, switched off for live use on 3 Dec 2026
        $q = ['agency' => $this->agency->id, 'month' => '2026-10'];
        $swh = Agency::query()->where('code', 'SWH')->firstOrFail();
        $this->actingAs(User::factory()->create(['role' => 'supervisor', 'agency_id' => $this->agency->id]))->get(route('bank-letters.neft-excel', $q))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'accounts', 'agency_id' => $swh->id]));
        $this->get(route('bank-letters.neft-excel', $q))->assertSessionHasErrors('agency');
        $this->get(route('bank-letters.neft-pdf', $q))->assertSessionHasErrors('agency');
        // Not approved yet: refused like the bank letter.
        \App\Models\Approval::query()->withoutGlobalScopes()->where('type', 'payout')->delete();
        $this->actingAs(User::factory()->create(['role' => 'accounts', 'agency_id' => $this->agency->id]))->get(route('bank-letters.neft-excel', $q))->assertForbidden();
    }

    /** Owner, 3 Dec 2026: SBI staff are entered with the account number only (no IFSC); they were listed as "bank details missing". */
    public function test_sbi_accounts_without_ifsc_are_paid_by_direct_credit(): void
    {
        $B = \App\Services\Payroll\BankLetter::class;
        $e = fn (array $a) => new Employee($a);
        $this->assertTrue($B::canPay($e(['account_number' => '30000000001', 'ifsc' => null, 'bank_name' => 'STATE BANK OF INDIA'])));
        $this->assertTrue($B::isSbi($e(['account_number' => '30000000001', 'bank_name' => 'State Bank of India, Raj Bhawan'])));
        $this->assertTrue($B::isSbi($e(['account_number' => '30000000001', 'bank_name' => 'SBI'])));
        $this->assertTrue($B::isSbi($e(['account_number' => '30000000001', 'bank_name' => null])), 'bank left blank: the agencies\' SBI');
        $this->assertFalse($B::canPay($e(['account_number' => '30000000001', 'ifsc' => null, 'bank_name' => 'Canara Bank'])), 'another bank needs its IFSC');
        $this->assertFalse($B::isSbi($e(['account_number' => '30000000001', 'ifsc' => 'CNRB0000002', 'bank_name' => 'SBI'])), 'the IFSC decides when given');
        $this->assertFalse($B::canPay($e(['account_number' => null, 'bank_name' => 'SBI'])));

        // In the bank letter: SBI account without IFSC = SBI list; Canara without IFSC = still missing. Neither is in the NEFT file.
        $staff = Employee::query()->where('agency_id', $this->agency->id)->whereNotNull('post_id')->orderBy('emp_code')->get();
        $staff[0]->forceFill(['ifsc' => null, 'bank_name' => 'STATE BANK OF INDIA'])->save();
        $staff[1]->forceFill(['ifsc' => null, 'bank_name' => 'Canara Bank'])->save();
        $letter = app($B);
        $data = $letter->build($this->agency, \Carbon\CarbonImmutable::parse('2026-10-01'), $letter->sheets($this->agency, \Carbon\CarbonImmutable::parse('2026-10-01'))[0]);
        $this->assertSame([$staff[0]->id], $data['sbi']->map(fn ($l) => $l['employee']->id)->all());
        $this->assertTrue($data['missing']->contains(fn ($l) => $l['employee']->id === $staff[1]->id));
        $rows = app(\App\Services\Payroll\NeftFile::class)->rows($data);
        $this->assertSame([], $rows, 'SBI accounts are paid through the letter, not the NEFT file (owner, 4 Dec 2026)');
        $this->assertTrue($staff[0]->fresh()->bankComplete());
        $this->assertFalse($staff[1]->fresh()->bankComplete());
    }
    public function test_sbin0rr_grameen_ifsc_goes_by_neft_and_sbi_list_comes_first(): void
    {
        $staff = Employee::query()->where('agency_id', $this->agency->id)->whereNotNull('account_number')->orderBy('emp_code')->get();
        // SBIN0RR…: a Grameen bank sponsored by SBI, not SBI (owner, 4 Dec 2026).
        $staff[1]->forceFill(['ifsc' => 'SBIN0RRVCGB', 'bank_name' => 'Utkal Grameen Bank'])->save();
        $this->assertFalse(\App\Services\Payroll\BankLetter::isSbi($staff[1]->fresh()));
        $this->assertTrue(\App\Services\Payroll\BankLetter::isSbi($staff[0]->fresh()));

        $q = ['agency' => $this->agency->id, 'month' => '2026-10'];
        $this->actingAs($this->owner)->get(route('bank-letters.index', $q))->assertOk()
            ->assertSeeInOrder(['A. SBI accounts (1)', $staff[0]->emp_code, 'B. Other banks by NEFT (1)', $staff[1]->emp_code, 'Grameen']);
        $ws = IOFactory::load($this->get(route('bank-letters.neft-excel', $q))->getFile()->getPathname())->getActiveSheet();
        $this->assertSame('NEFT', $ws->getCell('E2')->getValue());
        $this->assertSame('SBIN0RRVCGB', $ws->getCell('I2')->getValue());
        $this->assertNull($ws->getCell('A3')->getValue(), 'the SBI account is not in the NEFT file');
    }

    public function test_pay_by_neft_button_moves_an_sbin_account_to_the_neft_file(): void
    {
        $sbi = Employee::query()->where('agency_id', $this->agency->id)->where('ifsc', 'SBIN0000001')->firstOrFail();
        $q = ['agency' => $this->agency->id, 'month' => '2026-10'];
        $this->actingAs($this->owner)->get(route('bank-letters.index', $q))->assertSee('Pay by NEFT</button>', false)
            ->assertSee(route('employees.pay-by-neft', $sbi));

        // Owner approval on: held like any bank change.
        $this->from(route('bank-letters.index', $q))->patch(route('employees.pay-by-neft', $sbi), ['pay_by_neft' => '1'])
            ->assertRedirect()->assertSessionHas('status', fn ($m) => str_contains($m, 'sent to the owner for approval'));
        $this->assertFalse($sbi->fresh()->pay_by_neft);
        $this->assertDatabaseHas('approvals', ['type' => 'employee_change', 'employee_id' => $sbi->id, 'status' => 'pending']);

        // Without approvals it applies at once and the account moves to NEFT with its IFSC.
        \App\Models\Approval::query()->where('employee_id', $sbi->id)->delete();
        config(['approvals.staff' => false]);
        $this->patch(route('employees.pay-by-neft', $sbi), ['pay_by_neft' => '1'])->assertSessionHas('status', fn ($m) => str_contains($m, 'now paid by NEFT'));
        $this->assertTrue($sbi->fresh()->pay_by_neft);
        $this->assertFalse(\App\Services\Payroll\BankLetter::isSbi($sbi->fresh()));
        $this->get(route('bank-letters.index', $q))->assertSee('B. Other banks by NEFT (2)')->assertDontSee('A. SBI accounts');

        $this->actingAs(User::factory()->create(['role' => 'supervisor']))->patch(route('employees.pay-by-neft', $sbi), ['pay_by_neft' => '0'])->assertForbidden();
    }

    public function test_bank_details_missing_card_counts_and_lists_the_same_staff(): void
    {
        $all = Employee::query()->where('agency_id', $this->agency->id)->orderBy('emp_code')->get();
        // SBI with account number only is complete (v2.70.5); another bank without IFSC is not.
        $all[0]->forceFill(['ifsc' => null, 'bank_name' => 'State Bank of India'])->save();
        $all[1]->forceFill(['ifsc' => null, 'bank_name' => 'Canara Bank'])->save();
        $missing = Employee::query()->get()->reject->bankComplete();
        $this->assertTrue($missing->contains('id', $all[1]->id));
        $this->assertFalse($missing->contains('id', $all[0]->id));

        $page = $this->actingAs($this->owner)->get('/employees')->assertOk()
            ->assertSee('<div class="l">Bank details missing</div><div class="v">'.$missing->count().'</div>', false)
            ->assertSee('bank=problem');
        $list = $this->get('/employees?bank=problem')->assertOk()
            ->assertSee('<div class="l">Bank details missing</div><div class="v">'.$missing->count().'</div>', false)
            ->assertSee($all[1]->name)->assertDontSee('>'.$all[0]->name.'<', false);
    }
    public function test_bank_change_waiting_for_approval_is_highlighted_until_approved(): void
    {
        $e = Employee::query()->where('agency_id', $this->agency->id)->where('ifsc', 'cnrb0000002')->orWhere('ifsc', 'CNRB0000002')->firstOrFail();
        $q = ['agency' => $this->agency->id, 'month' => '2026-10'];
        $this->actingAs($this->owner)->get(route('bank-letters.index', $q))->assertDontSee('Bank change waiting for approval');

        // IFSC changed: held for the owner, old IFSC still used, highlighted on the letter page and the employee's bank section.
        $held = app(\App\Services\Approvals\StaffChanges::class)->update($e, ['ifsc' => 'UTIB0000003'], User::factory()->create(['role' => 'accounts']));
        $this->assertSame(['IFSC'], $held);
        $this->assertSame('CNRB0000002', strtoupper($e->fresh()->ifsc));
        $this->get(route('bank-letters.index', $q))->assertSee('Bank change waiting for approval')->assertSee('IFSC: cnrb0000002 → UTIB0000003')
            ->assertSee('class="mono bank-pending"', false);
        $this->get(route('employees.edit', $e))->assertSee('bank-pending-card', false)->assertSee('IFSC: cnrb0000002 → UTIB0000003');
        $this->get(route('employees.show', $e))->assertSee('Bank change waiting for approval');

        // Approved: applied and back to normal.
        $a = \App\Models\Approval::query()->where('employee_id', $e->id)->where('status', 'pending')->firstOrFail();
        app(\App\Services\Approvals\StaffChanges::class)->apply($a);
        $a->update(['status' => 'approved']);
        $this->get(route('bank-letters.index', $q))->assertDontSee('Bank change waiting for approval')->assertSee('UTIB0000003');
        $this->get(route('employees.edit', $e))->assertDontSee('bank-pending-card', false);

        // An IFSC removed shows as "(removed)".
        app(\App\Services\Approvals\StaffChanges::class)->update($e->fresh(), ['ifsc' => null], User::factory()->create(['role' => 'accounts']));
        $this->get(route('employees.show', $e))->assertSee('IFSC: UTIB0000003 → (removed)');
    }
    public function test_dcr_file_has_the_sbi_accounts_in_the_owners_layout(): void
    {
        $q = ['agency' => $this->agency->id, 'month' => '2026-10'];
        $this->actingAs($this->owner)->get(route('bank-letters.index', $q))->assertSee('DCR file (Excel)')->assertSee(route('bank-letters.dcr-excel'));
        $response = $this->get(route('bank-letters.dcr-excel', $q))->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $ws = IOFactory::load($response->getFile()->getPathname())->getActiveSheet();
        $this->assertSame('DCR', $ws->getTitle());
        $this->assertSame(['sn', 'corp acct no', 'product code', 'benf name', 'benf acct no', 'Amount', 'remarks'], $ws->rangeToArray('A1:G1')[0]);

        $letter = app(\App\Services\Payroll\BankLetter::class);
        $data = $letter->build($this->agency, \Carbon\CarbonImmutable::parse('2026-10-01'), $letter->sheets($this->agency, \Carbon\CarbonImmutable::parse('2026-10-01'))[0]);
        $net = (int) round($data['sbi']->first()['net'] / 100);
        // Only the SBI account (Test Person One); the Canara account is in the NEFT file.
        $this->assertSame([1, '10000000001', 'DCR', 'Test Person One', '20000000001', $net, 'SAL OCT 2026'], $ws->rangeToArray('A2:G2', null, false, false)[0]);
        $this->assertSame(DataType::TYPE_STRING, $ws->getCell('E2')->getDataType(), 'account number kept exact as text');
        $this->assertSame($net, $ws->getCell('F3')->getValue(), 'total under Amount, as in the owner\'s sheet');
        $this->assertNull($ws->getCell('A3')->getValue());
        $this->assertStringNotContainsString('Test Person Two', json_encode($ws->toArray()));

        $this->actingAs(User::factory()->create(['role' => 'supervisor']))->get(route('bank-letters.dcr-excel', $q))->assertForbidden();
    }

    public function test_projects_are_chosen_in_a_pop_up_with_a_short_summary_line(): void
    {
        $q = ['agency' => $this->agency->id, 'month' => '2026-10'];
        $page = $this->actingAs($this->owner)->get(route('bank-letters.index', $q))->assertOk();
        $all = $page->viewData('all');
        $this->assertGreaterThanOrEqual(1, $all->count());
        $page->assertSee('all '.$all->count().' included')->assertSee('Choose projects')->assertSee('id="projectsModal"', false)
            ->assertSee('Tick all')->assertDontSee('projects included');

        // A project left out: the line says so and names its code.
        $keep = $all->skip(1)->pluck('project_id')->all();
        $this->get(route('bank-letters.index', $q + ['projects' => $keep ?: [0]]))->assertOk()
            ->assertSee(count($keep).' of '.$all->count().' projects included')
            ->assertSee('left out: '.$all->first()->project->code)
            ->assertViewHas('chosen', $keep);
    }

    /** Owner, 7 Dec 2026: work order / project / client filters like the other pages. */
    public function test_work_order_and_project_filters_narrow_the_letter_and_its_files(): void
    {
        $q = ['agency' => $this->agency->id, 'month' => '2026-10'];
        $page = $this->actingAs($this->owner)->get(route('bank-letters.index', $q))->assertOk()
            ->assertSee('id="f-contract"', false)->assertSee('id="f-project"', false)->assertSee('id="f-client"', false);
        $all = $page->viewData('all');
        $sheet = $all->first();
        $byProject = $this->get(route('bank-letters.index', $q + ['project' => $sheet->project_id]))->assertOk()
            ->assertSee('are in the letter and the files below')
            ->assertSee('name="projects[]" value="'.$sheet->project_id.'"', false);
        $this->assertSame([$sheet->project_id], $byProject->viewData('all')->pluck('project_id')->all());
        $this->assertSame([$sheet->project_id], $byProject->viewData('chosen'));
        $this->assertSame($sheet->entries->count(), $byProject->viewData('letter')['sbi']->count() + $byProject->viewData('letter')['neft']->count());

        $byContract = $this->get(route('bank-letters.index', $q + ['contract' => $sheet->project->gem_contract_id]))->assertOk();
        $this->assertTrue($byContract->viewData('all')->every(fn ($s) => $s->project->gem_contract_id === $sheet->project->gem_contract_id));

        // A work order not of this agency gives an empty list, never other staff.
        $this->get(route('bank-letters.index', $q + ['contract' => 999999]))->assertOk()->assertSee('for the chosen filter');
    }

    public function test_figure_boxes_filter_the_list_on_the_page(): void
    {
        $q = ['agency' => $this->agency->id, 'month' => '2026-10'];
        $this->actingAs($this->owner)->get(route('bank-letters.index', $q))->assertOk()
            ->assertSee('data-bl-show="all"', false)->assertSee('data-bl-show="sbi"', false)->assertSee('data-bl-show="neft"', false)
            ->assertSee('<tr data-part="sbi"><td class="mono">', false)->assertSee('<tr data-part="neft"><td class="mono">', false)
            ->assertSee('data-part="total"', false)
            ->assertDontSee('data-bl-show="missing"', false);   // nothing missing: that box is not clickable
    }
}
