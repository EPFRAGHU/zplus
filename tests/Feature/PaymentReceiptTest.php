<?php

namespace Tests\Feature;

use App\Models\Agency;
use App\Models\Employee;
use App\Models\GemContract;
use App\Models\Invoice;
use App\Models\PaymentReceipt;
use App\Models\TaxInvoice;
use App\Models\User;
use App\Services\Payments\Receipts;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Payments received from the client: deductions per sub-bill, maker–checker, sub-bills turning Paid, registers (owner, 22 Nov 2026). */
class PaymentReceiptTest extends TestCase
{
    use RefreshDatabase;

    private User $accounts;

    private User $owner;

    private User $secondOwner;

    private GemContract $contract;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $first = GemContract::query()->firstOrFail();
        $person = Employee::query()->whereNotNull('post_id')->firstOrFail();
        $this->contract = GemContract::query()->create(['agency_id' => $first->agency_id, 'client_id' => $first->client_id, 'bid_no' => 'GEM/2', 'contract_no' => 'GEMC-000000000000002']);
        foreach (['AAA', 'BBB'] as $i => $code) {
            $post = $this->contract->projects()->create(['name' => 'Project '.$code, 'code' => $code])->posts()->create(['designation' => 'Field Worker', 'sanctioned_qty' => 1, 'rate' => 20000]);
            Employee::query()->create(['emp_code' => 'ZP-80'.$i, 'name' => 'Worker '.$code, 'agency_id' => $person->agency_id, 'client_id' => $person->client_id, 'post_id' => $post->id, 'status' => 'active']);
        }
        $this->owner = $this->makeDeveloper(User::factory()->create(['role' => 'admin', 'name' => 'Owner']));
        $this->secondOwner = User::factory()->create(['role' => 'admin', 'name' => 'Second owner']);
        $this->secondOwner->forceFill(['is_super_admin' => true])->save();
        $this->accounts = User::factory()->create(['role' => 'accounts', 'agency_id' => $first->agency_id, 'name' => 'Accounts ZPS']);
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
        Invoice::query()->update(['status' => 'submitted', 'invoice_date' => '2026-11-01']);   // sent to the client
        TaxInvoice::query()->update(['status' => 'submitted']);
    }

    private function bills()
    {
        return Invoice::query()->where('gem_contract_id', $this->contract->id)->orderBy('invoice_no')->get();
    }

    /** Form lines with the expected deductions, as the entry page fills them in. */
    private function lines(iterable $bills, array $override = []): array
    {
        $out = [];
        foreach ($bills as $b) {
            $out[$b->id] = ['pick' => 1] + array_merge(app(Receipts::class)->expected($b), $override);
        }

        return $out;
    }

    private function enter(array $lines, array $fields = []): \Illuminate\Testing\TestResponse
    {
        $amount = collect($lines)->sum(fn ($l) => (float) $l['received']);

        return $this->post(route('payments.store'), array_merge(['gem_contract_id' => $this->contract->id, 'mode' => 'neft', 'utr_no' => 'SBIN226001234567',
            'transfer_date' => '2026-11-20', 'credit_date' => '2026-11-21', 'bank_account' => 'SBI A/c ****1234', 'amount' => number_format($amount, 2, '.', ''), 'lines' => $lines], $fields));
    }

    public function test_expected_deductions_are_two_percent_tds_and_two_percent_gst_tds_on_the_value_before_gst(): void
    {
        $bill = $this->bills()->first();
        $e = app(Receipts::class)->expected($bill);
        $taxable = (float) $bill->taxable;
        $this->assertSame(number_format(round($taxable * 0.02), 2, '.', ''), $e['tds_it']);
        // GST TDS rounded once, equal to the TDS, split in halves (owner, 15 Dec 2026).
        $this->assertSame($e['tds_it'], number_format((float) $e['tds_cgst'] + (float) $e['tds_sgst'], 2, '.', ''));
        $this->assertEqualsWithDelta((float) $e['tds_cgst'], (float) $e['tds_sgst'], 0.001);
        $this->assertSame('0.00', $e['tds_igst']);
        $this->assertEqualsWithDelta((float) $bill->rounded_total - 2 * (float) $e['tds_it'], (float) $e['received'], 0.001);

        // The owner's two bills: before GST 49,566.10 → TDS 991, GST TDS 991 (495.50 + 495.50); 2,25,525.42 → 4,511 and 4,511.
        foreach ([['49566.10', '991.00', '495.50'], ['225525.42', '4511.00', '2255.50']] as [$before, $tds, $half]) {
            $bill->forceFill(['taxable' => $before, 'igst' => 0])->save();
            $x = app(Receipts::class)->expected($bill->fresh());
            $this->assertSame([$tds, $half, $half], [$x['tds_it'], $x['tds_cgst'], $x['tds_sgst']]);
        }
    }

    public function test_maker_enters_owner_approves_and_the_sub_bills_and_tax_invoice_turn_paid(): void
    {
        $bills = $this->bills();
        $this->actingAs($this->accounts)->get(route('payments.create', ['contract' => $this->contract->id]))->assertOk()
            ->assertSee($bills[0]->invoice_no)->assertSee($bills[1]->invoice_no)->assertSee('TDS 2%');
        $this->enter($this->lines($bills), ['advice' => UploadedFile::fake()->create('advice.pdf', 30, 'application/pdf')])->assertSessionHasNoErrors()->assertRedirect();
        $receipt = PaymentReceipt::query()->firstOrFail();
        $this->assertSame('pending', $receipt->status);
        $this->assertCount(2, $receipt->lines);
        $this->assertSame('submitted', $bills[0]->fresh()->status, 'nothing counts before approval');

        // Accounts cannot approve; the Super Admin can.
        $this->post(route('payments.approve', $receipt))->assertSessionHasErrors('receipt');
        $this->actingAs($this->owner)->get('/approvals')->assertSee('Payments received waiting for approval')->assertSee('SBIN226001234567');
        $this->post(route('payments.approve', $receipt))->assertSessionHasNoErrors();
        $this->assertSame('approved', $receipt->fresh()->status);
        foreach ($bills as $b) {
            $this->assertSame('paid', $b->fresh()->status);
            $this->assertSame('2026-11-21', $b->fresh()->paid_on->toDateString());
        }
        $tax = TaxInvoice::query()->where('gem_contract_id', $this->contract->id)->firstOrFail();
        $this->assertSame('paid', $tax->status);

        $this->get(route('payments.show', $receipt))->assertOk()->assertSee('Save TDS ticks')->assertSee('advice.pdf');
        $this->get(route('payments.advice', $receipt))->assertOk();
        $this->get(route('invoices.show', $bills[0]))->assertOk()->assertSee('Payments received')->assertSee('SBIN226001234567')->assertSee('Nothing due');
        $this->get(route('tax-invoices.show', $tax))->assertOk()->assertSee('SBIN226001234567');
        $this->get(route('payments.index', ['tab' => 'outstanding']))->assertOk()->assertDontSee($bills[0]->invoice_no);
        $this->get(route('payments.edit', $receipt))->assertRedirect(route('payments.show', $receipt));
    }

    /** Two NEFTs for one work order (owner, 7 Dec 2026): save the first and the form opens again with the rest ticked. */
    public function test_save_and_enter_next_neft_keeps_one_utr_per_payment(): void
    {
        $bills = $this->bills();
        $this->actingAs($this->accounts)->get(route('payments.create', ['contract' => $this->contract->id, 'bills' => [$bills[1]->id]]))
            ->assertOk()->assertSee('Save and enter next NEFT');
        $this->enter($this->lines([$bills[1]]), ['next' => 1, 'utr_no' => 'UTRMSG001'])->assertSessionHasNoErrors()
            ->assertRedirect(route('payments.create', ['contract' => $this->contract->id, 'bills' => [$bills[0]->id]]))
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'UTR UTRMSG001') && str_contains($m, 'next NEFT'));
        $this->enter($this->lines([$bills[0]]), ['utr_no' => 'UTRDBT002', 'transfer_date' => '2026-11-25', 'credit_date' => '2026-11-26'])
            ->assertSessionHasNoErrors()->assertRedirect();

        $receipts = PaymentReceipt::query()->with('lines')->orderBy('id')->get();
        $this->assertCount(2, $receipts);
        $this->assertSame(['UTRMSG001', 'UTRDBT002'], $receipts->pluck('utr_no')->all());
        $this->assertSame([$bills[1]->id], $receipts[0]->lines->pluck('invoice_id')->all());
        $this->assertSame([$bills[0]->id], $receipts[1]->lines->pluck('invoice_id')->all());
        $this->assertSame('2026-11-26', $receipts[1]->credit_date->toDateString());
    }

    /** Owner, 8 Dec 2026: which sub-bills are paid and which pending, client by client, month in a drop-down. */
    public function test_paid_and_pending_by_client_and_month(): void
    {
        [$paid, $open] = $this->bills()->all();
        $this->actingAs($this->accounts);
        $this->enter($this->lines([$paid]), ['utr_no' => 'PAIDUTR1'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('payments.approve', PaymentReceipt::query()->where('utr_no', 'PAIDUTR1')->firstOrFail()))->assertSessionHasNoErrors();
        $this->actingAs($this->accounts);
        $this->enter($this->lines([$open]), ['utr_no' => 'WAITUTR2'])->assertSessionHasNoErrors();   // entered, not yet approved

        $page = $this->get(route('payments.index', ['tab' => 'month', 'month' => '2026-10', 'client' => $this->contract->client_id]))->assertOk()
            ->assertSee('Paid / pending')->assertSee('<span>Bill month</span>', false)->assertSee('Oct 2026')->assertSee($paid->invoice_no)->assertSee($open->invoice_no)
            ->assertSee('Entered, waiting for approval')
            ->assertSee('Figures below are only')->assertSee('for Oct 2026 bills');   // the figure boxes say what they count (owner, 10 Dec 2026)
        $this->get(route('payments.index', ['tab' => 'month', 'month' => 'all', 'client' => '']))->assertOk()->assertDontSee('Figures below are only');   // "All clients" (the client chosen above is otherwise kept, owner 21 Dec 2026)
        $this->assertSame(1, substr_count($page->getContent(), 'badge text-bg-success">Paid<'));

        $report = app(\App\Services\Payments\PaymentReports::class)->monthStatus('2026-10', $this->contract->client_id, $this->contract->id);
        $this->assertSame(['paid', 'waiting'], $report['rows']->pluck('state')->all());
        $this->assertSame('0.00', $report['rows'][0]['due']);
        $this->assertSame(number_format((float) $open->rounded_total, 2, '.', ''), $report['total']['due']);

        // Another month: nothing. Outstanding and Receipts follow the month and client too.
        $this->get(route('payments.index', ['tab' => 'month', 'month' => '2026-09']))->assertOk()->assertDontSee($paid->invoice_no)->assertSee('No sub-bills sent to the client');
        $this->get(route('payments.index', ['tab' => 'outstanding', 'month' => '2026-09']))->assertOk()->assertDontSee($open->invoice_no);
        $this->get(route('payments.index', ['tab' => 'outstanding', 'month' => '2026-10']))->assertOk()->assertSee($open->invoice_no);
        $this->get(route('payments.export', ['tab' => 'month', 'format' => 'xlsx', 'month' => '2026-10']))->assertOk();
        $this->get(route('payments.export', ['tab' => 'month', 'format' => 'pdf', 'month' => '2026-10']))->assertOk();

        // Sub-bills and Tax invoices: "Not paid" tab.
        $this->get(route('invoices.index', ['month' => '2026-10', 'status' => 'unpaid']))->assertOk()->assertSee('Not paid (')->assertSee($open->invoice_no)->assertDontSee($paid->invoice_no);
        $this->get(route('tax-invoices.index', ['month' => '2026-10', 'status' => 'unpaid']))->assertOk()->assertSee('Not paid (')->assertSee('Paid / pending by client');

        // The other agency sees none of it.
        $other = Agency::query()->withoutGlobalScopes()->where('id', '!=', $this->contract->agency_id)->firstOrFail();
        $this->actingAs(User::factory()->create(['role' => 'accounts', 'agency_id' => $other->id]))
            ->get(route('payments.index', ['tab' => 'month', 'month' => '2026-10']))->assertOk()->assertDontSee($paid->invoice_no)->assertDontSee($open->invoice_no);
        $this->get(route('payments.index', ['tab' => 'month', 'client' => $this->contract->client_id]))->assertNotFound();
    }

    public function test_part_payment_leaves_the_rest_due_until_a_second_payment(): void
    {
        $bill = $this->bills()->first();
        $e = app(Receipts::class)->expected($bill);
        $half = number_format(floor((float) $e['received'] / 2), 2, '.', '');
        $this->actingAs($this->accounts);
        $this->enter([$bill->id => ['pick' => 1] + array_merge($e, ['received' => $half])])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('payments.approve', PaymentReceipt::query()->firstOrFail()))->assertSessionHasNoErrors();
        $this->assertSame('submitted', $bill->fresh()->status, 'part paid stays open');
        $this->get(route('payments.index', ['tab' => 'outstanding']))->assertOk()->assertSee($bill->invoice_no);

        // The second payment: the deductions were already taken, so only the rest is suggested.
        $rest = app(Receipts::class)->expected($bill->fresh());
        $this->assertSame('0.00', $rest['tds_it']);
        $this->assertEqualsWithDelta((float) $e['received'] - (float) $half, (float) $rest['received'], 0.001);
        $this->actingAs($this->accounts);
        $this->enter([$bill->id => ['pick' => 1] + $rest], ['utr_no' => 'SECOND1'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('payments.approve', PaymentReceipt::query()->where('utr_no', 'SECOND1')->firstOrFail()))->assertSessionHasNoErrors();
        $this->assertSame('paid', $bill->fresh()->status);
        $this->assertSame('submitted', TaxInvoice::query()->where('gem_contract_id', $this->contract->id)->value('status'), 'the other sub-bill of the tax invoice is unpaid');
    }

    /** Owner, 10 Dec 2026: one tab, work order by work order, sub-bills with their payments, paid and pending together. */
    public function test_work_order_wise_tab_shows_paid_and_pending_with_their_payments(): void
    {
        [$a, $b] = $this->bills()->all();
        $exp = app(Receipts::class)->expected($a);
        $this->actingAs($this->accounts);
        $this->enter($this->lines([$a]), ['utr_no' => 'UTRPAIDONE'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('payments.approve', PaymentReceipt::query()->firstOrFail()))->assertSessionHasNoErrors();
        $this->actingAs($this->accounts);
        $this->enter($this->lines([$b]), ['utr_no' => 'UTRWAITING'])->assertSessionHasNoErrors();

        // The default tab, for one work order: both sub-bills in one list, one paid, one entered and waiting.
        $res = $this->get(route('payments.index', ['tab' => 'workorder', 'contract' => $this->contract->id]))->assertOk()
            ->assertSee('Work order-wise')->assertSee($this->contract->contract_no)->assertSee($a->invoice_no)->assertSee($b->invoice_no)
            ->assertSee('UTRPAIDONE')->assertSee('UTRWAITING')->assertSee('(waiting)', false)->assertSee('Total '.$this->contract->contract_no);
        $data = app(\App\Services\Payments\PaymentReports::class)->workOrders(null, null, $this->contract->id);
        $this->assertCount(1, $data['groups']);
        $rows = $data['groups'][0]['rows']->keyBy(fn ($r) => $r['bill']->id);
        $this->assertSame('paid', $rows[$a->id]['state']);
        $this->assertSame('waiting', $rows[$b->id]['state']);
        $this->assertSame('0.00', $rows[$a->id]['due']);
        $this->assertSame(number_format((float) $b->rounded_total, 2, '.', ''), $rows[$b->id]['due'], 'waiting is not counted as received');
        $this->assertSame($exp['received'], $rows[$a->id]['received']);
        $this->assertSame($exp['tds_it'], $rows[$a->id]['tds']);

        $this->get(route('payments.export', ['tab' => 'workorder', 'format' => 'xlsx', 'contract' => $this->contract->id]))->assertOk();
        $this->get(route('payments.export', ['tab' => 'workorder', 'format' => 'pdf', 'contract' => $this->contract->id]))->assertOk();
    }

    /** Owner, 10 Dec 2026: the left menu opens Payments received as it was last left. */
    public function test_left_menu_reopens_the_last_tab_and_filters(): void
    {
        $this->actingAs($this->accounts);
        $this->get(route('dashboard'))->assertSee(e(route('payments.index', ['last' => 1])), false);
        $this->get(route('payments.index', ['last' => 1]))->assertRedirect(route('payments.index'));   // nothing chosen yet
        $this->get(route('payments.index', ['tab' => 'month', 'month' => '2026-10', 'contract' => $this->contract->id]))->assertOk();
        $this->get(route('payments.index', ['last' => 1]))->assertRedirect(route('payments.index', ['tab' => 'month', 'contract' => $this->contract->id, 'client' => $this->contract->client_id, 'month' => '2026-10']));   // the work order's client is remembered too
        // a plain link keeps the client only (owner, 21 Dec 2026: the client is kept in every module; 22 Dec 2026: the work order is not)
        $this->get(route('payments.index'))->assertOk();
        $this->get(route('payments.index', ['last' => 1]))->assertRedirect(route('payments.index', ['client' => $this->contract->client_id]));
        $this->get(route('payments.index', ['tab' => 'outstanding', 'client' => '']))->assertOk();   // "All clients"
        $this->get(route('payments.index', ['last' => 1]))->assertRedirect(route('payments.index', ['tab' => 'outstanding']));
    }

    /** Owner, 15 Dec 2026: client-wise dashboard - work orders, sub-bills, billed (due), received, deducted, pending. */
    public function test_client_wise_dashboard_totals_match_the_work_orders(): void
    {
        [$a, $b] = $this->bills()->all();
        $this->actingAs($this->accounts);
        $this->enter($this->lines([$a]), ['utr_no' => 'UTRCLIENT1'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('payments.approve', PaymentReceipt::query()->firstOrFail()))->assertSessionHasNoErrors();
        $this->actingAs($this->accounts);

        $reports = app(\App\Services\Payments\PaymentReports::class);
        $cw = $reports->clients(null);
        $wo = $reports->workOrders(null);
        $this->assertSame($wo['total']['billed'], $cw['total']['billed']);
        $this->assertSame($wo['total']['received'], $cw['total']['received']);
        $this->assertSame($wo['total']['due'], $cw['total']['due']);
        $this->assertSame($wo['groups']->count(), $cw['total']['work_orders']);
        $mine = $cw['clients']->firstWhere(fn ($c) => $c['client']?->id === $this->contract->client_id);
        $this->assertGreaterThanOrEqual(1, $mine['work_orders']);
        $this->assertGreaterThanOrEqual(1, $mine['paid']);
        $this->assertEqualsWithDelta((float) $mine['billed'], (float) $mine['received'] + (float) $mine['deducted'] + (float) $mine['due'], 0.01);

        // The default tab, with a link into the client's work orders; Excel / PDF of the same.
        $this->get(route('payments.index'))->assertOk()->assertSee('Client-wise')->assertSee('Billed (due)')->assertSee('Pending')
            ->assertSee($this->contract->client->name)->assertSee(e(route('payments.index', ['tab' => 'clients', 'client' => $this->contract->client_id, 'contract' => ''])), false);

        // Drill down in the same style (owner, 15 Dec 2026): client → one row per work order → one row per sub-bill.
        $level2 = $reports->clients(null, $this->contract->client_id);
        $this->assertSame('workorders', $level2['level']);
        $row = $level2['items']->firstWhere(fn ($w) => $w['contract']?->id === $this->contract->id);
        $this->assertSame(2, $row['sub_bills']);
        $this->assertSame([1, 1], [$row['paid'], $row['open']]);
        $this->get(route('payments.index', ['tab' => 'clients', 'client' => $this->contract->client_id]))->assertOk()
            ->assertSee('All clients')->assertSee($this->contract->contract_no)->assertSee('Projects')
            ->assertSee(e(route('payments.index', ['tab' => 'clients', 'client' => $this->contract->client_id, 'contract' => $this->contract->id])), false);
        $level3 = $reports->clients(null, $this->contract->client_id, $this->contract->id);
        $this->assertSame('subbills', $level3['level']);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $level3['items']->map(fn ($r) => $r['bill']->id)->all());
        $this->assertSame($level3['total']['due'], $row['due']);
        $this->get(route('payments.index', ['tab' => 'clients', 'client' => $this->contract->client_id, 'contract' => $this->contract->id]))->assertOk()
            ->assertSee('Work order '.$this->contract->contract_no)->assertSee($a->invoice_no)->assertSee($b->invoice_no)->assertSee('Enter payment');
        $this->get(route('payments.export', ['tab' => 'clients', 'format' => 'xlsx', 'client' => $this->contract->client_id, 'contract' => $this->contract->id]))->assertOk();
        // The path links go back up although the client / work order is remembered (owner, 21 Dec 2026: "stuck on the work order").
        $up = route('payments.index', ['tab' => 'clients', 'client' => '', 'contract' => '']);
        $client = route('payments.index', ['tab' => 'clients', 'client' => $this->contract->client_id, 'contract' => '']);
        $this->get(route('payments.index', ['tab' => 'clients', 'client' => $this->contract->client_id, 'contract' => $this->contract->id]))->assertOk()
            ->assertSee(e($up), false)->assertSee(e($client), false);
        $this->get($client)->assertOk()->assertSee('Projects')->assertDontSee('Work order '.$this->contract->contract_no);
        $this->get($up)->assertOk()->assertDontSee('pc-path', false);
        $this->get(route('payments.index', ['tab' => 'clients']))->assertOk()->assertDontSee('pc-path', false);
        // Each level shows its figure boxes and table once (owner, 15 Dec 2026: cards were shown twice).
        foreach ([['tab' => 'clients'], ['tab' => 'clients', 'client' => $this->contract->client_id], ['tab' => 'clients', 'client' => $this->contract->client_id, 'contract' => $this->contract->id], []] as $q) {
            $html = $this->get(route('payments.index', $q))->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'class="pc-kpis'), 'figure boxes once on '.json_encode($q));
            $this->assertSame(1, substr_count($html, 'pc-table'), 'table once on '.json_encode($q));
        }
        $this->get(route('payments.export', ['tab' => 'clients', 'format' => 'xlsx']))->assertOk();
        $this->get(route('payments.export', ['tab' => 'clients', 'format' => 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    /** Owner, 22 Dec 2026: each ticked row has its own mode, UTR / cheque and dates; one payment is saved per bank credit. */
    public function test_rows_with_different_neft_and_rtgs_are_saved_as_separate_payments(): void
    {
        $bills = $this->bills();
        $this->assertGreaterThanOrEqual(2, $bills->count());
        [$a, $b] = [$bills[0], $bills[1]];
        $this->actingAs($this->accounts)->get(route('payments.create', ['contract' => $this->contract->id]))->assertOk()
            ->assertSee('Fill all ticked rows')->assertSee('lines['.$a->id.'][ref]', false)->assertSee('Will be saved as')->assertDontSee('name="amount"', false);

        $lines = $this->lines([$a, $b]);
        $lines[$b->id] += ['mode' => 'rtgs', 'ref' => 'SBINR5202611', 'ref_date' => '2026-11-22', 'credit_date' => '2026-11-23'];
        // Row A has no bank fields of its own: it takes the boxes at the top (NEFT SBIN226001234567, 20 / 21 Nov).
        $this->enter($lines, ['amount' => ''])->assertSessionHasNoErrors()
            ->assertRedirect(route('payments.index', ['status' => 'pending', 'contract' => $this->contract->id]))
            ->assertSessionHas('status', fn ($m) => str_contains($m, '2 payments saved') && str_contains($m, 'UTR SBINR5202611'));

        $saved = PaymentReceipt::query()->with('lines')->orderBy('id')->get();
        $this->assertCount(2, $saved);
        $this->assertSame(['neft', 'SBIN226001234567', '2026-11-20', '2026-11-21'], [$saved[0]->mode, $saved[0]->utr_no, $saved[0]->transfer_date->format('Y-m-d'), $saved[0]->credit_date->format('Y-m-d')]);
        $this->assertSame(['rtgs', 'SBINR5202611', '2026-11-22', '2026-11-23'], [$saved[1]->mode, $saved[1]->utr_no, $saved[1]->transfer_date->format('Y-m-d'), $saved[1]->credit_date->format('Y-m-d')]);
        $this->assertSame([$a->id], $saved[0]->lines->pluck('invoice_id')->all());
        $this->assertSame([$b->id], $saved[1]->lines->pluck('invoice_id')->all());
        // Amount of each payment = what its rows received; each waits for approval; account and remarks from the top.
        $this->assertSame($lines[$a->id]['received'], $saved[0]->amount);
        $this->assertSame($lines[$b->id]['received'], $saved[1]->amount);
        $this->assertSame(['pending', 'pending'], $saved->pluck('status')->all());
        $this->assertSame('SBI A/c ****1234', $saved[1]->bank_account);
    }

    public function test_rows_with_the_same_utr_make_one_payment_and_conflicts_save_nothing(): void
    {
        $bills = $this->bills();
        [$a, $b] = [$bills[0], $bills[1]];
        $this->actingAs($this->accounts);

        // Same UTR typed with spaces / small letters on one row: still one bank credit, amount = both rows.
        $lines = $this->lines([$a, $b]);
        $lines[$b->id] += ['mode' => 'neft', 'ref' => ' sbin226001234567 '];
        $this->enter($lines, ['amount' => ''])->assertSessionHasNoErrors()->assertRedirect();
        $one = PaymentReceipt::query()->with('lines')->sole();
        $this->assertCount(2, $one->lines);
        $this->assertSame(\App\Support\Exact::money(\App\Support\Exact::of($lines[$a->id]['received'])->plus(\App\Support\Exact::of($lines[$b->id]['received']))), $one->amount);
        $one->lines()->delete();
        $one->delete();

        // Same UTR with two different credit dates is refused; nothing saved.
        $lines = $this->lines([$a, $b]);
        $lines[$b->id] += ['credit_date' => '2026-11-25'];
        $this->enter($lines, ['amount' => ''])->assertSessionHasErrors(['receipt' => 'SBIN226001234567 has two different credit dates ('.$a->invoice_no.' and '.$b->invoice_no.'). One UTR / cheque is one bank credit with one date: correct the row.']);
        $this->assertSame(0, PaymentReceipt::query()->count());

        // A row with no UTR (and none at the top) is refused, naming the sub-bill; the other row is not saved either.
        $lines = $this->lines([$a, $b]);
        $lines[$b->id] += ['mode' => 'rtgs'];
        $this->enter($lines, ['amount' => '', 'utr_no' => ''])->assertSessionHasErrors(['utr_no' => $a->invoice_no.': Enter the UTR number of the NEFT / RTGS.']);
        $this->assertSame(0, PaymentReceipt::query()->count());

        // The second payment fails (more than due) after the first is checked: the whole entry is rolled back.
        $lines = $this->lines([$a, $b]);
        $lines[$b->id] = array_merge($lines[$b->id], ['mode' => 'rtgs', 'ref' => 'RTGS-2', 'received' => (string) ((float) $b->rounded_total + 50)]);
        $this->enter($lines, ['amount' => ''])->assertSessionHasErrors('receipt')
            ->assertSessionHas('errors', fn ($e) => str_starts_with($e->first('receipt'), 'Nothing was saved.'));
        $this->assertSame(0, PaymentReceipt::query()->count());
    }

    /** Owner, 22 Dec 2026: sub-bills already paid are shown locked with their NEFT / dates; part-paid rows list what came in. */
    public function test_paid_sub_bills_are_shown_locked_with_their_payments(): void
    {
        $bills = $this->bills();
        [$a, $b] = [$bills[0], $bills[1]];
        $this->actingAs($this->accounts);
        $this->enter($this->lines([$a]), ['utr_no' => 'UTRPAIDA1', 'transfer_date' => '2026-11-20', 'credit_date' => '2026-11-21'])->assertSessionHasNoErrors();
        $this->enter($this->lines([$b], ['received' => '1000.00', 'tds_it' => '0', 'tds_cgst' => '0', 'tds_sgst' => '0']), ['utr_no' => 'UTRPARTB1', 'credit_date' => '2026-11-22'])->assertSessionHasNoErrors();
        $first = PaymentReceipt::query()->where('utr_no', 'UTRPAIDA1')->firstOrFail();

        // Entered, not yet approved: A is locked as "waiting for approval"; B shows its earlier part payment.
        $html = $this->get(route('payments.create', ['contract' => $this->contract->id]))->assertOk()
            ->assertSee('Already entered · waiting for approval')->assertSee('NEFT UTRPAIDA1 · NEFT date 20 Nov 2026 · credited 21 Nov 2026')
            ->assertSee('Already received on this sub-bill:')->assertSee('UTRPARTB1')->getContent();
        $this->assertStringNotContainsString('name="lines['.$a->id.'][pick]"', $html);
        $this->assertStringContainsString('name="lines['.$b->id.'][pick]"', $html);

        // Approved by a Super Admin: A shows "Payment received already" and still cannot be ticked or paid again.
        $this->actingAs($this->secondOwner)->post(route('payments.approve', $first))->assertSessionHasNoErrors();
        $this->actingAs($this->accounts)->get(route('payments.create', ['contract' => $this->contract->id]))->assertOk()
            ->assertSee('Payment received already')->assertSee('UTRPAIDA1');
        $this->enter([$a->id => ['pick' => 1, 'received' => '100.00']], ['utr_no' => 'UTRAGAIN'])->assertSessionHasErrors('receipt');
        $this->assertSame(0, PaymentReceipt::query()->where('utr_no', 'UTRAGAIN')->count());
    }

    public function test_wrong_entries_are_refused(): void
    {
        $bills = $this->bills();
        $this->actingAs($this->accounts);
        $this->enter($this->lines($bills), ['amount' => '1.00'])->assertSessionHasErrors('receipt');   // amount ≠ total received
        $this->enter($this->lines([$bills[0]], ['received' => (string) ((float) $bills[0]->rounded_total + 50)]))->assertSessionHasErrors('receipt');   // more than due
        $this->enter($this->lines([$bills[0]], ['other_deduction' => '100.00']))->assertSessionHasErrors('receipt');   // reason missing
        $other = Invoice::query()->where('gem_contract_id', '!=', $this->contract->id)->firstOrFail();
        $this->enter([$other->id => ['pick' => 1, 'received' => '10']])->assertSessionHasErrors('receipt');   // another work order's bill
        $this->enter($this->lines([$bills[0]]), ['mode' => 'cheque', 'utr_no' => ''])->assertSessionHasErrors(['cheque_no', 'cheque_date']);
        $this->enter($this->lines([$bills[0]]), ['credit_date' => now()->addDay()->toDateString()])->assertSessionHasErrors('credit_date');
        $this->assertSame(0, PaymentReceipt::query()->count());

        // A Super Admin cannot approve a payment they entered (four-eyes).
        $this->actingAs($this->owner);
        $this->enter($this->lines([$bills[0]]))->assertSessionHasNoErrors();
        $this->post(route('payments.approve', PaymentReceipt::query()->firstOrFail()))->assertSessionHasErrors('receipt');
        $this->actingAs($this->secondOwner)->post(route('payments.approve', PaymentReceipt::query()->firstOrFail()))->assertSessionHasNoErrors();
    }

    public function test_return_change_and_delete(): void
    {
        $bills = $this->bills();
        $this->actingAs($this->accounts);
        $this->enter($this->lines($bills))->assertSessionHasNoErrors();
        $receipt = PaymentReceipt::query()->firstOrFail();
        $this->actingAs($this->owner)->post(route('payments.return', $receipt), ['note' => 'UTR does not match the statement'])->assertSessionHasNoErrors();
        $this->assertSame('returned', $receipt->fresh()->status);

        $this->actingAs($this->accounts)->get(route('payments.edit', $receipt))->assertOk()->assertSee('UTR does not match the statement');
        $this->put(route('payments.update', $receipt), ['mode' => 'neft', 'utr_no' => 'FIXED123', 'credit_date' => '2026-11-21',
            'amount' => number_format(collect($this->lines($bills))->sum(fn ($l) => (float) $l['received']), 2, '.', ''), 'lines' => $this->lines($bills)])->assertSessionHasNoErrors();
        $this->assertSame('pending', $receipt->fresh()->status);
        $this->assertSame('FIXED123', $receipt->fresh()->utr_no);

        $this->actingAs($this->owner)->post(route('payments.approve', $receipt))->assertSessionHasNoErrors();
        $this->assertSame('paid', $bills[0]->fresh()->status);

        // Paid sub-bills with a payment cannot be deleted; deleting the payment (Super Admin only) reopens them.
        $this->actingAs($this->accounts)->delete(route('payments.destroy', $receipt))->assertForbidden();
        $this->actingAs($this->owner)->delete(route('payments.destroy', $receipt))->assertRedirect(route('payments.index'));
        $this->assertSame(0, PaymentReceipt::query()->count());
        $this->assertSame('submitted', $bills[0]->fresh()->status);
        $this->assertNull($bills[0]->fresh()->paid_on);
        $this->assertSame('submitted', TaxInvoice::query()->where('gem_contract_id', $this->contract->id)->value('status'));
    }

    public function test_a_sub_bill_with_a_payment_cannot_be_deleted_or_reset(): void
    {
        $bill = $this->bills()->first();
        $this->actingAs($this->accounts);
        $this->enter($this->lines([$bill]))->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->delete(route('invoices.destroy', $bill))->assertSessionHasErrors('invoice');
        $this->assertNotNull($bill->fresh());
        $this->expectException(\RuntimeException::class);
        app(\App\Services\Attendance\AttendanceService::class)->reset($bill->sheet);
    }

    public function test_registers_tds_ticks_and_downloads(): void
    {
        $bills = $this->bills();
        $this->actingAs($this->accounts);
        $this->enter($this->lines($bills))->assertSessionHasNoErrors();
        $receipt = PaymentReceipt::query()->firstOrFail();
        $this->actingAs($this->owner)->post(route('payments.approve', $receipt));

        $q = ['from' => '2026-11-01', 'to' => '2026-11-30'];
        $this->get(route('payments.index', $q + ['tab' => 'receipts']))->assertOk()->assertSee('SBIN226001234567')->assertSee('Total of approved payments (1)');
        $this->get(route('payments.index', $q + ['tab' => 'tds']))->assertOk()->assertSee($bills[0]->invoice_no);
        $line = $receipt->lines()->first();
        $this->post(route('payments.checks', $receipt), ['form16a' => [$line->id], 'gstr7a' => []])->assertSessionHasNoErrors();
        $this->assertTrue($line->fresh()->form16a_seen);
        $this->assertFalse($line->fresh()->gstr7a_accepted);
        $this->get(route('payments.index', $q + ['tab' => 'tds', 'pending' => 1]))->assertOk()->assertSee($bills[0]->invoice_no);

        foreach (['receipts', 'outstanding', 'tds'] as $tab) {
            $this->get(route('payments.export', ['tab' => $tab, 'format' => 'pdf'] + $q))->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->get(route('payments.export', ['tab' => $tab, 'format' => 'xlsx'] + $q))->assertOk()
                ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        }
        $xlsx = $this->get(route('payments.export', ['tab' => 'receipts', 'format' => 'xlsx'] + $q))->streamedContent();
        $path = tempnam(sys_get_temp_dir(), 'pr').'.xlsx';
        file_put_contents($path, $xlsx);
        $ws = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();
        @unlink($path);
        $this->assertSame('SBIN226001234567', $ws->getCell('E4')->getValue());
        $this->assertEqualsWithDelta((float) $receipt->amount, (float) $ws->getCell('M4')->getValue(), 0.001);
        $this->get(route('payments.export', ['tab' => 'nope', 'format' => 'pdf']))->assertNotFound();
    }

    public function test_logins_without_billing_rights_are_refused(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'supervisor']));
        $this->get(route('payments.index'))->assertForbidden();
        $this->get(route('payments.create'))->assertForbidden();
        $swh = Agency::query()->where('code', 'SWH')->firstOrFail();
        $this->actingAs(User::factory()->create(['role' => 'accounts', 'agency_id' => $swh->id]))
            ->get(route('payments.create', ['contract' => $this->contract->id]))->assertNotFound();
    }

    public function test_figure_boxes_open_the_matching_list(): void
    {
        $bills = $this->bills();
        $this->actingAs($this->accounts);
        $this->enter($this->lines([$bills[0]]), ['utr_no' => 'APPROVEDUTR1'])->assertSessionHasNoErrors();
        $this->enter($this->lines([$bills[1]]), ['utr_no' => 'WAITINGUTR2', 'credit_date' => '2026-12-02', 'transfer_date' => '2026-12-02'])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post(route('payments.approve', PaymentReceipt::query()->where('utr_no', 'APPROVEDUTR1')->firstOrFail()))->assertSessionHasNoErrors();

        $q = ['from' => '2026-11-01', 'to' => '2026-11-30'];
        $page = $this->get(route('payments.index', $q))->assertOk();
        foreach ([['tab' => 'receipts', 'status' => 'approved'], ['tab' => 'tds'], ['tab' => 'outstanding'], ['tab' => 'receipts', 'status' => 'pending']] as $go) {
            $page->assertSee(e(route('payments.index', array_merge($q, $go))), false);
        }

        // Approved box: only approved payments.
        $this->get(route('payments.index', $q + ['status' => 'approved']))->assertOk()->assertSee('APPROVEDUTR1')->assertDontSee('WAITINGUTR2')->assertSee('Approved payments only');
        // Waiting box: every waiting payment, even one credited outside the dates shown, matching the count.
        $this->get(route('payments.index', $q + ['status' => 'pending']))->assertOk()->assertSee('WAITINGUTR2')->assertDontSee('APPROVEDUTR1')
            ->assertSee('Payments waiting for approval')->assertViewHas('kpi', fn ($k) => $k['waiting'] === 1);
        // Unknown status is ignored.
        $this->get(route('payments.index', $q + ['status' => 'bogus', 'tab' => 'receipts']))->assertOk()->assertSee('APPROVEDUTR1');
    }

    public function test_credit_date_before_the_bill_month_is_refused_but_before_the_bill_date_is_allowed(): void
    {
        $bills = $this->bills();
        $this->actingAs($this->accounts);
        // 01/12/2026 read as 12 January 2026 by a US-style date box: before the bill month (October 2026), so refused.
        $this->enter($this->lines([$bills[0]]), ['credit_date' => '2026-01-12', 'transfer_date' => '2026-01-12'])
            ->assertSessionHasErrors(['receipt' => 'The credit date (12 Jan 2026) is before '.$bills[0]->invoice_no."'s bill month (October 2026). Check the date: day and month may be the wrong way round."]);
        $this->assertSame(0, PaymentReceipt::query()->count());

        // Money credited before the bill date (bill dated 1 Dec, paid 27 Nov) is fine.
        $bills[0]->forceFill(['invoice_date' => '2026-12-01'])->save();
        $this->enter($this->lines([$bills[0]]), ['credit_date' => '2026-11-27', 'transfer_date' => '2026-11-27'])->assertSessionHasNoErrors();
        $this->assertSame(1, PaymentReceipt::query()->count());
    }

    public function test_outstanding_row_shows_a_payment_already_entered_and_blocks_a_second_entry(): void
    {
        $bills = $this->bills();
        $this->actingAs($this->accounts);
        $this->get(route('payments.index', ['tab' => 'outstanding']))->assertOk()->assertDontSee('waiting for approval</a>', false);
        $this->enter($this->lines([$bills[0]]))->assertSessionHasNoErrors();
        $receipt = PaymentReceipt::query()->firstOrFail();

        $page = $this->get(route('payments.index', ['tab' => 'outstanding']))->assertOk()
            ->assertSee('Already entered · waiting for approval')->assertSee(route('payments.show', $receipt))
            ->assertSee('Already entered and waiting for approval: open it to check the details');
        // The other sub-bill still has its Enter payment link.
        $page->assertSee(e(route('payments.create', ['contract' => $this->contract->id, 'bills' => [$bills[1]->id]])), false)
            ->assertDontSee(e(route('payments.create', ['contract' => $this->contract->id, 'bills' => [$bills[0]->id]])), false);
        // Still counted as due until approved.
        $this->assertSame((string) $bills[0]->rounded_total, collect($this->get(route('payments.index', ['tab' => 'outstanding']))->viewData('outstanding')['rows'])->firstWhere('bill.id', $bills[0]->id)['due']);
    }
}
