<?php

namespace App\Services\Payments;

use App\Models\Invoice;
use App\Models\PaymentReceiptLine;
use App\Models\TaxInvoice;
use App\Support\Exact;
use Illuminate\Support\Collection;

/**
 * Payments against each sub-bill of a tax invoice (owner, 22 Dec 2026): shown on the tax invoice page and printed in the
 * separate "Payment status" PDF (the official tax invoice PDF is never changed). Approved payments count as received;
 * payments still waiting for approval are listed but not counted.
 *
 * States: paid (received in full, or marked paid), waiting (entered in full, waiting for approval), part (some received),
 * due (nothing received).
 */
class TaxPaymentStatus
{
    /**
     * @return array{rows: Collection<int, array{bill: Invoice, lines: Collection, state: string, got: float, deducted: float, due: float}>, total: float, got: float, deducted: float, due: float}
     */
    public static function for(TaxInvoice $tax, bool $approvedOnly = false): array
    {
        $bills = $tax->subBills;
        // $approvedOnly: the client's view (owner, 30 Dec 2026) never shows payments still waiting for the agency's approval.
        $lines = PaymentReceiptLine::query()->whereIn('invoice_id', $bills->pluck('id'))
            ->whereHas('receipt', fn ($q) => $q->whereIn('status', $approvedOnly ? ['approved'] : ['approved', 'pending']))
            ->with('receipt:id,mode,utr_no,cheque_no,transfer_date,cheque_date,credit_date,status')->get()
            ->sortBy(fn ($l) => $l->receipt->credit_date?->format('Y-m-d').'-'.$l->id)->groupBy('invoice_id');
        $tol = Exact::of(Receipts::TOLERANCE);

        $rows = $bills->map(function (Invoice $b) use ($lines, $tol) {
            $ls = $lines->get($b->id, collect());
            $approved = $ls->filter(fn ($l) => $l->receipt->status === 'approved');
            $sum = fn (Collection $c, string $how) => $c->reduce(fn ($x, $l) => $x->plus(Exact::of($l->{$how}())), Exact::zero());
            $settled = $sum($approved, 'settled');
            $entered = $sum($ls, 'settled');
            $total = Exact::of((string) $b->rounded_total);
            $left = $total->minus($settled);
            $state = $b->status === 'paid' || ! $left->isGreaterThan($tol) ? 'paid'
                : (! $total->minus($entered)->isGreaterThan($tol) ? 'waiting' : ($settled->isGreaterThan(Exact::zero()) ? 'part' : 'due'));
            $received = $approved->reduce(fn ($x, $l) => $x->plus(Exact::of((string) $l->received)), Exact::zero());

            return ['bill' => $b, 'lines' => $ls, 'state' => $state, 'got' => (float) Exact::money($received),
                'deducted' => (float) Exact::money($settled->minus($received)),
                'due' => $state === 'paid' || $left->isNegative() ? 0.0 : (float) Exact::money($left)];
        })->values();

        return ['rows' => $rows, 'total' => (float) $bills->sum(fn ($b) => (float) $b->rounded_total),
            'got' => $rows->sum('got'), 'deducted' => $rows->sum('deducted'), 'due' => $rows->sum('due')];
    }

    /** "NEFT SBIN… " / "Cheque 123456" for a receipt. */
    public static function reference($receipt): string
    {
        $mode = \App\Models\PaymentReceipt::MODES[$receipt->mode] ?? strtoupper((string) $receipt->mode);

        return trim($mode.' '.($receipt->utr_no ?: $receipt->cheque_no));
    }

    public const LABELS = ['paid' => 'Received in full', 'waiting' => 'Entered · waiting for approval', 'part' => 'Part received', 'due' => 'Not received'];
}
