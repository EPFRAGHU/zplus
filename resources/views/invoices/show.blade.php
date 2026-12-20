@php($next = ['draft' => ['submitted', 'Mark submitted to client'], 'approved' => ['submitted', 'Mark submitted to client'], 'submitted' => ['paid', 'Mark paid']][$invoice->status] ?? null)
<x-layouts.app :title="'Sub-bill '.$invoice->invoice_no" :crumb="'Billing / <a href=\''.route('invoices.index').'\'>Bills</a>'" :quiet-title="true">
  <div class="wo">
  <x-flow-steps :project="$invoice->project" :month="$invoice->month" current="Sub-bill" />
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-receipt"></i></div>
    <div class="me-auto"><h1>Sub-bill <span class="mono">{{ $invoice->invoice_no }}</span> <x-status :value="$invoice->status" /></h1>
      <p>Agency: <b class="text-body">{{ $invoice->contract->agency->name }}</b> · Client: <b class="text-body">{{ $invoice->contract->client->name }}</b> · work order <a class="mono" href="{{ route('contracts.show', $invoice->contract) }}">{{ $invoice->contract->contract_no }}</a> · PI: {{ $invoice->project->pi_name ?? '—' }}
        · tax invoice: @if($invoice->taxInvoice)<a class="mono" href="{{ route('tax-invoices.show', $invoice->taxInvoice) }}">{{ $invoice->taxInvoice->number }}</a>@else<span>not yet</span> @can('billing')@php($home = \App\Services\Billing\TaxInvoiceBuilder::homeFor($invoice))@if($home)
          <form method="post" action="{{ route('invoices.add-to-tax', $invoice) }}" class="d-inline" onsubmit="return confirm('Add {{ $invoice->invoice_no }} to tax invoice {{ $home->number }}? Its total is worked out again.{{ $home->status === 'submitted' ? ' It is already submitted: send the client the corrected PDF.' : '' }}')">@csrf
            <button class="btn btn-sm wo-btn-primary py-0 ms-1"><i class="bi bi-box-arrow-in-right me-1"></i>Add to tax invoice {{ $home->number }}</button></form>
          @else<a href="{{ route('tax-invoices.create', ['client' => $invoice->contract->client_id, 'month' => $invoice->month->format('Y-m')]) }}">Make tax invoice</a>@endif @endcan @endif</p></div>
    <div class="wo-actions d-flex gap-2 flex-wrap align-items-center">
    <a class="btn wo-btn-pdf" href="{{ route('invoices.covering-letter', $invoice) }}" target="_blank"><i class="bi bi-envelope-paper me-1"></i>Covering letter</a> <x-word-button :href="route('invoices.covering-letter', $invoice)" label="Covering letter (Word)" />
    <a class="btn wo-btn-pdf" href="{{ route('invoices.pdf', $invoice) }}" target="_blank"><i class="bi bi-file-earmark-pdf me-1"></i>Sub-bill PDF</a> <x-word-button :href="route('invoices.pdf', $invoice)" label="Sub-bill (Word)" />
    @can('show-delete-unpaid')@if(! in_array($invoice->status, ['draft', 'paid'], true))<x-delete-button :action="route('invoices.destroy', $invoice)" :small="false" label="Delete bill" :reason="true" :blocked="$invoice->taxInvoice?->status === 'paid' ? 'Its tax invoice is paid.' : null" :confirm="'Delete '.$invoice->status.' bill '.$invoice->invoice_no.'? It is taken out of its tax invoice. The attendance stays locked.'" />@endif @endcan
    @if($invoice->sheet->certificate_path)<a class="btn btn-outline-secondary" href="{{ route('attendance.scan', $invoice->sheet) }}" target="_blank"><i class="bi bi-file-earmark-check me-1"></i>PI certificate</a>@endif
    </div>
  </div>
  @can('edit-bill-number')
  @php($numErr = $errors->has('invoice_no') || $errors->has('confirm_sent'))
  <details class="wo-card p-3 mb-3" @if($numErr) open @endif>
    <summary class="fw-semibold"><i class="bi bi-pencil-square me-1"></i>Change the sub-bill number</summary>
    <form method="post" action="{{ route('invoices.number', $invoice) }}" class="row g-3 align-items-end mt-1">
      @csrf
      <div class="col-md-6">
        <label class="form-label small" for="f-invoice_no">New number</label>
        <input id="f-invoice_no" name="invoice_no" maxlength="40" required class="form-control mono @error('invoice_no') is-invalid @enderror" value="{{ old('invoice_no', $invoice->invoice_no) }}">
        @error('invoice_no')<div class="invalid-feedback">{{ $message }}</div>@enderror
        <div class="form-text">Letters, digits and / ( ) - . _ only; must not be used by another sub-bill of this agency. The tax invoice keeps its own number.</div>
      </div>
      @if(in_array($invoice->status, ['submitted', 'paid'], true))
      <div class="col-md-4">
        <div class="form-check small">
          <input class="form-check-input @error('confirm_sent') is-invalid @enderror" type="checkbox" name="confirm_sent" value="1" id="f-confirm_sent">
          <label class="form-check-label" for="f-confirm_sent"><b>This bill is already {{ $invoice->status === 'paid' ? 'paid' : 'with the client' }}.</b> I understand the client has the old number and will send the corrected PDF.</label>
          @error('confirm_sent')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
      </div>
      @endif
      <div class="col-md-2 text-md-end"><button class="btn btn-primary">Change number</button></div>
      <div class="col-12 small text-muted">Recorded in the Activity log. A bill already approved by the owner needs approval again after the change.</div>
    </form>
  </details>
  @endcan
  <div class="wo-kpis">
    <div class="wo-kpi k-blue"><i class="bi bi-people"></i><div><div class="l">Staff</div><div class="v">{{ $invoice->lines->count() }}</div></div></div>
    <div class="wo-kpi k-green"><i class="bi bi-cash"></i><div><div class="l">Wages</div><div class="v" style="font-size:1.2rem">{{ inr($invoice->wages, true) }}</div></div></div>
    <div class="wo-kpi k-violet"><i class="bi bi-cash-stack"></i><div><div class="l">Before GST</div><div class="v" style="font-size:1.2rem">{{ inr($invoice->taxable, true) }}</div></div></div>
    <div class="wo-kpi k-amber"><i class="bi bi-currency-rupee"></i><div><div class="l">Bill amount</div><div class="v" style="font-size:1.2rem">{{ inr($invoice->rounded_total, true) }}</div></div></div>
    <div class="wo-kpi k-red"><i class="bi bi-hourglass-split"></i><div><div class="l">Still due</div><div class="v" style="font-size:1.2rem">{{ $invoice->status === 'draft' ? '—' : inr((float) \App\Support\Exact::money(app(\App\Services\Payments\Receipts::class)->outstanding($invoice)), true) }}</div></div></div>
  </div>

  <div class="row g-3">
    <div class="col-lg-8">
      <div class="z-card">
        <div class="z-card-h"><h2>{{ $invoice->project->name }}, {{ $invoice->month->format('F Y') }}</h2><x-status :value="$invoice->status" /><span class="small text-secondary ms-auto">Dated {{ $invoice->invoice_date->format('d/m/Y') }}</span></div>
        <div class="table-responsive"><table class="table align-middle wo-table m-0">
          <thead><tr><th>Sl.</th><th>Name</th><th>Post</th><th class="num">Rate</th><th class="num">Days in month</th><th class="num">Paid days</th><th class="num">Amount</th></tr></thead>
          <tbody>@foreach($invoice->lines as $l)
            @php($exit = $l->employee?->exitIn($invoice->month))
            <tr @class(['table-danger' => $exit])><td>{{ $loop->iteration }}</td><td>{{ $l->employee_name }}@if($exit)<div><span class="badge text-bg-danger">{{ $l->employee->replacedBy?->reasonLabel() ?? 'Resigned' }} · last day {{ $exit->format('d.m.Y') }}</span>@if($l->employee->replacedBy?->newEmployee) <span class="small text-secondary">replaced by {{ $l->employee->replacedBy->newEmployee->name }}</span>@endif</div>@elseif(($rf = $l->employee?->replacementFor) && $rf->joining_date->isSameMonth($invoice->month))<div><span class="badge text-bg-success">Joined {{ $rf->joining_date->format('d.m.Y') }}</span> <span class="small text-secondary">in place of {{ $rf->oldEmployee?->name }}</span></div>@endif</td><td>{{ $l->designation }}</td><td class="num">{{ inr($l->rate) }}{{ $l->rate_type === 'daily' ? '/man-day' : '' }}</td>
              <td class="num">{{ $l->days_in_month ?: $invoice->month->daysInMonth }}</td><td class="num">{{ rtrim(rtrim((string) $l->paid_days, '0'), '.') }}</td><td class="num">{{ inr($l->amount, true) }}@if((float) $l->ot_hours > 0)<div class="small text-secondary">incl. OT {{ rtrim(rtrim((string) $l->ot_hours, '0'), '.') }} h × ₹{{ rtrim(rtrim((string) $l->ot_rate, '0'), '.') }}</div>@endif</td></tr>
          @endforeach</tbody>
        </table></div>
        @php($manDays = \App\Services\Billing\ManDays::forInvoice($invoice))
        @if($manDays)
          {{-- Man-days of shift posts (owner, 2 Dec 2026). --}}
          <div class="border-top p-3"><div class="fw-semibold mb-2"><i class="bi bi-clock-history me-1 text-primary"></i>Man-days</div>
            <table class="table table-sm wo-table m-0"><thead><tr><th>Post</th><th class="num">Posts × shifts</th><th class="num">Man-days sanctioned</th><th class="num">Man-days worked</th><th class="num">Rate</th><th class="num">Amount</th></tr></thead>
            <tbody>@foreach($manDays as $m)<tr @class(['table-danger' => $m['over']])><td>{{ $m['designation'] }}@if($m['over'])<span class="badge text-bg-danger ms-1">more than sanctioned</span>@endif</td>
              <td class="num">{{ $m['posts'] }} × {{ $m['shifts'] }} = {{ $m['people'] }}</td><td class="num">{{ $m['sanctioned'] }}</td><td class="num">{{ $m['worked'] }}</td>
              <td class="num">{{ inr($m['rate'], true) }}{{ $m['perManDay'] ? '/man-day' : '' }}</td><td class="num">{{ inr($m['amount'], true) }}</td></tr>@endforeach</tbody></table></div>
        @endif
      </div>
      @include('payments._box', ['bills' => collect([$invoice])])
    </div>
    <div class="col-lg-4">
      <div class="z-card p-3">
        <table class="table table-sm mb-2">
          <tr><td>Wages</td><td class="num">{{ inr($invoice->wages, true) }}</td></tr>
          @if((float) $invoice->epf > 0)<tr><td>Employer EPF</td><td class="num">{{ inr($invoice->epf, true) }}</td></tr>@endif
          @if((float) $invoice->esic > 0)<tr><td>Employer ESIC</td><td class="num">{{ inr($invoice->esic, true) }}</td></tr>@endif
          <tr><td>{{ $invoice->serviceChargeLabel() }}</td><td class="num">{{ inr($invoice->service_charge, true) }}</td></tr>
          <tr class="fw-semibold"><td>Total before GST</td><td class="num">{{ inr($invoice->taxable, true) }}</td></tr>
          @if((float) $invoice->igst > 0)<tr><td>IGST @ {{ (float) $invoice->gst_percent }}%</td><td class="num">{{ inr($invoice->igst, true) }}</td></tr>
          @else<tr><td>CGST @ {{ (float) $invoice->gst_percent / 2 }}%</td><td class="num">{{ inr($invoice->cgst, true) }}</td></tr><tr><td>SGST @ {{ (float) $invoice->gst_percent / 2 }}%</td><td class="num">{{ inr($invoice->sgst, true) }}</td></tr>@endif
          <tr class="fs-5 fw-bold"><td>Bill amount</td><td class="num">{{ inr($invoice->rounded_total, true) }}</td></tr>
        </table>
        <div class="small text-secondary mb-3">{{ $invoice->amountInWords() }}</div>
        @if($next && $next[0] === 'paid' && ! \App\Services\Approvals\Approvals::canApprove(auth()->user()))
          <div class="alert alert-light border small mb-2"><i class="bi bi-lock me-1"></i>When the client pays, enter it under <a href="#payments">Payments received</a>; the bill turns Paid when a Super Admin approves the payment. Only a Super Admin can mark it paid by hand.</div>
        @elseif($next)
          <form method="post" action="{{ route('invoices.status', $invoice) }}" class="d-grid gap-2">@csrf
            <input type="hidden" name="status" value="{{ $next[0] }}">
            @if($next[0] === 'paid')<label class="small text-secondary" for="paid_on">Payment received on</label><input id="paid_on" type="date" name="paid_on" class="form-control" value="{{ now()->toDateString() }}" required><div class="small text-secondary mt-1">Better: <a href="#payments">Enter payment</a> with the UTR and the client's TDS; the bill turns Paid when it is approved. Use this button only for bills paid before payments were entered in the app.</div>@endif
            <button class="btn btn-primary">{{ $next[1] }}</button>
          </form>
        @endif
        @if($invoice->status === 'submitted' && \Illuminate\Support\Facades\Gate::allows('maker-change'))
          @include('partials.undo-submit', ['action' => route('invoices.undo-submit', $invoice), 'what' => 'sub-bill'])
        @endif
        @if($invoice->status !== 'paid' && (! $invoice->taxInvoice || $invoice->taxInvoice->status !== 'paid'))
          @can('billing')<form method="post" action="{{ route('invoices.recalculate', $invoice) }}" class="d-grid mt-2"
            onsubmit="return confirm('Work this bill out again with the current rules (service charge incl. GST ÷ 1.18, no rounding, new bill number)? Its status stays the same and the change is recorded.{{ $invoice->status === 'submitted' ? ' This bill was already submitted: send the client the new PDF in place of the old one.' : '' }}')">@csrf
            <button class="btn btn-outline-primary btn-sm"><i class="bi bi-arrow-repeat me-1"></i>Recalculate with current rules</button></form>
          @unless($invoice->service_charge_includes_gst)<div class="small text-warning-emphasis mt-1">Made before 16 Nov 2026 with the old service charge (3.85% on the amount).</div>@endunless
          @endcan
        @endif
        @if($invoice->status === 'draft')
          @can('billing')<form method="post" action="{{ route('invoices.destroy', $invoice) }}" class="d-grid gap-1 mt-2" onsubmit="return confirm('Delete this draft bill? Its number will not be reused.')">@csrf @method('delete')
            {{-- A draft already in a tax invoice is taken out of it: the reason is asked for (owner, 8 Dec 2026: the box was missing). --}}
            @if($invoice->tax_invoice_id)@can('maker-change')<input name="reason" class="form-control form-control-sm" minlength="5" maxlength="300" @required(! auth()->user()->isSuperAdmin()) placeholder="Reason for deleting (at least 5 letters)" aria-label="Reason for deleting">@endcan @endif
            <button class="btn btn-outline-danger btn-sm">Delete draft</button></form>@endcan
        @endif
      </div>
    </div>
  </div>
  @include('partials.approval-box', ['type' => 'sub_bill', 'subject' => $invoice, 'sendAction' => route('approvals.send.invoice', $invoice), 'canSend' => auth()->user()->can('billing')])
  @can('billing')
  @include('partials.signed-copy', ['signed' => \App\Models\SignedDocument::latestFor('sub_bill', invoiceId: $invoice->id), 'action' => route('invoices.signed', $invoice), 'changedAt' => $invoice->updated_at])
  @php($agencyName = $invoice->contract->agency->name)
  @include('partials.email-client', ['action' => route('invoices.email', $invoice), 'agency' => $invoice->contract->agency,
    'to' => $invoice->contract->client->email, 'preview' => app(\App\Services\Mail\AgencyMailer::class)->previewForInvoice($invoice),
    'history' => \App\Models\SentEmail::historyFor(invoiceId: $invoice->id),
    'subject' => 'Bill No. '.$invoice->invoice_no.' for '.$invoice->month->format('F Y').' – '.($invoice->project->title ?: $invoice->project->name),
    'body' => "Dear Sir / Madam,\n\nPlease find attached our bill no. {$invoice->invoice_no} dated {$invoice->invoice_date->format('d.m.Y')} for the manpower supplied under {$invoice->project->name} for the month of {$invoice->month->format('F Y')} (".($invoice->contract->contract_type === 'offline' ? 'work order' : 'GeM contract')." no. {$invoice->contract->contract_no}), with its covering letter.\n\nKindly arrange the payment at the earliest.\n\nThanking you,\nYours faithfully,\nFor {$agencyName}"])
  @endcan
  </div>
</x-layouts.app>
