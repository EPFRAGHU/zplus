<?php

namespace App\Services\Billing;

use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\TaxInvoiceController;
use App\Models\Invoice;
use App\Models\SignedDocument;
use App\Models\TaxInvoice;
use App\Support\Codes;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/**
 * The PDF files of a bill, for e-mails and the GeM bill pack: the DSC-signed copy when one was uploaded after the
 * bill's last change, otherwise generated now (marked unsigned). Each file: ['name' => ..., 'data' => ..., 'signed' => bool].
 */
final class DocumentFiles
{
    public function subBill(Invoice $invoice): array
    {
        return $this->signedOr(SignedDocument::latestFor('sub_bill', invoiceId: $invoice->id), $invoice->updated_at, Codes::fileSafe($invoice->invoice_no).'.pdf',
            fn () => Pdf::loadView('pdf.invoice', InvoiceController::pdfData($invoice))->setPaper('a4')->output());
    }

    public function coveringLetter(Invoice $invoice): array
    {
        return ['name' => 'covering-letter-'.Codes::fileSafe($invoice->invoice_no).'.pdf', 'signed' => false,
            'data' => Pdf::loadView('pdf.covering-letter', InvoiceController::pdfData($invoice))->setPaper('a4')->output()];
    }

    public function taxInvoice(TaxInvoice $tax): array
    {
        return $this->signedOr(SignedDocument::latestFor('tax_invoice', taxInvoiceId: $tax->id), $tax->updated_at, 'tax-invoice-'.Codes::fileSafe($tax->number).'.pdf',
            fn () => Pdf::loadView('pdf.tax-invoice', TaxInvoiceController::pdfData($tax))->setPaper('a4')->output());
    }

    /** Forwarding letter of a tax invoice (owner, 1 Dec 2026); not DSC-signed, like the sub-bill covering letter. */
    public function taxForwardingLetter(TaxInvoice $tax): array
    {
        return ['name' => 'forwarding-letter-'.Codes::fileSafe($tax->number).'.pdf', 'signed' => false,
            'data' => Pdf::loadView('pdf.tax-forwarding-letter', TaxInvoiceController::pdfData($tax))->setPaper('a4')->output()];
    }

    /**
     * Payment status of a tax invoice for the client (owner, 30 Dec 2026): approved payments only, as in the client view;
     * a statement, not a signed document.
     */
    public function taxPaymentStatus(TaxInvoice $tax): array
    {
        $tax->loadMissing('agency', 'client', 'contract', 'subBills.project');
        $tax->setRelation('subBills', $tax->subBills->sortBy('id')->values());

        return ['name' => 'payment-status-'.Codes::fileSafe($tax->number).'.pdf', 'signed' => false,
            'data' => Pdf::loadView('pdf.tax-payment-status', ['tax' => $tax, 'agency' => $tax->agency, 'client' => $tax->client,
                's' => \App\Services\Payments\TaxPaymentStatus::for($tax, approvedOnly: true)])->setPaper('a4', 'landscape')->output()];
    }

    public function isSigned(?SignedDocument $signed, $changedAt): bool
    {
        return $signed !== null && ! ($changedAt && $changedAt->gt($signed->created_at)) && Storage::disk('local')->exists($signed->path);
    }

    private function signedOr(?SignedDocument $signed, $changedAt, string $name, callable $generate): array
    {
        return $this->isSigned($signed, $changedAt)
            ? ['name' => $name, 'data' => Storage::disk('local')->get($signed->path), 'signed' => true]
            : ['name' => $name, 'data' => $generate(), 'signed' => false];
    }
}
