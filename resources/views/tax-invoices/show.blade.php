@php($next = ['draft' => ['submitted', 'Mark submitted to client'], 'submitted' => ['paid', 'Mark paid']][$tax->status] ?? null)
<x-layouts.app :title="'Tax invoice '.$tax->number" :crumb="'Billing / <a href=\''.route('tax-invoices.index').'\'>Tax Invoices</a>'" :quiet-title="true">
  <div class="wo">
  <x-flow-steps :project="$tax->subBills->first()?->project" :month="$tax->month" current="Tax invoice" />
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-file-earmark-ruled"></i></div>
    <div class="me-auto"><h1>Tax invoice <span class="mono">{{ $tax->number }}</span> <x-status :value="$tax->status" /></h1>
      <p>Agency: <b class="text-body">{{ $tax->agency->name }}</b> · Client: <b class="text-body">{{ $tax->client->name }}</b>
        @if($tax->contract)· Work order: <a class="mono" href="{{ route('contracts.show', $tax->contract) }}">{{ $tax->contract->contract_no }}</a> ({{ $tax->contract->typeLabel() }})@endif
        · Month: <b class="text-body">{{ $tax->month->format('F Y') }}</b> · Date: <b class="text-body">{{ $tax->invoice_date->format('d/m/Y') }}</b></p></div>
    <div class="wo-actions d-flex gap-2 flex-wrap align-items-center">
    @if($tax->gem_contract_id)<a class="btn wo-btn-blue" href="{{ route('month-check.index', ['contract' => $tax->gem_contract_id, 'month' => $tax->month->format('Y-m')]) }}"><i class="bi bi-clipboard-check me-1"></i>Month check</a>@endif
    <a class="btn wo-btn-pdf" href="{{ route('tax-invoices.forwarding-letter', $tax) }}" target="_blank"><i class="bi bi-envelope-paper me-1"></i>Forwarding letter</a> <x-word-button :href="route('tax-invoices.forwarding-letter', $tax)" label="Forwarding letter (Word)" />
    <a class="btn wo-btn-pdf" href="{{ route('tax-invoices.pdf', $tax) }}" target="_blank"><i class="bi bi-file-earmark-pdf me-1"></i>Tax invoice PDF</a> <x-word-button :href="route('tax-invoices.pdf', $tax)" label="Tax invoice (Word)" />
    @can('billing')<a class="btn wo-btn-excel" href="{{ route('tax-invoices.excel', $tax) }}"><i class="bi bi-file-earmark-excel me-1"></i>Tax invoice (Excel)</a>@endcan
    @can('show-delete-unpaid')@if($tax->status === 'submitted')<x-delete-button :action="route('tax-invoices.destroy', $tax)" :small="false" label="Delete tax invoice" :reason="true" :confirm="'Delete submitted tax invoice '.$tax->number.'? Its sub-bills are released and can be invoiced again.'" />@endif @endcan
    </div>
  </div>
  @can('edit-bill-number')
  {{-- Tax invoice number changed by hand (owner, 2 Dec 2026), e.g. to match a number already given on paper. --}}
  @php($numErr = $errors->has('number') || $errors->has('confirm_sent'))
  <details class="wo-card p-3 mb-3" @if($numErr) open @endif>
    <summary class="fw-semibold"><i class="bi bi-pencil-square me-1"></i>Change the tax invoice number</summary>
    <form method="post" action="{{ route('tax-invoices.number', $tax) }}" class="row g-3 align-items-end mt-1">
      @csrf
      <div class="col-md-6">
        <label class="form-label small" for="f-tax-number">New number</label>
        <input id="f-tax-number" name="number" maxlength="40" required class="form-control mono @error('number') is-invalid @enderror" value="{{ old('number', $tax->number) }}">
        @error('number')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <div class="form-text">Letters, digits and / ( ) - . _ only; must not be used by another tax invoice of this agency. Its sub-bills keep their own numbers.</div>
      </div>
      @if(in_array($tax->status, ['submitted', 'paid'], true))
      <div class="col-md-4">
        <div class="form-check small">
          <input class="form-check-input @error('confirm_sent') is-invalid @enderror" type="checkbox" name="confirm_sent" value="1" id="f-tax-confirm">
          <label class="form-check-label" for="f-tax-confirm"><b>This tax invoice is already {{ $tax->status === 'paid' ? 'paid' : 'with the client' }}.</b> I understand the client has the old number and will send the corrected PDF.</label>
          @error('confirm_sent')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
      </div>
      @endif
      <div class="col-md-2 text-md-end"><button class="btn btn-primary">Change number</button></div>
      <div class="col-12 small text-muted">Recorded in the Activity log. A tax invoice already approved by the owner needs approval again after the change.</div>
    </form>
  </details>
  @endcan
  <div class="wo-kpis">
    <div class="wo-kpi k-blue"><i class="bi bi-receipt"></i><div><div class="l">Sub-bills</div><div class="v">{{ $tax->subBills->count() }} <small>/ {{ $tax->subBills->sum(fn ($b) => $b->lines()->count()) }} staff</small></div></div></div>
    <div class="wo-kpi k-violet"><i class="bi bi-cash-stack"></i><div><div class="l">Before GST</div><div class="v" style="font-size:1.2rem">{{ inr($tax->taxable, true) }}</div></div></div>
    <div class="wo-kpi k-green"><i class="bi bi-percent"></i><div><div class="l">GST</div><div class="v" style="font-size:1.2rem">{{ inr((float) $tax->cgst + (float) $tax->sgst + (float) $tax->igst, true) }}</div></div></div>
    <div class="wo-kpi k-amber"><i class="bi bi-currency-rupee"></i><div><div class="l">Invoice amount</div><div class="v" style="font-size:1.2rem">{{ inr($tax->rounded_total, true) }}</div></div></div>
    <div class="wo-kpi k-red"><i class="bi bi-hourglass-split"></i><div><div class="l">Still due</div><div class="v" style="font-size:1.2rem">{{ $tax->status === 'draft' ? '—' : inr($tax->subBills->sum(fn ($b) => (float) \App\Support\Exact::money(app(\App\Services\Payments\Receipts::class)->outstanding($b))), true) }}</div></div></div>
  </div>

  <div class="row g-3">
    <div class="col-lg-8"><div class="z-card">
      <div class="z-card-h"><h2>Sub-bills in this tax invoice</h2></div>
      {{-- Payment against each sub-bill (owner, 22 Dec 2026): green = received in full, amber = entered and waiting for
           approval, red = not received (or part); UTR / cheque, credit date and amount next to the total. --}}
      @php($payLines = \App\Models\PaymentReceiptLine::query()->whereIn('invoice_id', $tax->subBills->pluck('id'))->whereHas('receipt', fn ($q) => $q->whereIn('status', ['approved', 'pending']))->with('receipt:id,mode,utr_no,cheque_no,credit_date,status')->get()->sortBy(fn ($l) => $l->receipt->credit_date?->format('Y-m-d'))->groupBy('invoice_id'))
      @php($payState = function ($b) use ($payLines) { $ls = $payLines->get($b->id, collect()); $tol = (float) \App\Services\Payments\Receipts::TOLERANCE; $total = (float) $b->rounded_total; $ok = $ls->where('receipt.status', 'approved')->sum(fn ($l) => (float) $l->settled()); $all = $ls->sum(fn ($l) => (float) $l->settled()); $state = $b->status === 'paid' || $ok >= $total - $tol ? 'paid' : ($all >= $total - $tol ? 'waiting' : ($ok > 0 ? 'part' : 'due')); return ['lines' => $ls, 'state' => $state, 'got' => $ok, 'due' => max(0, $total - $ok)]; })
      <div class="table-responsive"><table class="table align-middle wo-table m-0 tax-subbills">
        <thead><tr><th>Sub-bill no.</th><th>Project</th><th class="text-center">Staff</th><th>SAC</th><th class="num">Before GST</th><th class="num">CGST</th><th class="num">SGST</th><th class="num">Total</th><th>Payment received</th></tr></thead>
        <tbody>@foreach($tax->subBills as $b)
          @php($ps = $tax->status === 'draft' ? null : $payState($b))
          <tr @if($ps) class="pay-row-{{ $ps['state'] }}" @endif><td><a class="mono" href="{{ route('invoices.show', $b) }}">{{ $b->invoice_no }}</a></td><td>{{ $b->project->name }}</td><td class="text-center">{{ $b->lines()->count() }}</td><td class="mono">{{ $b->contract->sac_code }}</td>
            <td class="num">{{ inr($b->taxable, true) }}</td><td class="num">{{ inr($b->cgst, true) }}</td><td class="num">{{ inr($b->sgst, true) }}</td><td class="num">{{ inr($b->total, true) }}</td>
            <td class="pay-cell">
              @if(! $ps)<span class="text-secondary small">Not sent yet</span>
              @else
                @foreach($ps['lines'] as $l)
                  @php($rc = $l->receipt)
                  <div class="pay-one"><a href="{{ route('payments.show', $l->payment_receipt_id) }}" class="mono">{{ (\App\Models\PaymentReceipt::MODES[$rc->mode] ?? strtoupper($rc->mode)).' '.($rc->utr_no ?: $rc->cheque_no) }}</a> · {{ $rc->credit_date->format('d M Y') }}
                    <div><b>{{ inr($l->received, true) }}</b>@if((float) $l->deducted() > 0)<span class="text-secondary"> + {{ inr($l->deducted(), true) }} TDS</span>@endif @include('payments._status', ['r' => $rc])</div></div>
                @endforeach
                @if($ps['state'] === 'paid')<div class="pay-word text-success"><i class="bi bi-check-circle-fill"></i> Received in full</div>
                @elseif($ps['state'] === 'waiting')<div class="pay-word text-warning-emphasis"><i class="bi bi-hourglass-split"></i> Entered · waiting for approval</div>
                @else<div class="pay-word text-danger"><i class="bi bi-exclamation-circle-fill"></i> {{ $ps['state'] === 'part' ? 'Part received · ' : 'Not received · ' }}due {{ inr($ps['due'], true) }}</div>@endif
              @endif
            </td></tr>
        @endforeach</tbody>
        {{-- Total of the sub-bills (owner, 26 Nov 2026); the tax invoice itself works its figures out once on the combined sub total. --}}
        <tfoot><tr class="bills-grand"><td colspan="2">Sub-bills total · {{ $tax->subBills->count() }} {{ \Illuminate\Support\Str::plural('sub-bill', $tax->subBills->count()) }}</td><td class="text-center">{{ $tax->subBills->sum(fn ($b) => $b->lines()->count()) }}</td><td></td>
          <td class="num">{{ inr($tax->subBills->sum(fn ($b) => (float) $b->taxable), true) }}</td><td class="num">{{ inr($tax->subBills->sum(fn ($b) => (float) $b->cgst), true) }}</td>
          <td class="num">{{ inr($tax->subBills->sum(fn ($b) => (float) $b->sgst), true) }}</td><td class="num">{{ inr($tax->subBills->sum(fn ($b) => (float) $b->total), true) }}</td>
          <td class="small">@if($tax->status !== 'draft')@php($sums = $tax->subBills->map($payState))Received {{ inr($sums->sum('got'), true) }} · due {{ inr($sums->sum('due'), true) }}@endif</td></tr></tfoot>
      </table></div>
    </div>
    @include('payments._box', ['bills' => $tax->subBills])
    </div>
    <div class="col-lg-4"><div class="z-card p-3">
      <table class="table table-sm mb-2">
        <tr><td>Wages</td><td class="num">{{ inr($t->wages, true) }}</td></tr>
        @if((float) $t->epf > 0)<tr><td>Add: Employer EPF</td><td class="num">{{ inr($t->epf, true) }}</td></tr>@endif
        @if((float) $t->esic > 0)<tr><td>Add: Employer ESIC</td><td class="num">{{ inr($t->esic, true) }}</td></tr>@endif
        <tr><td>Sub total</td><td class="num">{{ inr($t->subtotal, true) }}</td></tr>
        <tr><td>Add: Service charge</td><td class="num">{{ inr($t->serviceCharge, true) }}</td></tr>
        <tr class="fw-semibold"><td>Total before tax</td><td class="num">{{ inr($tax->taxable, true) }}</td></tr>
        @if((float) $tax->igst > 0)<tr><td>Add: IGST</td><td class="num">{{ inr($tax->igst, true) }}</td></tr>
        @else<tr><td>Add: CGST</td><td class="num">{{ inr($tax->cgst, true) }}</td></tr><tr><td>Add: SGST</td><td class="num">{{ inr($tax->sgst, true) }}</td></tr>@endif
        <tr><td>Total after tax</td><td class="num">{{ inr($tax->total, true) }}</td></tr>
        <tr class="fs-5 fw-bold"><td>Rounded</td><td class="num">{{ inr($tax->rounded_total, true) }}</td></tr>
      </table>
      <div class="small text-secondary mb-3">{{ $tax->amountInWords() }}</div>
      @php($bal = \App\Services\Billing\TaxInvoiceBuilder::contractBalance($tax))
      @if($bal)
        <table class="table table-sm mb-3 small" id="contract-balance">
          <tr class="table-light"><th colspan="2">Contract value position</th></tr>
          <tr><td>Total tender value (incl. GST)</td><td class="num">{{ inr($bal['value'], true) }}</td></tr>
          <tr><td>Less: billed before ({{ $bal['count'] }})</td><td class="num">{{ inr($bal['previous'], true) }}</td></tr>
          <tr class="fw-semibold"><td>Opening balance</td><td class="num">{{ inr($bal['opening'], true) }}</td></tr>
          <tr><td>Less: this tax invoice</td><td class="num">{{ inr($bal['current'], true) }}</td></tr>
          <tr class="fw-bold"><td>Net balance (carried forward)</td><td class="num">{{ inr($bal['closing'], true) }}</td></tr>
        </table>
      @else
        <div class="small text-warning-emphasis mb-3"><i class="bi bi-info-circle me-1"></i>Enter the total contract value on the work order to show the contract balance here and on the PDF.</div>
      @endif
      <div class="small text-secondary mb-3">Worked out on the combined sub-total of its sub-bills, with no rounding until the final total (as on your Excel tax invoice), so it can differ from the sum of the sub-bills by a few paise.</div>
      @if($next && $next[0] === 'paid' && ! \App\Services\Approvals\Approvals::canApprove(auth()->user()))
        <div class="alert alert-light border small mb-2"><i class="bi bi-lock me-1"></i>When the client pays, enter it under <a href="#payments">Payments received</a>; the bill turns Paid when a Super Admin approves the payment. Only a Super Admin can mark it paid by hand.</div>
      @elseif($next)
        <form method="post" action="{{ route('tax-invoices.status', $tax) }}" class="d-grid gap-2">@csrf
          <input type="hidden" name="status" value="{{ $next[0] }}">
          @if($next[0] === 'paid')<label class="small text-secondary" for="paid_on">Payment received on</label><input id="paid_on" type="date" name="paid_on" class="form-control" value="{{ now()->toDateString() }}" required><div class="small text-secondary mt-1">Better: <a href="#payments">Enter payment</a> with the UTR and the client's TDS; the bill turns Paid when it is approved. Use this button only for bills paid before payments were entered in the app.</div>@endif
          <button class="btn btn-primary">{{ $next[1] }}</button>
        </form>
      @endif
      @if($tax->status === 'submitted' && \Illuminate\Support\Facades\Gate::allows('maker-change'))
        @include('partials.undo-submit', ['action' => route('tax-invoices.undo-submit', $tax), 'what' => 'tax invoice', 'note' => ', together with its submitted sub-bills'])
      @endif
      @if($tax->status !== 'paid' && (! $tax->contract || ! \App\Services\Billing\TaxInvoiceBuilder::isNewStyle($tax->number, $tax->contract)))
        @can('billing')<form method="post" action="{{ route('tax-invoices.recalculate', $tax) }}" class="d-grid mt-2"
          onsubmit="return confirm('Give this tax invoice the work order number (SW/001/26-27 style) and work its figures out again with the current rules?{{ $tax->status === 'submitted' ? ' It was already submitted: send the client the new PDF.' : '' }}')">@csrf
          <button class="btn btn-outline-primary btn-sm"><i class="bi bi-arrow-repeat me-1"></i>Renumber and recalculate</button></form>
        <div class="small text-warning-emphasis mt-1">Made before 16 Nov 2026: old-style number.</div>@endcan
      @endif
      @if($tax->status === 'draft')
        @can('billing')<form method="post" action="{{ route('tax-invoices.destroy', $tax) }}" class="d-grid mt-2" onsubmit="return confirm('Delete this draft tax invoice? Its sub-bills can be invoiced again.')">@csrf @method('delete')<button class="btn btn-outline-danger btn-sm">Delete draft</button></form>@endcan
      @endif
      @unless($tax->agency->bank_account_no)<div class="alert alert-warning small mt-3 mb-0">Bank details are missing on the PDF. Add them under <a href="{{ route('agencies.edit', $tax->agency) }}">Agencies → Edit</a>.</div>@endunless
    </div></div>
  </div>
  @include('partials.approval-box', ['type' => 'tax_invoice', 'subject' => $tax, 'sendAction' => route('approvals.send.tax-invoice', $tax), 'canSend' => auth()->user()->can('billing')])
  @can('billing')
  @include('partials.signed-copy', ['signed' => \App\Models\SignedDocument::latestFor('tax_invoice', taxInvoiceId: $tax->id), 'action' => route('tax-invoices.signed', $tax), 'changedAt' => $tax->updated_at])
  @include('partials.email-client', ['action' => route('tax-invoices.email', $tax), 'agency' => $tax->agency,
    'to' => $tax->client->email, 'preview' => app(\App\Services\Mail\AgencyMailer::class)->previewForTaxInvoice($tax),
    'history' => \App\Models\SentEmail::historyFor(taxInvoiceId: $tax->id),
    'subject' => 'Tax Invoice No. '.$tax->number.' for '.$tax->month->format('F Y').' – '.$tax->agency->name,
    'body' => "Dear Sir / Madam,\n\nPlease find attached our tax invoice no. {$tax->number} dated {$tax->invoice_date->format('d.m.Y')} for the manpower supplied in the month of {$tax->month->format('F Y')}".($tax->contract ? ' ('.($tax->contract->contract_type === 'offline' ? 'work order' : 'GeM contract')." no. {$tax->contract->contract_no})" : '').", together with the project-wise sub-bills.\n\nKindly arrange the payment at the earliest.\n\nThanking you,\nYours faithfully,\nFor {$tax->agency->name}"])
  @endcan
  </div>
</x-layouts.app>
