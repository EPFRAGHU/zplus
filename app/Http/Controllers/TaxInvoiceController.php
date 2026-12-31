<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\Client;
use App\Models\GemContract;
use App\Models\PaymentReceiptLine;
use App\Models\TaxInvoice;
use App\Services\Billing\TaxInvoiceBuilder;
use App\Support\Exact;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class TaxInvoiceController extends Controller
{
    private const NEXT = ['draft' => 'submitted', 'submitted' => 'paid'];

    public function __construct(private readonly TaxInvoiceBuilder $builder) {}

    public function index(Request $request): View
    {
        // Opens on last month, like Sub-bills (owner, 2 Dec 2026); "Any month" in the picker (empty) shows every month.
        if (! $request->has('month')) {
            $request->merge(['month' => \App\Support\WorkingMonth::key()]);
        }
        $agencyId = $request->integer('agency') ?: null;
        $clientId = $request->integer('client') ?: null;
        // Work order / project / Project In-charge / post / number (owner, 21 Dec 2026): a tax invoice is listed when one
        // of its sub-bills is of the chosen project (or of a project of the PI / with that post).
        $contractId = $request->integer('contract') ?: null;
        $projectId = $request->integer('project') ?: null;
        $extraIds = \App\Support\Filters\ExtraFilters::projectIds($request);
        $number = $request->string('q')->trim()->value();
        $narrow = fn ($q) => $q->when($contractId, fn ($q, $id) => $q->where('gem_contract_id', $id))
            ->when($projectId, fn ($q, $id) => $q->whereHas('subBills', fn ($b) => $b->where('project_id', $id)))
            ->when($extraIds !== null, fn ($q) => $q->whereHas('subBills', fn ($b) => $b->whereIn('project_id', $extraIds)))
            ->when($number, fn ($q, $n) => $q->where('number', 'like', '%'.$n.'%'));
        $taxInvoices = TaxInvoice::query()->tap($narrow)->with(['agency', 'client', 'subBills' => fn ($q) => $q->with('project:id,code,name')->orderBy('invoice_no')])->withCount('subBills')
            ->when($agencyId, fn ($q) => $q->where('agency_id', $agencyId))
            ->when($clientId, fn ($q) => $q->where('client_id', $clientId))
            ->when($request->input('month'), fn ($q, $m) => $q->where('month', $m.'-01'))
            ->when($request->string('status')->value(), fn ($q, $s) => $s === 'unpaid' ? $q->whereNotIn('status', ['draft', 'paid']) : $q->where('status', $s))
            ->get()
            // Serial order within each agency and client (owner, 22 Nov 2026): SW/001/26-27, SW/002/26-27, …
            ->sortBy([fn ($a, $b) => strcmp($a->agency->name, $b->agency->name), fn ($a, $b) => strcmp($a->client->name, $b->client->name),
                fn ($a, $b) => strnatcmp($a->number, $b->number)])->values();

        // Received so far (+ deductions, approved receipts only) and still due per sent, unpaid tax invoice, sub-bill by
        // sub-bill as on its own page ("Still due"); one query (owner, 22 Dec 2026: part-paid invoices counted in full before).
        $open = $taxInvoices->whereNotIn('status', ['draft', 'paid']);
        $settledByBill = PaymentReceiptLine::query()->whereIn('invoice_id', $open->flatMap(fn ($t) => $t->subBills->pluck('id'))->all())
            ->whereHas('receipt', fn ($q) => $q->where('status', 'approved'))->get()
            ->groupBy('invoice_id')->map(fn ($lines) => $lines->reduce(fn ($c, $l) => $c->plus(Exact::of($l->settled())), Exact::zero()));
        $money = $open->mapWithKeys(function ($t) use ($settledByBill) {
            $got = $t->subBills->reduce(fn ($c, $b) => $c->plus($settledByBill[$b->id] ?? Exact::zero()), Exact::zero());
            $due = $t->subBills->reduce(fn ($c, $b) => $c->plus(Exact::of((string) $b->rounded_total)), Exact::zero())->minus($got);

            return [$t->id => ['received' => (float) Exact::money($got), 'due' => (float) Exact::money($due)]];
        });

        // Counts for the status tabs: the same filters, any status (owner, 26 Nov 2026).
        $statusCounts = TaxInvoice::query()->tap($narrow)
            ->when($agencyId, fn ($q) => $q->where('agency_id', $agencyId))
            ->when($clientId, fn ($q) => $q->where('client_id', $clientId))
            ->when($request->input('month'), fn ($q, $m) => $q->where('month', $m.'-01'))
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');

        return view('tax-invoices.index', [
            'taxInvoices' => $taxInvoices, 'agencyId' => $agencyId, 'clientId' => $clientId, 'statusCounts' => $statusCounts, 'money' => $money,
            'agencies' => Agency::query()->orderBy('name')->get(), 'clients' => Client::query()->with('agency')->orderBy('name')->get(),
            'contracts' => GemContract::query()->orderBy('contract_no')->get(['id', 'agency_id', 'client_id', 'bid_no', 'contract_no']),
            'allProjects' => \App\Models\Project::query()->with('contract:id,agency_id,client_id')->orderBy('name')->get(['id', 'gem_contract_id', 'code', 'name', 'pi_name']),
        ]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('billing');
        $contract = $request->integer('contract') ? GemContract::query()->with('agency', 'client')->find($request->integer('contract')) : null;
        $month = $this->month($request->input('month'));

        return view('tax-invoices.create', [
            'contracts' => GemContract::query()->with('agency', 'client', 'projects')->get()
                ->sortBy(fn ($k) => $k->agency->name.'|'.$k->client->name.'|'.$k->contract_no)->values(),
            'contract' => $contract, 'month' => $month,
            'pending' => $contract ? $this->builder->pending($contract, $month) : collect(),
            'suggested' => $contract ? $this->builder->suggestNumber($contract, $month) : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('billing');
        $data = $request->validate([
            'gem_contract_id' => ['required', new \App\Rules\ExistsInMyAgency(GemContract::class)],
            'month' => ['required', 'date_format:Y-m'],
            'sub_bills' => ['required', 'array', 'min:1'],
            'sub_bills.*' => ['integer', new \App\Rules\ExistsInMyAgency(\App\Models\Invoice::class)],
            'number' => ['nullable', 'string', 'max:40'],
            'invoice_date' => ['required', 'date'],
        ], ['sub_bills.required' => 'Tick at least one sub-bill to include.']);

        try {
            $tax = $this->builder->create(GemContract::query()->findOrFail($data['gem_contract_id']), $this->month($data['month']),
                $data['sub_bills'], $request->user(), $data['number'] ?? null, $data['invoice_date']);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['sub_bills' => $e->getMessage()]);
        }

        return redirect()->route('tax-invoices.show', $tax)->with('status', "Tax invoice {$tax->number} created.");
    }

    public function show(TaxInvoice $taxInvoice): View
    {
        $data = self::pdfData($taxInvoice);

        return view('tax-invoices.show', ['tax' => $taxInvoice, 't' => $data['t']]);
    }

    public function status(Request $request, TaxInvoice $taxInvoice): RedirectResponse
    {
        Gate::authorize('billing');
        $data = $request->validate([
            'status' => ['required', Rule::in([self::NEXT[$taxInvoice->status] ?? null])],
            'paid_on' => ['required_if:status,paid', 'nullable', 'date'],
        ]);
        // Security audit M3 (owner, 26 Nov 2026): Paid locks the bills for good, so only a Super Admin marks it by hand.
        if ($data['status'] === 'paid' && ! \App\Services\Approvals\Approvals::canApprove($request->user())) {
            return back()->withErrors(['status' => 'Only a Super Admin can mark a bill paid. Enter the payment under Payments received instead (a Super Admin approves it, then the bill turns Paid).']);
        }
        if ($data['status'] === 'submitted' && ! app(\App\Services\Approvals\Approvals::class)->cleared('tax_invoice', $taxInvoice)) {
            return back()->withErrors(['tax' => 'The owner has not approved this tax invoice yet. Use "Send for approval" first.']);
        }
        $taxInvoice->forceFill(['status' => $data['status'], 'paid_on' => $data['paid_on'] ?? $taxInvoice->paid_on])->save();
        if ($data['status'] === 'paid') {
            // A paid tax invoice settles its sub-bills too.
            $taxInvoice->subBills()->update(['status' => 'paid', 'paid_on' => $data['paid_on']]);
        }

        return back()->with('status', 'Tax invoice marked '.TaxInvoice::STATUSES[$data['status']].'.');
    }

    /**
     * Undo submit (owner, 6 Dec 2026): a Super Admin moves a tax invoice submitted by mistake back to Draft, with its
     * submitted sub-bills; same numbers and amounts. Refused when a payment is entered against any of its sub-bills.
     */
    public function undoSubmit(Request $request, TaxInvoice $taxInvoice): RedirectResponse
    {
        Gate::authorize('maker-change');   // Accounts makers and Super Admins (owner, 7 Dec 2026)
        $data = $request->validate(['reason' => ['required', 'string', 'max:300'], 'confirm' => ['required', 'string']],
            ['reason.required' => 'Write why the submit is being undone.']);
        if (strtoupper(trim($data['confirm'])) !== 'UNDO') {
            return back()->withErrors(['undo' => 'Type UNDO to confirm.']);
        }
        if ($taxInvoice->status !== 'submitted') {
            return back()->withErrors(['undo' => 'Only a submitted tax invoice can be moved back to Draft.']);
        }
        $ids = $taxInvoice->subBills()->pluck('id');
        if (\App\Models\PaymentReceiptLine::query()->withoutGlobalScopes()->whereIn('invoice_id', $ids)->exists()) {
            return back()->withErrors(['undo' => 'A payment received is entered against a sub-bill of this tax invoice, so the submit cannot be undone. A Super Admin must delete that payment first.']);
        }
        $moved = \Illuminate\Support\Facades\DB::transaction(function () use ($taxInvoice) {
            $taxInvoice->forceFill(['status' => 'draft'])->save();
            $bills = $taxInvoice->subBills()->where('status', 'submitted')->get();
            foreach ($bills as $b) {
                $b->forceFill(['status' => 'draft'])->save();
            }

            return $bills->pluck('invoice_no');
        });
        \App\Support\Activity\Activity::log('status', $taxInvoice, ['status' => ['submitted', 'draft']],
            'Submit undone: back to Draft'.($moved->isNotEmpty() ? ' with sub-bills '.$moved->implode(', ') : '').'. Reason: '.$data['reason'], section: 'Tax invoices', label: $taxInvoice->number);

        return back()->with('status', "Tax invoice {$taxInvoice->number} is back to Draft".($moved->isNotEmpty() ? ' with its sub-bills ('.$moved->count().')' : '').'. Same numbers and amounts. Submit it again when it is due.');
    }

    /** Gives an unpaid tax invoice made under the old rules its work order number (SW/001/26-27) and current figures. */
    public function recalculate(TaxInvoice $taxInvoice): RedirectResponse
    {
        Gate::authorize('billing');
        try {
            [$oldNo, $newNo, $oldTotal, $newTotal] = $this->builder->refresh($taxInvoice);
        } catch (RuntimeException $e) {
            return back()->withErrors(['tax' => $e->getMessage()]);
        }
        \App\Support\Activity\Activity::log('updated', $taxInvoice, [], "Recalculated with current rules: {$oldNo} ₹{$oldTotal} → {$newNo} ₹{$newTotal}", section: 'Tax invoices');

        return redirect()->route('tax-invoices.show', $taxInvoice)->with('status', "Tax invoice {$oldNo} is now {$newNo}: ₹".number_format((float) $oldTotal, 2).' → ₹'.number_format((float) $newTotal, 2).'.');
    }

    /** Change the tax invoice number by hand (owner, 2 Dec 2026), like the sub-bill number: Accounts of the agency and Super Admins, any status. */
    public function renumber(Request $request, TaxInvoice $taxInvoice): RedirectResponse
    {
        Gate::authorize('edit-bill-number');
        $sent = in_array($taxInvoice->status, ['submitted', 'paid'], true);
        $data = $request->validate([
            'number' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Za-z0-9\/()._ -]+$/',
                Rule::unique('tax_invoices', 'number')->where('agency_id', $taxInvoice->agency_id)->ignore($taxInvoice->id)],
            'confirm_sent' => [$sent ? 'accepted' : 'nullable'],
        ], [
            'number.regex' => 'Use letters, digits and / ( ) - . _ only.',
            'number.unique' => 'Another tax invoice of this agency already has this number.',
            'confirm_sent.accepted' => 'This tax invoice is already with the client: tick the box to confirm the change.',
        ]);
        $new = trim(preg_replace('/\s+/', ' ', $data['number']));
        if ($new === $taxInvoice->number) {
            return back()->with('status', 'The number is unchanged.');
        }
        $old = $taxInvoice->number;
        $taxInvoice->forceFill(['number' => $new, 'number_set_by_hand' => true])->save();
        \App\Support\Activity\Activity::log('updated', $taxInvoice, [], "Tax invoice number changed by hand: {$old} → {$new} (status {$taxInvoice->status})", section: 'Tax invoices', label: $new);

        return back()->with('status', "Tax invoice number changed from {$old} to {$new}.".($sent ? ' Send the client the corrected PDF.' : ''));
    }

    public function destroy(Request $request, TaxInvoice $taxInvoice): RedirectResponse
    {
        Gate::authorize('billing');
        // Draft: any billing login. Submitted (not paid): Accounts makers and Super Admins with remarks (owner, 7 Dec 2026).
        $any = Gate::allows('maker-change');
        $reason = trim((string) $request->input('reason'));
        if ($taxInvoice->status !== 'draft') {
            if (! $any) {
                return back()->withErrors(['tax' => 'Only draft tax invoices can be deleted.']);
            }
            if (mb_strlen($reason) < 5 && ! $request->user()->isSuperAdmin()) {
                return back()->withErrors(['tax' => 'Write why the tax invoice is deleted (at least 5 letters).']);
            }
            if (\App\Models\PaymentReceiptLine::query()->withoutGlobalScopes()->whereIn('invoice_id', $taxInvoice->subBills()->pluck('id'))->exists()) {
                return back()->withErrors(['tax' => 'A payment received is entered against a sub-bill of this tax invoice. Delete that payment first (it must not be approved).'])->with('delete_fix', \App\Support\SafeDelete::fixes($taxInvoice));
            }
        }
        try {
            $label = "{$taxInvoice->number} (₹{$taxInvoice->rounded_total}, {$taxInvoice->status})";
            $this->builder->delete($taxInvoice, $any);
        } catch (RuntimeException $e) {
            return back()->withErrors(['tax' => $e->getMessage()]);
        }
        if ($reason !== '') {
            \App\Support\Activity\Activity::log('deleted', null, [], "Tax invoice deleted: {$label}. Reason: ".mb_substr($reason, 0, 300), section: 'Tax invoices', label: $taxInvoice->number);
        }

        return redirect()->route('tax-invoices.index')->with('status', 'Tax invoice deleted. Its sub-bills can be invoiced again.');
    }

    public function pdf(TaxInvoice $taxInvoice): Response
    {
        return \App\Support\Documents\Document::respond('pdf.tax-invoice', $this->pdfData($taxInvoice), 'tax-invoice-'.str_replace('/', '-', $taxInvoice->number).'.pdf');
    }

    /**
     * Payment status of a tax invoice (owner, 22 Dec 2026): a separate statement of the payments against each sub-bill
     * (NEFT / UTR, credit date, received, TDS, still due). Not a tax invoice; the tax invoice PDF itself is not changed.
     */
    public function paymentStatus(TaxInvoice $taxInvoice): Response
    {
        \Illuminate\Support\Facades\Gate::authorize('billing');
        abort_if($taxInvoice->status === 'draft', 404);
        $taxInvoice->load('agency', 'client', 'contract', 'subBills.project');
        $taxInvoice->setRelation('subBills', $taxInvoice->subBills->sortBy('id')->values());

        return \App\Support\Documents\Document::respond('pdf.tax-payment-status', ['tax' => $taxInvoice, 'agency' => $taxInvoice->agency,
            'client' => $taxInvoice->client, 's' => \App\Services\Payments\TaxPaymentStatus::for($taxInvoice)],
            'payment-status-'.str_replace('/', '-', $taxInvoice->number).'.pdf', 'landscape');
    }

    /** Tax invoice as an Excel file (owner, 9 Dec 2026): same rows and figures as the PDF. Admin / Accounts. */
    public function excel(TaxInvoice $taxInvoice): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        \Illuminate\Support\Facades\Gate::authorize('billing');
        $book = \App\Services\Billing\InvoiceExcel::taxInvoice($taxInvoice);

        return response()->streamDownload(fn () => (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output'),
            \App\Services\Billing\InvoiceExcel::fileName($taxInvoice->number, 'tax-invoice'),
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /** Forwarding letter for the tax invoice (owner, 1 Dec 2026): the client's covering letter with the enclosed sub-bills listed. */
    public function forwardingLetter(TaxInvoice $taxInvoice): Response
    {
        \App\Models\GeneratedDocument::query()->firstOrCreate(
            ['type' => 'forwarding_letter', 'documentable_type' => TaxInvoice::class, 'documentable_id' => $taxInvoice->id],
            ['number' => $taxInvoice->number, 'created_by' => auth()->id()],
        );

        return \App\Support\Documents\Document::respond('pdf.tax-forwarding-letter', self::pdfData($taxInvoice), 'forwarding-letter-'.str_replace('/', '-', $taxInvoice->number).'.pdf');
    }

    /** Everything the tax invoice PDF needs: exact totals over all its sub-bills' staff, and the post-wise rows. */
    public static function pdfData(TaxInvoice $taxInvoice): array
    {
        $taxInvoice->load('agency', 'client', 'contract', 'subBills.project', 'subBills.contract', 'subBills.lines');
        $taxInvoice->setRelation('subBills', $taxInvoice->subBills->sortBy('id')->values());
        $contract = $taxInvoice->contract ?? $taxInvoice->subBills->first()->contract;
        $totals = TaxInvoiceBuilder::totals($taxInvoice->subBills, $contract);

        return ['tax' => $taxInvoice, 'agency' => $taxInvoice->agency, 'client' => $taxInvoice->client, 't' => $totals,
            'p' => TaxInvoiceBuilder::particulars($totals, (string) $contract->epf_percent)];
    }

    private function month(?string $value): CarbonImmutable
    {
        return $value ? CarbonImmutable::createFromFormat('!Y-m', substr($value, 0, 7))->startOfMonth()   // '!': day 1, not today's day (on the 31st 'Y-m' of November rolled into December)
            : \App\Support\WorkingMonth::current();
    }
}
