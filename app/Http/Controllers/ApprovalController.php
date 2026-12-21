<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\Approval;
use App\Models\AttendanceSheet;
use App\Models\Invoice;
use App\Models\TaxInvoice;
use App\Services\Approvals\Approvals;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use RuntimeException;

/** Maker–checker: "Send for approval" (makers) and the owner's Approvals inbox with Approve / Return (owner, 17 Nov 2026). */
class ApprovalController extends Controller
{
    public function __construct(private readonly Approvals $approvals) {}

    public function index(Request $request): View
    {
        $me = $request->user();
        $base = fn () => Approval::query()->with('agency', 'submitter', 'decider', 'employee', 'invoice.project', 'taxInvoice', 'sheet.project', 'post.project');

        return view('approvals.index', [
            'canApprove' => Approvals::canApprove($me),
            'pending' => $base()->where('status', 'pending')->whereIn('type', Approvals::activeTypes())->oldest('submitted_at')->get()->sortBy(fn ($a) => $a->agency->name)->values(),
            // Makers: what their agency sent that a Super Admin has not decided yet (agency scope keeps it to their agency).
            'waiting' => Approvals::canApprove($me) ? collect() : $base()->where('status', 'pending')->whereIn('type', Approvals::activeTypes())->oldest('submitted_at')->get()->sortBy(fn ($a) => $a->agency->name)->values(),
            // Returned to me, and not sent again since (for the same record).
            'returned' => Approval::openReturnsFor($me)->load('agency', 'submitter', 'decider', 'employee', 'invoice.project', 'taxInvoice', 'sheet.project', 'post.project'),
            'recent' => $base()->whereIn('status', ['approved', 'returned'])->latest('decided_at')->limit(25)->get(),
            // Payments received waiting for a Super Admin (approved on each payment's page).
            'payments' => \App\Models\PaymentReceipt::query()->where('status', 'pending')->with('contract:id,contract_no', 'agency:id,code,name', 'enteredBy:id,name', 'lines.invoice:id,invoice_no,project_id')->oldest()->get(),
            'filterOptions' => \App\Services\Masters\EmployeeFilters::options(),
            'agencies' => Agency::query()->orderBy('name')->get(['id', 'name', 'code']),
        ]);
    }

    /** Query condition: approvals of the same record as $a. */
    public function sendAttendance(Request $request, AttendanceSheet $sheet): RedirectResponse
    {
        return $this->send('attendance', $sheet, $request);
    }

    public function sendInvoice(Request $request, Invoice $invoice): RedirectResponse
    {
        Gate::authorize('billing');

        return $this->send('sub_bill', $invoice, $request);
    }

    public function sendTaxInvoice(Request $request, TaxInvoice $taxInvoice): RedirectResponse
    {
        Gate::authorize('billing');

        return $this->send('tax_invoice', $taxInvoice, $request);
    }

    public function sendPayout(Request $request): RedirectResponse
    {
        Gate::authorize('view-bank-details');
        $request->validate(['agency' => ['required', new \App\Rules\ExistsInMyAgency(Agency::class)], 'month' => ['required', 'date_format:Y-m']]);

        return $this->send('payout', ['agency' => Agency::query()->findOrFail($request->integer('agency')),
            'month' => CarbonImmutable::createFromFormat('!Y-m', $request->input('month'))], $request);
    }

    public function approve(Request $request, Approval $approval): RedirectResponse
    {
        abort_unless(Approvals::canApprove($request->user()), 403);
        try {
            $message = $this->approvals->approve($approval, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['approval' => $e->getMessage()]);
        }

        return back()->with('status', $message);
    }

    public function returnBack(Request $request, Approval $approval): RedirectResponse
    {
        abort_unless(Approvals::canApprove($request->user()), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:1000']],
            ['reason.required' => 'Write why it is returned, so it can be corrected.', 'reason.min' => 'Write why it is returned, so it can be corrected.']);
        try {
            $message = $this->approvals->returnBack($approval, $request->user(), trim($data['reason']));
        } catch (RuntimeException $e) {
            return back()->withErrors(['approval' => $e->getMessage()]);
        }

        return back()->with('status', $message);
    }

    /** Maker: takes back something sent for approval, before it is decided, with remarks (owner, 7 Dec 2026). */
    public function pullBack(Request $request, Approval $approval): RedirectResponse
    {
        abort_unless(Approvals::canPullBack($request->user(), $approval) || $approval->status !== 'pending', 403);
        $data = $request->validate(['remarks' => ['required', 'string', 'min:5', 'max:1000']],
            ['remarks.required' => 'Write why it is pulled back.', 'remarks.min' => 'Write why it is pulled back.']);
        try {
            $message = $this->approvals->pullBack($approval, $request->user(), trim($data['remarks']));
        } catch (RuntimeException $e) {
            return back()->withErrors(['approval' => $e->getMessage()]);
        }

        return back()->with('status', $message);
    }

    private function send(string $type, $subject, Request $request): RedirectResponse
    {
        abort_if($request->user()->isPi(), 403);
        try {
            $this->approvals->send($type, $subject, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['approval' => $e->getMessage()]);
        }

        return back()->with('status', 'Sent to the owner for approval.');
    }
}
