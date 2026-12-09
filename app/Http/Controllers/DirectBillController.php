<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\InvoiceExtraLine;
use App\Services\Billing\DirectBill;
use App\Support\Activity\Activity;
use App\Support\Exact;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

/**
 * Direct bills (owner, 9 Dec 2026): lines added by hand ("Add": description, quantity × rate or an amount), added before
 * GST and summed into the bill; and the bill's own details (date, period from / to, reference). Accounts and Super Admins
 * (billing); never on a paid bill. Every change is in the Activity log.
 */
class DirectBillController extends Controller
{
    public function storeLine(Request $request, Invoice $invoice, DirectBill $bills): RedirectResponse
    {
        Gate::authorize('billing');
        abort_unless($invoice->direct, 404);
        $data = $request->validate([
            'description' => ['required', 'string', 'max:255'],
            'quantity' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'rate' => ['nullable', 'numeric', 'min:-99999999', 'max:99999999'],
            'amount' => ['nullable', 'required_without:rate', 'numeric', 'min:-99999999', 'max:99999999'],
        ], ['amount.required_without' => 'Enter the amount, or a quantity and rate.']);
        if ($invoice->status === 'paid') {
            return back()->withErrors(['invoice' => "Bill {$invoice->invoice_no} is paid, so nothing can be added."]);
        }
        $qty = isset($data['quantity']) && $data['quantity'] !== '' ? (string) $data['quantity'] : null;
        $rate = isset($data['rate']) && $data['rate'] !== '' ? (string) $data['rate'] : null;
        $amount = $rate !== null
            ? Exact::money(Exact::of($rate)->multipliedBy(Exact::of($qty ?? '1')))
            : Exact::money(Exact::of((string) $data['amount']));

        try {
            DB::transaction(function () use ($invoice, $data, $qty, $rate, $amount, $request, $bills) {
                $invoice->extraLines()->create(['agency_id' => $invoice->agency_id, 'description' => $data['description'], 'quantity' => $qty ?? ($rate !== null ? '1' : null),
                    'rate' => $rate, 'amount' => $amount, 'created_by' => $request->user()->id]);
                $bills->refresh($invoice);
            });
        } catch (RuntimeException $e) {
            return back()->withErrors(['invoice' => $e->getMessage()]);
        }
        Activity::log('updated', $invoice, [], "Line added to bill {$invoice->invoice_no}: {$data['description']} ₹{$amount}", section: 'Bills', label: $invoice->invoice_no);

        return redirect()->route('invoices.show', $invoice)->with('status', "Line added: {$data['description']} ₹".number_format((float) $amount, 2).'. Bill amount now ₹'.number_format((float) $invoice->fresh()->rounded_total, 2).'.');
    }

    public function destroyLine(Request $request, Invoice $invoice, InvoiceExtraLine $line, DirectBill $bills): RedirectResponse
    {
        Gate::authorize('billing');
        abort_unless($invoice->direct && $line->invoice_id === $invoice->id, 404);
        if ($invoice->status === 'paid') {
            return back()->withErrors(['invoice' => "Bill {$invoice->invoice_no} is paid, so nothing can be removed."]);
        }
        try {
            DB::transaction(function () use ($invoice, $line, $bills) {
                $line->delete();
                $bills->refresh($invoice);
            });
        } catch (RuntimeException $e) {
            return back()->withErrors(['invoice' => $e->getMessage()]);
        }
        Activity::log('updated', $invoice, [], "Line removed from bill {$invoice->invoice_no}: {$line->description} ₹{$line->amount}", section: 'Bills', label: $invoice->invoice_no);

        return redirect()->route('invoices.show', $invoice)->with('status', "Line removed: {$line->description}.");
    }

    public function details(Request $request, Invoice $invoice): RedirectResponse
    {
        Gate::authorize('billing');
        abort_unless($invoice->direct, 404);
        $data = $request->validate([
            'invoice_date' => ['nullable', 'date'],
            'period_from' => ['required', 'date'],
            'period_to' => ['required', 'date', 'after_or_equal:period_from', 'before_or_equal:'.\Carbon\CarbonImmutable::parse((string) $request->input('period_from', 'now'))->addDays(62)->toDateString()],
            'ref_no' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9\/\-\.\(\)_ ]+$/'],
        ], ['period_to.after_or_equal' => 'The period must end on or after the day it starts.', 'period_to.before_or_equal' => 'A bill period can be at most about two months.']);
        if ($invoice->status === 'paid') {
            return back()->withErrors(['invoice' => "Bill {$invoice->invoice_no} is paid, so it cannot be changed."]);
        }
        $invoice->update(array_filter(['invoice_date' => $data['invoice_date'] ?? null], fn ($v) => $v !== null) + [
            'period_from' => $data['period_from'], 'period_to' => $data['period_to'], 'ref_no' => trim((string) ($data['ref_no'] ?? '')) ?: null,
        ]);

        return redirect()->route('invoices.show', $invoice)->with('status', 'Bill details saved.'.($invoice->status === 'submitted' ? ' It is already with the client: send the corrected PDF.' : ''));
    }
}
