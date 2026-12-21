<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\AttendanceSheet;
use App\Models\Client;
use App\Models\GemContract;
use App\Models\GeneratedDocument;
use App\Models\Invoice;
use App\Models\Project;
use App\Services\Billing\InvoiceGenerator;
use App\Services\Billing\TaxInvoiceBuilder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class InvoiceController extends Controller
{
    // Two levels only (owner, 19 Nov 2026): the maker sends the bill to the owner; no internal "Approve" step any more.
    // Bills already marked approved simply continue to submitted.
    private const NEXT = ['draft' => 'submitted', 'approved' => 'submitted', 'submitted' => 'paid'];

    public function index(Request $request): View
    {
        // Opens on last month (owner, 2 Dec 2026: in December show November, in January December). "Any month" in the
        // picker sends an empty month and still shows every month.
        if (! $request->has('month')) {
            $request->merge(['month' => \App\Support\WorkingMonth::key()]);
        }
        $agencyId = $request->integer('agency') ?: null;
        $clientId = $request->integer('client') ?: null;
        // Project In-charge / Post / bill number (owner, 21 Dec 2026).
        $extraIds = \App\Support\Filters\ExtraFilters::projectIds($request);
        $billNo = $request->string('q')->trim()->value();
        $filtered = Invoice::query()
            ->when($agencyId, fn ($q) => $q->whereHas('contract', fn ($c) => $c->where('agency_id', $agencyId)))
            ->when($clientId, fn ($q) => $q->whereHas('contract', fn ($c) => $c->where('client_id', $clientId)))
            ->when($request->integer('contract'), fn ($q, $id) => $q->where('gem_contract_id', $id))
            ->when($request->integer('project'), fn ($q, $id) => $q->where('project_id', $id))
            ->when($extraIds !== null, fn ($q) => $q->whereIn('project_id', $extraIds))
            ->when($billNo, fn ($q, $b) => $q->where('invoice_no', 'like', '%'.$b.'%'))
            // "Not paid" (owner, 8 Dec 2026) = sent to the client and not yet paid.
            ->when($request->string('status')->value(), fn ($q, $s) => $s === 'unpaid' ? $q->whereIn('invoices.status', ['approved', 'submitted']) : $q->where('invoices.status', $s))
            ->when($request->input('month'), fn ($q, $m) => $q->where('invoices.month', $m.'-01'));

        // Counts for the status tabs: the same filters, any status (owner, 26 Nov 2026).
        $statusCounts = Invoice::query()
            ->when($agencyId, fn ($q) => $q->whereHas('contract', fn ($c) => $c->where('agency_id', $agencyId)))
            ->when($clientId, fn ($q) => $q->whereHas('contract', fn ($c) => $c->where('client_id', $clientId)))
            ->when($request->integer('contract'), fn ($q, $id) => $q->where('gem_contract_id', $id))
            ->when($request->integer('project'), fn ($q, $id) => $q->where('project_id', $id))
            ->when($extraIds !== null, fn ($q) => $q->whereIn('project_id', $extraIds))
            ->when($billNo, fn ($q, $b) => $q->where('invoice_no', 'like', '%'.$b.'%'))
            ->when($request->input('month'), fn ($q, $m) => $q->where('month', $m.'-01'))
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        // One block per agency and client, then grouped by GeM contract, bills in serial order (owner, 22 Nov 2026):
        // SW/001/26-27(HTA), SW/001/26-27(NTM), SW/002/26-27(…), …
        $agencyName = Agency::query()->select('name')->whereColumn('agencies.id', 'invoices.agency_id');
        $clientName = Client::query()->select('clients.name')->join('gem_contracts', 'gem_contracts.client_id', '=', 'clients.id')
            ->whereColumn('gem_contracts.id', 'invoices.gem_contract_id');
        // Work order groups follow the serial of their first bill (the group with SW/001 first, then SW/002, …).
        $firstNo = Invoice::query()->from('invoices as first_bills')->selectRaw('min(first_bills.invoice_no)')->whereColumn('first_bills.gem_contract_id', 'invoices.gem_contract_id');
        $sorted = fn () => (clone $filtered)->orderByRaw('agency_id is null')->orderBy($agencyName)->orderBy($clientName)
            ->orderBy($firstNo)->orderBy('gem_contract_id')->orderBy('invoice_no')->orderBy('id');
        $invoices = $sorted()->with(['project', 'contract.agency', 'contract.client', 'lines' => fn ($q) => $q->orderBy('id')])->withCount('lines')->paginate(50)->withQueryString();
        $blockTotals = (clone $filtered)->groupBy('agency_id')
            ->selectRaw("agency_id, count(*) as bills, sum(rounded_total) as billed, sum(case when status in ('approved','submitted') then rounded_total else 0 end) as unpaid")
            ->get()->keyBy('agency_id');
        $clientTotals = (clone $filtered)->join('gem_contracts', 'gem_contracts.id', '=', 'invoices.gem_contract_id')->groupBy('gem_contracts.client_id')
            ->selectRaw("gem_contracts.client_id, count(*) as bills, sum(invoices.rounded_total) as billed, sum(case when invoices.status in ('approved','submitted') then invoices.rounded_total else 0 end) as unpaid")
            ->get()->keyBy('client_id');
        // Column totals per work order and for everything listed (owner, 22 Nov 2026).
        $sums = 'count(*) as bills, sum((select count(*) from invoice_lines where invoice_lines.invoice_id = invoices.id)) as staff, sum(wages) as wages, sum(epf) as epf, sum(esic) as esic, sum(service_charge) as service_charge, sum(taxable) as taxable, '
            .'sum(cgst) as cgst, sum(sgst) as sgst, sum(igst) as igst, sum(total) as total, sum(rounded_total) as billed';
        $contractTotals = (clone $filtered)->groupBy('gem_contract_id')->selectRaw('gem_contract_id, '.$sums)->get()->keyBy('gem_contract_id');
        $grandTotal = (clone $filtered)->selectRaw($sums)->first();
        $carriedAgency = $invoices->onFirstPage() ? false
            : $sorted()->skip(($invoices->currentPage() - 1) * $invoices->perPage() - 1)->take(1)->value('agency_id');

        $ready = AttendanceSheet::query()->where('status', 'locked')->doesntHave('invoice')
            ->with('project.contract.agency', 'project.contract.client')->orderByDesc('month')->get();

        // Months still being filled in, so an empty Bills page says what is holding bills up.
        $drafts = AttendanceSheet::query()->where('status', 'draft')
            ->with('project.contract.agency', 'project.contract.client')->orderByDesc('month')->limit(20)->get();

        return view('invoices.index', [
            'invoices' => $invoices, 'ready' => $ready, 'drafts' => $drafts, 'blockTotals' => $blockTotals, 'carriedAgency' => $carriedAgency, 'clientTotals' => $clientTotals, 'contractTotals' => $contractTotals, 'grandTotal' => $grandTotal, 'statusCounts' => $statusCounts,
            'agencies' => Agency::query()->orderBy('name')->get(),
            'clients' => Client::query()->with('agency')->orderBy('name')->get(),
            'agencyId' => $agencyId, 'clientId' => $clientId,
            'contracts' => GemContract::query()->with('client:id,name,short_code')->orderBy('bid_no')->orderBy('contract_no')->get(['id', 'agency_id', 'client_id', 'bid_no', 'contract_no']),
            'allProjects' => Project::query()->with('contract:id,agency_id,client_id')->orderBy('name')->get(['id', 'gem_contract_id', 'name', 'pi_name']),
        ]);
    }

    public function store(Request $request, InvoiceGenerator $generator): RedirectResponse
    {
        Gate::authorize('billing');
        $data = $request->validate(['attendance_sheet_id' => ['required', new \App\Rules\ExistsInMyAgency(\App\Models\AttendanceSheet::class)]]);
        $sheet = AttendanceSheet::query()->findOrFail($data['attendance_sheet_id']);
        if (! app(\App\Services\Approvals\Approvals::class)->cleared('attendance', $sheet)) {
            return back()->withErrors(['invoice' => 'The attendance of this month is not approved by the owner yet. The sub-bill is made automatically once it is approved.']);
        }
        try {
            $invoice = $generator->generate($sheet, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['invoice' => $e->getMessage()]);
        }

        return redirect()->route('invoices.show', $invoice)->with('status', "Bill {$invoice->invoice_no} created as a draft.");
    }

    /** Works one draft or approved bill out again with today's rules (and its draft tax invoice, if any). */
    public function recalculate(Request $request, Invoice $invoice, InvoiceGenerator $generator): RedirectResponse
    {
        Gate::authorize('billing');
        try {
            [$old, $new] = $generator->recalculate($invoice, $request->user());
        } catch (RuntimeException $e) {
            return back()->withErrors(['invoice' => $e->getMessage()]);
        }
        \App\Support\Activity\Activity::log('updated', $invoice, [], "Recalculated with current rules: ₹{$old} → ₹{$new}", section: 'Sub-bills');

        return redirect()->route('invoices.show', $invoice)->with('status', "Bill {$invoice->fresh()->invoice_no} recalculated: ₹".number_format((float) $old, 2).' → ₹'.number_format((float) $new, 2).'.');
    }

    /** Recalculates every open bill (draft / approved) made under the old rules, in the user's own agency. */
    public function recalculateOutdated(Request $request, InvoiceGenerator $generator): RedirectResponse
    {
        Gate::authorize('billing');
        $done = $skipped = [];
        foreach (InvoiceGenerator::outdated()->get() as $invoice) {
            try {
                [$old, $new] = $generator->recalculate($invoice, $request->user());
                \App\Support\Activity\Activity::log('updated', $invoice, [], "Recalculated with current rules: ₹{$old} → ₹{$new}", section: 'Sub-bills');
                $done[] = $invoice->fresh()->invoice_no;
            } catch (RuntimeException $e) {
                $skipped[] = $e->getMessage();
            }
        }
        $taxes = [];
        foreach (TaxInvoiceBuilder::outdated()->get() as $tax) {
            try {
                [$oldNo, $newNo, $oldTotal, $newTotal] = app(TaxInvoiceBuilder::class)->refresh($tax);
                \App\Support\Activity\Activity::log('updated', $tax, [], "Recalculated with current rules: {$oldNo} ₹{$oldTotal} → {$newNo} ₹{$newTotal}", section: 'Tax invoices');
                $taxes[] = "{$oldNo} → {$newNo}";
            } catch (RuntimeException $e) {
                $skipped[] = $e->getMessage();
            }
        }
        $msg = count($done).' '.\Illuminate\Support\Str::plural('bill', count($done)).' recalculated with the current rules'.($done ? ': '.implode(', ', $done) : '').'.'
            .($taxes ? ' Tax invoices renumbered: '.implode(', ', $taxes).'.' : '');

        $response = back()->with('status', $msg);

        return $skipped ? $response->withErrors(['invoice' => implode(' ', $skipped)]) : $response;
    }

    public function show(Invoice $invoice): View
    {
        $invoice->load('lines', 'project', 'contract.agency', 'contract.client', 'sheet', 'taxInvoice');

        return view($invoice->direct ? 'invoices.direct' : 'invoices.show', compact('invoice'));
    }

    public function status(Request $request, Invoice $invoice): RedirectResponse
    {
        $next = self::NEXT[$invoice->status] ?? null;
        $data = $request->validate([
            'status' => ['required', Rule::in([$next])],
            'paid_on' => ['required_if:status,paid', 'nullable', 'date'],
        ]);
        Gate::authorize($data['status'] === 'approved' ? 'approve-invoice' : 'billing');
        // Security audit M3 (owner, 26 Nov 2026): Paid locks the bill for good, so only a Super Admin marks it by hand.
        if ($data['status'] === 'paid' && ! \App\Services\Approvals\Approvals::canApprove($request->user())) {
            return back()->withErrors(['status' => 'Only a Super Admin can mark a bill paid. Enter the payment under Payments received instead (a Super Admin approves it, then the bill turns Paid).']);
        }
        if ($data['status'] === 'submitted' && ! app(\App\Services\Approvals\Approvals::class)->cleared('sub_bill', $invoice)) {
            return back()->withErrors(['invoice' => 'The owner has not approved this sub-bill yet. Use "Send for approval" first.']);
        }

        $invoice->forceFill(array_filter([
            'status' => $data['status'],
            'approved_by' => $data['status'] === 'approved' ? $request->user()->id : null,
            'approved_at' => $data['status'] === 'approved' ? now() : null,
            'paid_on' => $data['paid_on'] ?? null,
        ], fn ($v) => $v !== null))->save();

        return back()->with('status', 'Bill marked '.Invoice::STATUSES[$data['status']].'.');
    }

    /**
     * Undo submit (owner, 6 Dec 2026): a Super Admin moves a sub-bill submitted by mistake back to Draft, with the same
     * number and amounts. Refused when a payment is entered against it or when its tax invoice is not a draft.
     */
    public function undoSubmit(Request $request, Invoice $invoice): RedirectResponse
    {
        Gate::authorize('maker-change');   // Accounts makers and Super Admins (owner, 7 Dec 2026)
        $data = $request->validate(['reason' => ['required', 'string', 'max:300'], 'confirm' => ['required', 'string']],
            ['reason.required' => 'Write why the submit is being undone.']);
        if (strtoupper(trim($data['confirm'])) !== 'UNDO') {
            return back()->withErrors(['undo' => 'Type UNDO to confirm.']);
        }
        if ($invoice->status !== 'submitted') {
            return back()->withErrors(['undo' => 'Only a submitted sub-bill can be moved back to Draft.']);
        }
        if (\App\Models\PaymentReceiptLine::query()->withoutGlobalScopes()->where('invoice_id', $invoice->id)->exists()) {
            return back()->withErrors(['undo' => 'A payment received is entered against this sub-bill, so the submit cannot be undone. A Super Admin must delete that payment first.']);
        }
        if ($invoice->taxInvoice && $invoice->taxInvoice->status !== 'draft') {
            return back()->withErrors(['undo' => 'This sub-bill is in tax invoice '.$invoice->taxInvoice->number.', which is '.strtolower(\App\Models\TaxInvoice::STATUSES[$invoice->taxInvoice->status] ?? $invoice->taxInvoice->status).'. Undo the submit of the tax invoice instead.']);
        }
        $invoice->forceFill(['status' => 'draft'])->save();
        \App\Support\Activity\Activity::log('status', $invoice, ['status' => ['submitted', 'draft']], 'Submit undone: back to Draft. Reason: '.$data['reason'], section: 'Sub-bills', label: $invoice->invoice_no);

        return back()->with('status', "Sub-bill {$invoice->invoice_no} is back to Draft (same number and amounts). Submit it again when it is due.");
    }

    /**
     * Submission date of an agency's month (owner, 3 Dec 2026): the date printed on every sub-bill, covering letter, tax
     * invoice and forwarding letter of that month. Saving it sets it on all the month's bills that are not paid
     * (draft, approved and submitted); paid bills keep their date. Bills made later that month take it too.
     */
    public function submissionDate(Request $request): RedirectResponse
    {
        Gate::authorize('edit-bill-number');
        $data = $request->validate([
            'agency' => ['required', new \App\Rules\ExistsInMyAgency(\App\Models\Agency::class)],
            'month' => ['required', 'date_format:Y-m'],
            'date' => ['required', 'date'],
        ], ['date.required' => 'Choose the date the bills go to the client.']);
        $month = \Carbon\CarbonImmutable::createFromFormat('!Y-m', $data['month']);
        $date = \Carbon\CarbonImmutable::parse($data['date'])->toDateString();
        $agency = \App\Models\Agency::query()->findOrFail($data['agency']);
        \App\Models\SubmissionDate::query()->updateOrCreate(['agency_id' => $agency->id, 'month' => $month->toDateString()], ['date' => $date, 'set_by' => $request->user()->id]);
        // Bills of projects whose salary is marked paid keep their date (locked, owner 14 Dec 2026).
        $locked = \App\Services\Payroll\SalaryLock::paidProjectIds($agency->id, $month);
        $bills = Invoice::query()->where('agency_id', $agency->id)->where('month', $month->toDateString())->where('status', '!=', 'paid')
            ->when($locked, fn ($q) => $q->whereNotIn('project_id', $locked))->update(['invoice_date' => $date]);
        $taxes = \App\Models\TaxInvoice::query()->where('agency_id', $agency->id)->where('month', $month->toDateString())->where('status', '!=', 'paid')
            ->when($locked, fn ($q) => $q->whereDoesntHave('subBills', fn ($b) => $b->whereIn('project_id', $locked)))->update(['invoice_date' => $date]);
        $shown = \Carbon\CarbonImmutable::parse($date)->format('d/m/Y');
        \App\Support\Activity\Activity::log('updated', null, [], "Submission date of {$agency->name}, {$month->format('F Y')} set to {$shown}: {$bills} sub-bills and {$taxes} tax invoices (not paid) now dated {$shown}", section: 'Sub-bills', label: $agency->code.' '.$month->format('M Y'));

        return back()->with('status', "Submission date {$shown} set for {$agency->name}, {$month->format('F Y')}: {$bills} sub-bills and {$taxes} tax invoices now carry it on their PDFs (paid bills keep their date).");
    }

    /** Change the sub-bill number by hand (owner, 1 Dec 2026): Accounts of the agency and Super Admins, any status. */
    public function renumber(Request $request, Invoice $invoice): RedirectResponse
    {
        Gate::authorize('edit-bill-number');
        $sent = in_array($invoice->status, ['submitted', 'paid'], true);
        $data = $request->validate([
            'invoice_no' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Za-z0-9\/()._ -]+$/',
                Rule::unique('invoices', 'invoice_no')->where('agency_id', $invoice->agency_id)->ignore($invoice->id)],
            'confirm_sent' => [$sent ? 'accepted' : 'nullable'],
        ], [
            'invoice_no.regex' => 'Use letters, digits and / ( ) - . _ only.',
            'invoice_no.unique' => 'Another sub-bill of this agency already has this number.',
            'confirm_sent.accepted' => 'This bill is already with the client: tick the box to confirm the change.',
        ]);
        $new = trim(preg_replace('/\s+/', ' ', $data['invoice_no']));
        if ($new === $invoice->invoice_no) {
            return back()->with('status', 'The number is unchanged.');
        }
        $old = $invoice->invoice_no;
        $invoice->forceFill(['invoice_no' => $new, 'number_set_by_hand' => true])->save();
        \App\Support\Activity\Activity::log('updated', $invoice, [], "Sub-bill number changed by hand: {$old} → {$new} (status {$invoice->status})", section: 'Sub-bills', label: $new);

        return back()->with('status', "Sub-bill number changed from {$old} to {$new}.".($sent ? ' Send the client the corrected PDF.' : ''));
    }

    /** Put a sub-bill back into its work order's tax invoice for the month, e.g. after "Unlock to correct" (owner, 8 Dec 2026). */
    public function addToTaxInvoice(Request $request, Invoice $invoice): RedirectResponse
    {
        Gate::authorize('billing');
        $tax = \App\Services\Billing\TaxInvoiceBuilder::homeFor($invoice);
        if (! $tax) {
            return back()->withErrors(['invoice' => 'There is no unpaid tax invoice of this work order and month to put it in. Use Make tax invoice.']);
        }
        try {
            [$old, $new] = app(\App\Services\Billing\TaxInvoiceBuilder::class)->addBack($tax, $invoice);
        } catch (RuntimeException $e) {
            return back()->withErrors(['invoice' => $e->getMessage()]);
        }
        \App\Support\Activity\Activity::log('updated', $tax, [], "Sub-bill {$invoice->invoice_no} put back into tax invoice {$tax->number} (₹{$old} → ₹{$new})", section: 'Tax invoices', label: $tax->number);

        return redirect()->route('tax-invoices.show', $tax)->with('status', "Sub-bill {$invoice->invoice_no} added to tax invoice {$tax->number}: total ₹{$old} → ₹{$new}."
            .($tax->status === 'submitted' ? ' It was already submitted: send the client the corrected PDF.' : ''));
    }

    public function destroy(Request $request, Invoice $invoice): RedirectResponse
    {
        Gate::authorize('billing');
        if (\App\Models\PaymentReceiptLine::query()->withoutGlobalScopes()->where('invoice_id', $invoice->id)->exists()) {
            return back()->withErrors(['invoice' => 'A payment received is entered against this sub-bill. Delete that payment first (it must not be approved).'])->with('delete_fix', \App\Support\SafeDelete::fixes($invoice));
        }
        // Accounts makers and Super Admins (owner, 7 Dec 2026; Super Admin only since 17 Nov): any bill that is not paid,
        // with remarks; it is taken out of its tax invoice first (the tax invoice is worked out again, or deleted if empty).
        if (Gate::allows('maker-change') && ($invoice->status !== 'draft' || $invoice->tax_invoice_id)) {
            if ($invoice->status === 'paid') {
                return back()->withErrors(['invoice' => 'Paid bills cannot be deleted.']);
            }
            $reason = trim((string) $request->input('reason'));
            if (mb_strlen($reason) < 5 && ! $request->user()->isSuperAdmin()) {
                return back()->withErrors(['invoice' => 'Write why the sub-bill is deleted (at least 5 letters).']);
            }
            try {
                $released = app(\App\Services\Billing\TaxInvoiceBuilder::class)->release($invoice);
            } catch (RuntimeException $e) {
                return back()->withErrors(['invoice' => $e->getMessage()]);
            }
            $note = "Sub-bill deleted: {$invoice->invoice_no} (₹{$invoice->rounded_total}, {$invoice->status})".($released ? "; {$released}" : '').($reason !== '' ? '. Reason: '.mb_substr($reason, 0, 300) : '');
            $invoice->lines()->delete();
            $invoice->delete();
            \App\Support\Activity\Activity::log('deleted', null, [], $note, section: 'Sub-bills', label: $invoice->invoice_no);

            return redirect()->route('invoices.index')->with('status', $note.'. The attendance month stays locked; make the bill again or reset the month.');
        }
        if ($invoice->status !== 'draft') {
            return back()->withErrors(['invoice' => 'Only draft bills can be deleted.']);
        }
        if ($invoice->tax_invoice_id) {
            return back()->withErrors(['invoice' => 'This sub-bill is in a tax invoice. Delete the draft tax invoice first.'])->with('delete_fix', \App\Support\SafeDelete::fixes($invoice));
        }
        $invoice->delete();

        return redirect()->route('invoices.index')->with('status', 'Draft bill deleted. The same number is used when the bill is made again.');
    }

    public function pdf(Invoice $invoice): Response
    {
        // A direct bill (Z Plus work order with pay rules) is the tax invoice itself, in the owner's TAX INVOICE format.
        return \App\Support\Documents\Document::respond($invoice->direct ? 'pdf.direct-bill' : 'pdf.invoice', self::pdfData($invoice), str_replace('/', '-', $invoice->invoice_no).'.pdf');
    }

    public function coveringLetter(Invoice $invoice): Response
    {
        GeneratedDocument::query()->firstOrCreate(
            ['type' => 'covering_letter', 'documentable_type' => Invoice::class, 'documentable_id' => $invoice->id],
            ['number' => $invoice->invoice_no, 'created_by' => auth()->id()],
        );

        return \App\Support\Documents\Document::respond('pdf.covering-letter', self::pdfData($invoice), 'covering-letter-'.str_replace('/', '-', $invoice->invoice_no).'.pdf');
    }

    /** Direct bill (= tax invoice) as an Excel file (owner, 9 Dec 2026): same rows and figures as the PDF. Admin / Accounts. */
    public function excel(Invoice $invoice): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        \Illuminate\Support\Facades\Gate::authorize('billing');
        abort_unless($invoice->direct, 404);
        $book = \App\Services\Billing\InvoiceExcel::directBill($invoice);

        return response()->streamDownload(fn () => (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output'),
            \App\Services\Billing\InvoiceExcel::fileName($invoice->invoice_no, 'bill'),
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    public static function pdfData(Invoice $invoice): array
    {
        $invoice->load('lines', 'project.incharge', 'contract.agency', 'contract.client');

        return ['invoice' => $invoice, 'agency' => $invoice->contract->agency, 'client' => $invoice->contract->client, 'project' => $invoice->project, 'contract' => $invoice->contract];
    }
}
