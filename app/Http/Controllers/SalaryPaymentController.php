<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\SalaryPayment;
use App\Services\Approvals\Approvals;
use App\Services\Payroll\BankLetter;
use App\Support\Activity\Activity;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * Salary paid (owner, 14 Dec 2026): after the bank letter, the company's salary for the month is marked paid with the
 * date and the payment instrument (SBI / NEFT references, optional proof). The month is then locked for changes except
 * payments received, and the wage slips (Form VIII-C) are issued. A Super Admin can reopen it with a reason.
 */
class SalaryPaymentController extends Controller
{
    public function __construct(private readonly BankLetter $letters) {}

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('view-bank-details');
        Gate::authorize('maker-change');
        $data = $request->validate([
            'agency' => ['required', new \App\Rules\ExistsInMyAgency(Agency::class)],
            'month' => ['required', 'date_format:Y-m'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'mode' => ['required', Rule::in(array_keys(SalaryPayment::MODES))],
            'sbi_reference' => ['nullable', 'string', 'max:80', 'required_without:neft_reference'],
            'neft_reference' => ['nullable', 'string', 'max:80'],
            'remarks' => ['nullable', 'string', 'max:500'],
            'proof' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], ['sbi_reference.required_without' => 'Write the SBI or the NEFT reference (UTR / batch / cheque number) of the salary transfer.']);
        $agency = Agency::query()->findOrFail($data['agency']);
        $month = CarbonImmutable::createFromFormat('!Y-m', $data['month'])->startOfMonth();
        if (CarbonImmutable::parse($data['paid_on'])->lt($month)) {
            return back()->withErrors(['paid_on' => 'The salary cannot be paid before the month it is for.'])->withInput();
        }
        [$locked, $open] = $this->letters->sheets($agency, $month);
        if ($locked->isEmpty()) {
            return back()->withErrors(['salary_paid' => "No approved attendance for {$agency->name} in {$month->format('F Y')}: nothing was paid."])->withInput();
        }
        if ($open->isNotEmpty()) {
            return back()->withErrors(['salary_paid' => 'Approve (lock) the attendance of every project first, or the month would be locked with them still open: '
                .$open->map(fn ($s) => $s->project->code)->implode(', ').'.'])->withInput();
        }
        $letter = $this->letters->build($agency, $month, $locked);
        $payment = SalaryPayment::query()->where('agency_id', $agency->id)->whereDate('month', $month->toDateString())->first()
            ?? new SalaryPayment(['agency_id' => $agency->id, 'month' => $month->toDateString()]);
        if ($payment->exists && $payment->isPaid()) {
            return back()->withErrors(['salary_paid' => "The salary for {$month->format('F Y')} is already marked paid."]);
        }
        $payment->fill([
            'status' => 'paid', 'paid_on' => $data['paid_on'], 'mode' => $data['mode'], 'sbi_reference' => $data['sbi_reference'] ?? null,
            'neft_reference' => $data['neft_reference'] ?? null, 'remarks' => $data['remarks'] ?? null,
            'employees' => $letter['sbi']->count() + $letter['neft']->count(), 'total_paise' => $letter['total'], 'marked_by' => $request->user()->id,
        ]);
        if ($request->hasFile('proof')) {
            $payment->proof_path = $request->file('proof')->store('salary-payments/'.$agency->id, 'local');
            $payment->proof_name = mb_substr($request->file('proof')->getClientOriginalName(), 0, 200);
        }
        $payment->save();
        Activity::log('status', $payment, [], "Salary for {$month->format('F Y')} marked paid: ".$payment->instrument()
            .", {$payment->employees} employees, ".inr($payment->total_paise / 100, true).'. Month locked.', section: 'Salary payments', label: $agency->code.' '.$month->format('M Y'));

        return back()->with('status', "Salary for {$month->format('F Y')} marked paid. The month is locked and the wage slips can be issued.");
    }

    public function reopen(Request $request, SalaryPayment $salaryPayment): RedirectResponse
    {
        abort_unless(Approvals::canApprove($request->user()), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], ['reason.required' => 'Write why the month is reopened.']);
        abort_unless($salaryPayment->isPaid(), 404);
        $salaryPayment->update(['status' => 'reopened', 'reopened_by' => $request->user()->id, 'reopened_at' => now(), 'reopen_reason' => $data['reason']]);
        Activity::log('status', $salaryPayment, [], 'Salary month reopened for changes. Reason: '.$data['reason'], section: 'Salary payments',
            label: $salaryPayment->agency?->code.' '.$salaryPayment->month->format('M Y'));

        return back()->with('status', "{$salaryPayment->month->format('F Y')} reopened: attendance and bills can be changed again. Mark the salary paid again when done.");
    }

    public function proof(SalaryPayment $salaryPayment): Response
    {
        Gate::authorize('view-bank-details');
        abort_unless($salaryPayment->proof_path && Storage::disk('local')->exists($salaryPayment->proof_path), 404);

        return Storage::disk('local')->download($salaryPayment->proof_path, $salaryPayment->proof_name ?: 'salary-proof');
    }
}
