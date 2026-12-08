<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Approval;
use App\Models\AttendanceSheet;
use App\Models\Employee;
use App\Models\GemContract;
use App\Models\Invoice;
use App\Models\PaymentReceipt;
use App\Models\TaxInvoice;
use App\Models\User;
use App\Services\Approvals\Approvals;
use App\Services\Approvals\StaffChanges;
use App\Services\Attendance\AttendanceService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Maker changes (owner, 7 Dec 2026): the Accounts maker pulls back what was sent for approval (with remarks), unlocks
 * an approved month (its unpaid sub-bill is removed and the owner approves again), undoes a submit and deletes any
 * sub-bill, tax invoice or not-yet-approved payment that is not paid, always with remarks. Paid stays untouchable.
 */
class MakerChangesTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->owner = $this->makeDeveloper(User::factory()->create(['role' => 'admin', 'name' => 'Owner']));
        $this->artisan('demo:full-month', ['month' => '2026-10', '--force' => true])->assertSuccessful();
        $this->accounts = User::factory()->create(['role' => 'accounts', 'agency_id' => TaxInvoice::query()->withoutGlobalScopes()->orderBy('id')->value('agency_id'), 'name' => 'Accounts']);
    }

    /** A second project's sub-bill in the same tax invoice, as on a real work order with several projects. */
    private function secondBill(Invoice $bill): Invoice
    {
        $project = $bill->project->replicate(['code'])->fill(['code' => 'XTR', 'name' => 'Extra project']);
        $project->save();
        $sheet = $bill->sheet->replicate()->fill(['project_id' => $project->id]);
        $sheet->save();
        $copy = $bill->replicate()->fill(['invoice_no' => $bill->invoice_no.'-X', 'project_id' => $project->id, 'attendance_sheet_id' => $sheet->id]);
        $copy->save();
        foreach ($bill->lines as $line) {
            $copy->lines()->create($line->replicate(['invoice_id'])->toArray());
        }
        $tax = $bill->taxInvoice;
        app(\App\Services\Billing\TaxInvoiceBuilder::class)->refresh($tax, true);

        return $copy;
    }

    private function sheet(): AttendanceSheet
    {
        return AttendanceSheet::query()->withoutGlobalScopes()->where('month', '2026-10-01')
            ->whereHas('invoice', fn ($q) => $q->withoutGlobalScopes()->where('agency_id', $this->accounts->agency_id))->orderBy('id')->firstOrFail();
    }

    public function test_maker_unlocks_an_approved_month_the_bill_goes_and_the_owner_approves_again(): void
    {
        $sheet = $this->sheet();
        $bill = $sheet->invoice;
        $number = $bill->invoice_no;
        $approvals = app(Approvals::class);
        $this->assertSame('approved', $approvals->state('attendance', $sheet));

        $this->actingAs($this->accounts)->get(route('attendance.show', $sheet))->assertOk()->assertSee('Unlock to correct')->assertSee($number);
        $this->from(route('attendance.show', $sheet))->post(route('attendance.unlock', $sheet))->assertSessionHasErrors('remarks');
        $this->from(route('attendance.show', $sheet))->post(route('attendance.unlock', $sheet), ['remarks' => 'Two days wrong for one employee'])->assertSessionHasNoErrors();

        $sheet->refresh();
        $this->assertSame('draft', $sheet->status);
        $this->assertNull(Invoice::query()->where('invoice_no', $number)->first());
        $this->assertSame('not_sent', $approvals->state('attendance', $sheet));
        $this->assertTrue(ActivityLog::query()->where('section', 'Attendance')->where('note', 'like', '%Month unlocked:%Remarks: Two days wrong for one employee%')->exists());

        // Lock and send again: the owner approves, and the sub-bill comes back with the same number.
        app(AttendanceService::class)->lock($sheet, $this->accounts, null);
        $approval = $approvals->send('attendance', $sheet->fresh(), $this->accounts);
        $approvals->approve($approval, $this->owner);
        $this->assertSame($number, $sheet->fresh()->invoice->invoice_no);
    }

    public function test_unlock_is_refused_once_paid_or_a_payment_is_entered_and_never_for_the_operator(): void
    {
        $sheet = $this->sheet();
        $bill = $sheet->invoice;
        $this->actingAs(User::factory()->create(['role' => 'supervisor', 'agency_id' => $this->accounts->agency_id]))
            ->post(route('attendance.unlock', $sheet), ['remarks' => 'not allowed here'])->assertForbidden();

        $receipt = $this->payment($bill, 'pending');
        $this->actingAs($this->accounts)->from(route('attendance.show', $sheet))->post(route('attendance.unlock', $sheet), ['remarks' => 'need to correct'])->assertSessionHasErrors('attendance');
        $receipt->delete();
        $bill->forceFill(['status' => 'paid'])->save();
        $this->from(route('attendance.show', $sheet))->post(route('attendance.unlock', $sheet), ['remarks' => 'need to correct'])->assertSessionHasErrors('attendance');
        $this->assertSame('locked', $sheet->fresh()->status);
    }

    public function test_maker_pulls_back_attendance_sent_for_approval_with_remarks(): void
    {
        $sheet = $this->sheet();
        app(AttendanceService::class)->unlock($sheet);
        app(AttendanceService::class)->lock($sheet->fresh(), $this->accounts, null);
        $approval = app(Approvals::class)->send('attendance', $sheet->fresh(), $this->accounts);

        $this->actingAs($this->accounts)->get(route('approvals.index'))->assertOk()->assertSee('Pull back');
        $this->get(route('attendance.show', $sheet))->assertOk()->assertSee('Pull back');
        $this->from(route('approvals.index'))->post(route('approvals.pull-back', $approval), ['remarks' => 'no'])->assertSessionHasErrors('remarks');
        $this->from(route('approvals.index'))->post(route('approvals.pull-back', $approval), ['remarks' => 'Sent by mistake, correcting days'])->assertSessionHasNoErrors();

        $this->assertSame('pulled_back', $approval->fresh()->status);
        $this->assertSame('Sent by mistake, correcting days', $approval->fresh()->reason);
        $this->assertSame('draft', $sheet->fresh()->status);
        $this->assertSame('not_sent', app(Approvals::class)->state('attendance', $sheet->fresh()));
        $this->get(route('attendance.show', $sheet))->assertOk()->assertSee('Pulled back')->assertSee('Sent by mistake, correcting days');
        $this->assertTrue(ActivityLog::query()->where('section', 'Approvals')->where('note', 'like', 'Pulled back by the maker:%')->exists());

        // Once decided it can no longer be pulled back; the Operator never.
        app(AttendanceService::class)->lock($sheet->fresh(), $this->accounts, null);
        $again = app(Approvals::class)->send('attendance', $sheet->fresh(), $this->accounts);
        $this->actingAs(User::factory()->create(['role' => 'supervisor', 'agency_id' => $this->accounts->agency_id]))
            ->post(route('approvals.pull-back', $again), ['remarks' => 'operator try'])->assertForbidden();
        app(Approvals::class)->approve($again, $this->owner);
        $this->actingAs($this->accounts)->from(route('approvals.index'))->post(route('approvals.pull-back', $again), ['remarks' => 'too late now'])->assertSessionHasErrors('approval');
        $this->assertSame('approved', $again->fresh()->status);
    }

    public function test_maker_pulls_back_a_staff_change_and_the_old_details_stay(): void
    {
        $employee = Employee::query()->where('agency_id', $this->accounts->agency_id)->where('status', 'active')->firstOrFail();
        $old = $employee->ifsc;
        app(StaffChanges::class)->update($employee, ['ifsc' => 'HDFC0000123'], $this->accounts);
        $approval = Approval::query()->where('type', 'employee_change')->where('employee_id', $employee->id)->where('status', 'pending')->firstOrFail();

        $this->actingAs($this->accounts)->get(route('employees.show', $employee))->assertOk()->assertSee('Pull back');
        $this->from(route('employees.show', $employee))->post(route('approvals.pull-back', $approval), ['remarks' => 'Wrong IFSC typed'])->assertSessionHasNoErrors();
        $this->assertSame('pulled_back', $approval->fresh()->status);
        $this->assertSame($old, $employee->fresh()->ifsc);
        // A new change can be made straight away.
        app(StaffChanges::class)->update($employee->fresh(), ['ifsc' => 'HDFC0000999'], $this->accounts);
        $this->assertSame(1, Approval::query()->where('type', 'employee_change')->where('employee_id', $employee->id)->where('status', 'pending')->count());
    }

    public function test_maker_deletes_unpaid_submitted_bills_and_tax_invoices_with_a_reason(): void
    {
        $tax = TaxInvoice::query()->where('agency_id', $this->accounts->agency_id)->firstOrFail();
        $tax->forceFill(['status' => 'submitted'])->save();
        $tax->subBills()->update(['status' => 'submitted']);
        $bill = $tax->subBills()->orderBy('id')->firstOrFail();
        $this->actingAs($this->accounts)->withSession(['delete_mode' => true]);

        // Paid: never.
        $bill->forceFill(['status' => 'paid'])->save();
        $this->from(route('invoices.show', $bill))->delete(route('invoices.destroy', $bill), ['reason' => 'try to delete paid'])->assertSessionHasErrors('invoice');
        $bill->forceFill(['status' => 'submitted'])->save();

        $this->get(route('invoices.show', $bill))->assertOk()->assertSee('Reason for deleting');
        $this->from(route('invoices.show', $bill))->delete(route('invoices.destroy', $bill))->assertSessionHasErrors('invoice');
        $this->delete(route('invoices.destroy', $bill), ['reason' => 'Made for the wrong project'])->assertRedirect(route('invoices.index'));
        $this->assertNull(Invoice::query()->find($bill->id));
        $this->assertTrue(ActivityLog::query()->where('note', 'like', "Sub-bill deleted: {$bill->invoice_no}%Reason: Made for the wrong project%")->exists());

        // A tax invoice with a payment entered is refused; without, deleted with a reason.
        if ($tax->fresh()) {
            $other = $tax->subBills()->firstOrFail();
            $receipt = $this->payment($other, 'pending');
            $this->from(route('tax-invoices.show', $tax))->delete(route('tax-invoices.destroy', $tax), ['reason' => 'Wrong month entirely'])->assertSessionHasErrors('tax');
            $receipt->delete();
            $this->from(route('tax-invoices.show', $tax))->delete(route('tax-invoices.destroy', $tax))->assertSessionHasErrors('tax');
            $this->delete(route('tax-invoices.destroy', $tax), ['reason' => 'Wrong month entirely'])->assertRedirect(route('tax-invoices.index'));
            $this->assertNull(TaxInvoice::query()->find($tax->id));
        }

    }

    public function test_maker_pulls_back_and_deletes_a_payment_not_yet_approved_but_never_an_approved_one(): void
    {
        $bill = Invoice::query()->where('agency_id', $this->accounts->agency_id)->firstOrFail();
        $bill->forceFill(['status' => 'submitted'])->save();
        $receipt = $this->payment($bill, 'pending');
        $this->actingAs($this->accounts);

        $this->get(route('payments.show', $receipt))->assertOk()->assertSee('Pull back to correct')->assertSee('Delete payment');
        $this->from(route('payments.show', $receipt))->post(route('payments.pull-back', $receipt), ['remarks' => 'Wrong UTR entered'])->assertSessionHasNoErrors();
        $this->assertSame('returned', $receipt->fresh()->status);
        $this->assertStringContainsString('Pulled back by Accounts: Wrong UTR entered', $receipt->fresh()->return_note);
        $this->from(route('payments.show', $receipt))->post(route('payments.pull-back', $receipt), ['remarks' => 'again please'])->assertSessionHasErrors('receipt');

        $this->from(route('payments.show', $receipt))->delete(route('payments.destroy', $receipt))->assertSessionHasErrors('receipt');
        $this->delete(route('payments.destroy', $receipt), ['reason' => 'Entered twice'])->assertRedirect(route('payments.index'));
        $this->assertNull(PaymentReceipt::query()->find($receipt->id));
        $this->assertTrue(ActivityLog::query()->where('note', 'like', 'Payment deleted:%Reason: Entered twice%')->exists());

        $approved = $this->payment($bill, 'approved');
        $this->delete(route('payments.destroy', $approved), ['reason' => 'try approved'])->assertForbidden();
        $this->assertNotNull($approved->fresh());
    }

    private function payment(Invoice $bill, string $status): PaymentReceipt
    {
        $contract = GemContract::query()->withoutGlobalScopes()->findOrFail($bill->gem_contract_id);
        $receipt = PaymentReceipt::query()->withoutGlobalScopes()->create(['agency_id' => $bill->agency_id, 'client_id' => $contract->client_id, 'gem_contract_id' => $contract->id,
            'mode' => 'neft', 'utr_no' => 'U'.random_int(1000, 9999), 'credit_date' => '2026-11-20', 'amount' => '100.00', 'status' => $status, 'entered_by' => $this->owner->id]);
        $receipt->lines()->create(['agency_id' => $bill->agency_id, 'invoice_id' => $bill->id, 'bill_amount' => $bill->rounded_total, 'taxable' => $bill->taxable, 'received' => '100.00']);

        return $receipt;
    }

    /** Owner, 8 Dec 2026: a draft sub-bill already in a tax invoice asks for a reason, so "Delete draft" shows the box. */
    public function test_delete_draft_in_a_tax_invoice_shows_the_reason_box(): void
    {
        $bill = $this->sheet()->invoice;
        $this->assertNotNull($bill->tax_invoice_id);
        $bill->update(['status' => 'draft']);
        $this->actingAs($this->accounts)->get(route('invoices.show', $bill))->assertOk()->assertSee('Delete draft')
            ->assertSee('placeholder="Reason for deleting (at least 5 letters)"', false);
        $this->from(route('invoices.show', $bill))->delete(route('invoices.destroy', $bill))->assertSessionHasErrors('invoice');
        $this->assertNotNull(Invoice::query()->find($bill->id));
        $this->from(route('invoices.show', $bill))->delete(route('invoices.destroy', $bill), ['reason' => 'Made by mistake'])->assertSessionHasNoErrors();
        $this->assertNull(Invoice::query()->find($bill->id));
        $this->assertTrue(ActivityLog::query()->where('note', 'like', '%Reason: Made by mistake%')->exists());
    }

    /** Owner, 8 Dec 2026: after "Unlock to correct" the sub-bill made again goes back into the same tax invoice. */
    public function test_a_sub_bill_made_again_after_unlock_goes_back_into_its_tax_invoice(): void
    {
        config(['approvals.auto_tax_invoice' => true]);
        $this->actingAs($this->accounts);
        $sheet = $this->sheet();
        $this->secondBill($sheet->invoice);
        $tax = $sheet->invoice->taxInvoice->fresh();
        $fullTotal = (string) $tax->rounded_total;
        $count = $tax->subBills()->count();
        $tax->update(['status' => 'submitted']);
        $tax->subBills()->update(['status' => 'submitted']);

        $this->actingAs($this->accounts)->from(route('attendance.show', $sheet))->post(route('attendance.unlock', $sheet), ['remarks' => 'Replacement entered late'])->assertSessionHasNoErrors();
        $this->assertSame($count - 1, $tax->fresh()->subBills()->count());

        $approvals = app(Approvals::class);
        app(AttendanceService::class)->lock($sheet->fresh(), $this->accounts, null);
        $approvals->approve($approvals->send('attendance', $sheet->fresh(), $this->accounts), $this->owner);
        $bill = $sheet->fresh()->invoice;
        $this->assertSame($tax->id, $bill->tax_invoice_id, 'put back automatically');
        $this->assertSame($count, $tax->fresh()->subBills()->count());
        $this->assertSame($fullTotal, (string) $tax->fresh()->rounded_total);
        $this->assertTrue(ActivityLog::query()->where('note', 'like', '%put back into tax invoice%automatically%')->exists());
    }

    /** Owner, 8 Dec 2026: a sub-bill left outside (as happened before this fix) is added back with one button. */
    public function test_add_to_tax_invoice_button_puts_a_loose_sub_bill_back(): void
    {
        $this->actingAs($this->accounts);
        $bill = $this->sheet()->invoice;
        $this->secondBill($bill);
        $tax = $bill->taxInvoice->fresh();
        $fullTotal = (string) $tax->rounded_total;
        app(\App\Services\Billing\TaxInvoiceBuilder::class)->release($bill);
        $bill->refresh();
        $this->assertNull($bill->tax_invoice_id);
        $this->assertNotSame($fullTotal, (string) $tax->fresh()->rounded_total);

        $this->actingAs($this->accounts)->get(route('invoices.show', $bill))->assertOk()->assertSee('Add to tax invoice '.$tax->number);
        $this->post(route('invoices.add-to-tax', $bill))->assertSessionHasNoErrors()->assertRedirect(route('tax-invoices.show', $tax));
        $this->assertSame($tax->id, $bill->fresh()->tax_invoice_id);
        $this->assertSame($fullTotal, (string) $tax->fresh()->rounded_total);
        $this->get(route('invoices.show', $bill))->assertDontSee('Add to tax invoice');
        $this->post(route('invoices.add-to-tax', $bill))->assertSessionHasErrors('invoice');   // already in

        $tax->update(['status' => 'paid']);   // never into a paid tax invoice
        app(\App\Services\Billing\TaxInvoiceBuilder::class)->release(tap($bill->fresh())->forceFill(['tax_invoice_id' => null]));
        $this->assertNull(\App\Services\Billing\TaxInvoiceBuilder::homeFor($bill->fresh()));
    }
}
