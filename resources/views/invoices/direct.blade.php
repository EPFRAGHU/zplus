{{-- Direct bill of a Z Plus work order with pay rules (owner, 9 Dec 2026): the bill IS the tax invoice (no sub-bills),
     shown live as it prints, with "Add line" (description, quantity × rate = amount) summed into the bill before GST. --}}
@php($next = ['draft' => ['submitted', 'Mark submitted to client'], 'approved' => ['submitted', 'Mark submitted to client'], 'submitted' => ['paid', 'Mark paid']][$invoice->status] ?? null)
@php($agency = $invoice->contract->agency)
@php($client = $invoice->contract->client)
@php($contract = $invoice->contract)
@php($open = $invoice->status !== 'paid')
@php($extra = $invoice->extraLines()->orderBy('id')->get())
<x-layouts.app :title="'Bill '.$invoice->invoice_no" :crumb="'Billing / <a href=\''.route('invoices.index').'\'>Bills</a>'" :quiet-title="true">
  <div class="wo">
  <x-flow-steps :project="$invoice->project" :month="$invoice->month" current="Sub-bill" />
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-receipt-cutoff"></i></div>
    <div class="me-auto"><h1>Bill / Tax invoice <span class="mono">{{ $invoice->invoice_no }}</span> <x-status :value="$invoice->status" /></h1>
      <p>Agency: <b class="text-body">{{ $agency->name }}</b> · Client: <b class="text-body">{{ $client->name }}</b> · work order <a class="mono" href="{{ route('contracts.show', $contract) }}">{{ $contract->contract_no }}</a>
        · {{ $invoice->project->name }} · {{ $invoice->month->format('F Y') }} · <a href="{{ route('contracts.pay-rule', $contract) }}">pay and bill rules</a>
        <br><span class="small">Direct bill: this bill is the tax invoice itself; there is no sub-bill or separate tax invoice for this work order.</span></p></div>
    <div class="wo-actions d-flex gap-2 flex-wrap align-items-center">
      <a class="btn wo-btn-pdf" href="{{ route('invoices.pdf', $invoice) }}" target="_blank"><i class="bi bi-file-earmark-pdf me-1"></i>Bill PDF</a> <x-word-button :href="route('invoices.pdf', $invoice)" label="Bill (Word)" />
      @can('billing')<a class="btn wo-btn-excel" href="{{ route('invoices.excel', $invoice) }}"><i class="bi bi-file-earmark-excel me-1"></i>Bill (Excel)</a>@endcan
      <a class="btn wo-btn-pdf" href="{{ route('invoices.covering-letter', $invoice) }}" target="_blank"><i class="bi bi-envelope-paper me-1"></i>Covering letter</a> <x-word-button :href="route('invoices.covering-letter', $invoice)" label="Covering letter (Word)" />
      <a class="btn wo-btn-blue" href="{{ route('wage-register.show', ['contract' => $contract->id, 'month' => $invoice->month->format('Y-m')]) }}"><i class="bi bi-journal-text me-1"></i>Register of wages</a>
      @can('show-delete-unpaid')@if(! in_array($invoice->status, ['draft', 'paid'], true))<x-delete-button :action="route('invoices.destroy', $invoice)" :small="false" label="Delete bill" :reason="true" :confirm="'Delete '.$invoice->status.' bill '.$invoice->invoice_no.'? The attendance stays locked.'" />@endif @endcan
    </div>
  </div>
  @if($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

  <div class="wo-kpis">
    <div class="wo-kpi k-blue"><i class="bi bi-people"></i><div><div class="l">Staff</div><div class="v">{{ $invoice->lines->count() }}</div></div></div>
    <div class="wo-kpi k-green"><i class="bi bi-cash"></i><div><div class="l">Wages</div><div class="v" style="font-size:1.2rem">{{ inr($invoice->wages, true) }}</div></div></div>
    <div class="wo-kpi k-violet"><i class="bi bi-cash-stack"></i><div><div class="l">Before GST</div><div class="v" style="font-size:1.2rem">{{ inr($invoice->taxable, true) }}</div></div></div>
    <div class="wo-kpi k-amber"><i class="bi bi-currency-rupee"></i><div><div class="l">Bill amount</div><div class="v" style="font-size:1.2rem">{{ inr($invoice->rounded_total, true) }}</div></div></div>
    <div class="wo-kpi k-red"><i class="bi bi-hourglass-split"></i><div><div class="l">Still due</div><div class="v" style="font-size:1.2rem">{{ $invoice->status === 'draft' ? '—' : inr((float) \App\Support\Exact::money(app(\App\Services\Payments\Receipts::class)->outstanding($invoice)), true) }}</div></div></div>
  </div>

  <div class="row g-3">
    <div class="col-xl-8">
      <div class="wo-card p-3 mb-3" style="background:#fff">
        <div class="d-flex align-items-center mb-2"><h2 class="h6 m-0"><i class="bi bi-eye me-1"></i>The bill, as it prints</h2><span class="small text-secondary ms-auto">Worked out from the locked attendance, the pay rules and the lines added below</span></div>
        <div style="max-width:860px;margin:0 auto;border:1px solid #ddd;padding:14px;box-shadow:0 1px 4px rgba(0,0,0,.06)">@include('invoices._direct-paper')</div>
      </div>

      @can('billing')
      <div class="wo-card p-3 mb-3" id="add-lines">
        <h2 class="wo-sec"><span><i class="bi bi-plus-lg"></i></span>Add line</h2>
        <p class="wo-sec-note">Anything else to be billed (or taken off with a minus amount), like a row in Excel: description, quantity × rate, or just an amount. It is added before GST, and GST and the total are worked out again.</p>
        @if($extra->isNotEmpty())
          <table class="table table-sm wo-table align-middle mb-3"><thead><tr><th>Added line</th><th class="num">Quantity</th><th class="num">Rate</th><th class="num">Amount</th><th></th></tr></thead><tbody>
            @foreach($extra as $x)<tr><td>{{ $x->description }}</td><td class="num">{{ $x->quantity !== null ? rtrim(rtrim((string) $x->quantity, '0'), '.') : '' }}</td><td class="num">{{ $x->rate !== null ? inr($x->rate, true) : '' }}</td><td class="num">{{ inr($x->amount, true) }}</td>
              <td class="text-end">@if($open)<form method="post" action="{{ route('invoices.extra-lines.destroy', [$invoice, $x]) }}" class="d-inline" onsubmit="return confirm('Remove “{{ addslashes($x->description) }}” from the bill?')">@csrf @method('delete')<button class="btn btn-sm btn-outline-danger py-0">Remove</button></form>@endif</td></tr>@endforeach
          </tbody></table>
        @endif
        @if($open)
        <form method="post" action="{{ route('invoices.extra-lines.store', $invoice) }}" class="row g-2 align-items-end" id="addLineForm">@csrf
          <div class="col-md-5"><label class="form-label small" for="al-desc">Description</label><input id="al-desc" name="description" class="form-control" maxlength="255" required value="{{ old('description') }}" placeholder="e.g. Uniform washing allowance"></div>
          <div class="col-md-2"><label class="form-label small" for="al-qty">Quantity</label><input id="al-qty" name="quantity" class="form-control text-end" inputmode="decimal" value="{{ old('quantity') }}"></div>
          <div class="col-md-2"><label class="form-label small" for="al-rate">Rate (₹)</label><input id="al-rate" name="rate" class="form-control text-end" inputmode="decimal" value="{{ old('rate') }}"></div>
          <div class="col-md-2"><label class="form-label small" for="al-amount">Amount (₹)</label><input id="al-amount" name="amount" class="form-control text-end" inputmode="decimal" value="{{ old('amount') }}"></div>
          <div class="col-md-1 d-grid"><button class="btn btn-primary"><i class="bi bi-plus-lg"></i> Add</button></div>
          <div class="col-12 small text-secondary" id="al-preview" aria-live="polite"></div>
        </form>
        @else<div class="small text-secondary"><i class="bi bi-lock me-1"></i>Paid: no lines can be added or removed.</div>@endif
      </div>
      @endcan
      @include('payments._box', ['bills' => collect([$invoice])])
    </div>

    <div class="col-xl-4">
      @can('billing')
      <div class="wo-card p-3 mb-3">
        <h2 class="h6"><i class="bi bi-calendar-range me-1"></i>Bill details</h2>
        <form method="post" action="{{ route('invoices.bill-details', $invoice) }}" class="row g-2">@csrf @method('put')
          <fieldset class="row g-2 m-0 p-0" @disabled(! $open)>
          <div class="col-12"><label class="form-label small" for="bd-date">Bill date</label><input id="bd-date" type="date" name="invoice_date" class="form-control" value="{{ old('invoice_date', $invoice->invoice_date->toDateString()) }}"></div>
          <div class="col-6"><label class="form-label small" for="bd-from">Period from</label><input id="bd-from" type="date" name="period_from" class="form-control @error('period_from') is-invalid @enderror" required value="{{ old('period_from', ($invoice->period_from ?? $invoice->month->startOfMonth())->toDateString()) }}"></div>
          <div class="col-6"><label class="form-label small" for="bd-to">Period to</label><input id="bd-to" type="date" name="period_to" class="form-control @error('period_to') is-invalid @enderror" required value="{{ old('period_to', ($invoice->period_to ?? $invoice->month->endOfMonth())->toDateString()) }}">@error('period_to')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
          <div class="col-12"><label class="form-label small" for="bd-ref">Reference no.</label><input id="bd-ref" name="ref_no" class="form-control mono" maxlength="60" value="{{ old('ref_no', $invoice->ref_no) }}" placeholder="e.g. ZP/OCC/120"></div>
          <div class="col-12 small text-secondary">The period is printed on the bill (CRPF: 28th of last month to the 27th). The days billed are the attendance month's.</div>
          <div class="col-12 d-grid"><button class="btn btn-outline-primary btn-sm">Save bill details</button></div>
          </fieldset>
        </form>
      </div>
      @endcan
      <div class="wo-card p-3 mb-3">
        <table class="table table-sm mb-2">
          <tr><td>Before GST</td><td class="num">{{ inr($invoice->taxable, true) }}</td></tr>
          @if((float) $invoice->igst > 0)<tr><td>IGST</td><td class="num">{{ inr($invoice->igst, true) }}</td></tr>
          @else<tr><td>CGST</td><td class="num">{{ inr($invoice->cgst, true) }}</td></tr><tr><td>SGST</td><td class="num">{{ inr($invoice->sgst, true) }}</td></tr>@endif
          <tr class="fs-5 fw-bold"><td>Bill amount</td><td class="num">{{ inr($invoice->rounded_total, true) }}</td></tr>
        </table>
        @if($next && $next[0] === 'paid' && ! \App\Services\Approvals\Approvals::canApprove(auth()->user()))
          <div class="alert alert-light border small mb-2"><i class="bi bi-lock me-1"></i>When the client pays, enter it under <a href="#payments">Payments received</a>; the bill turns Paid when a Super Admin approves the payment.</div>
        @elseif($next)
          <form method="post" action="{{ route('invoices.status', $invoice) }}" class="d-grid gap-2">@csrf
            <input type="hidden" name="status" value="{{ $next[0] }}">
            @if($next[0] === 'paid')<label class="small text-secondary" for="paid_on">Payment received on</label><input id="paid_on" type="date" name="paid_on" class="form-control" value="{{ now()->toDateString() }}" required>@endif
            <button class="btn btn-primary">{{ $next[1] }}</button>
          </form>
        @endif
        @if($invoice->status === 'submitted' && \Illuminate\Support\Facades\Gate::allows('maker-change'))
          @include('partials.undo-submit', ['action' => route('invoices.undo-submit', $invoice), 'what' => 'bill'])
        @endif
        @if($open)
          @can('billing')<form method="post" action="{{ route('invoices.recalculate', $invoice) }}" class="d-grid mt-2"
            onsubmit="return confirm('Work this bill out again with the current pay and bill rules and attendance? The number, date, period, reference and added lines stay.{{ $invoice->status === 'submitted' ? ' It is already with the client: send the corrected PDF.' : '' }}')">@csrf
            <button class="btn btn-outline-primary btn-sm"><i class="bi bi-arrow-repeat me-1"></i>Recalculate with current rules</button></form>@endcan
        @endif
        @if($invoice->status === 'draft')
          @can('billing')<form method="post" action="{{ route('invoices.destroy', $invoice) }}" class="d-grid mt-2" onsubmit="return confirm('Delete this draft bill?')">@csrf @method('delete')
            <button class="btn btn-outline-danger btn-sm">Delete draft</button></form>@endcan
        @endif
      </div>
      @can('edit-bill-number')
      <details class="wo-card p-3 mb-3" @if($errors->has('invoice_no') || $errors->has('confirm_sent')) open @endif>
        <summary class="fw-semibold"><i class="bi bi-pencil-square me-1"></i>Change the bill number</summary>
        <form method="post" action="{{ route('invoices.number', $invoice) }}" class="d-grid gap-2 mt-2">@csrf
          <input name="invoice_no" maxlength="40" required class="form-control mono @error('invoice_no') is-invalid @enderror" value="{{ old('invoice_no', $invoice->invoice_no) }}" aria-label="New number">
          @error('invoice_no')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
          @if(in_array($invoice->status, ['submitted', 'paid'], true))<label class="small"><input type="checkbox" name="confirm_sent" value="1"> This bill is already {{ $invoice->status === 'paid' ? 'paid' : 'with the client' }}; I will send the corrected PDF.</label>@endif
          <div class="small text-muted">E.g. ZP/26-27/120 to follow your own series. Recorded in the Activity log.</div>
          <button class="btn btn-sm btn-primary">Change number</button>
        </form>
      </details>
      @endcan
    </div>
  </div>
  @can('billing')
  @include('partials.signed-copy', ['signed' => \App\Models\SignedDocument::latestFor('sub_bill', invoiceId: $invoice->id), 'action' => route('invoices.signed', $invoice), 'changedAt' => $invoice->updated_at])
  @include('partials.email-client', ['action' => route('invoices.email', $invoice), 'agency' => $agency,
    'to' => $client->email, 'preview' => app(\App\Services\Mail\AgencyMailer::class)->previewForInvoice($invoice),
    'history' => \App\Models\SentEmail::historyFor(invoiceId: $invoice->id),
    'subject' => 'Bill No. '.$invoice->invoice_no.' for '.$invoice->month->format('F Y'),
    'body' => "Dear Sir / Madam,\n\nPlease find attached our bill (tax invoice) no. {$invoice->invoice_no}".($invoice->ref_no ? " (ref. {$invoice->ref_no})" : '')." dated {$invoice->invoice_date->format('d.m.Y')} for the manpower supplied for the month of {$invoice->month->format('F Y')} (".($contract->contract_type === 'offline' ? 'work order' : 'contract')." no. {$contract->contract_no}), with its covering letter.\n\nKindly arrange the payment at the earliest.\n\nThanking you,\nYours faithfully,\nFor {$agency->name}"])
  @endcan
  </div>
  <script>
    // Live preview of an added line (owner, 9 Dec 2026): quantity × rate fills the amount, and the new bill amount is shown before saving.
    (() => {
      const f = document.getElementById('addLineForm'); if (!f) return;
      const q = f.querySelector('#al-qty'), r = f.querySelector('#al-rate'), a = f.querySelector('#al-amount'), out = f.querySelector('#al-preview');
      const taxable = {{ (float) $invoice->taxable }}, gst = {{ (float) $invoice->gst_percent }};
      const num = v => { const n = parseFloat(String(v).replace(/,/g, '')); return isNaN(n) ? null : n; };
      const fmt = n => n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      const show = (e) => {
        const rv = num(r.value), qv = num(q.value);
        if (rv !== null && (e?.target === q || e?.target === r)) a.value = (rv * (qv ?? 1)).toFixed(2);
        const av = num(a.value);
        if (av === null) { out.textContent = ''; return; }
        const t = taxable + av, total = t * (1 + gst / 100);
        out.textContent = 'With this line: before GST ₹' + fmt(t) + ' · GST ₹' + fmt(total - t) + ' · bill amount ₹' + fmt(Math.round(total)) + ' (now ₹' + fmt({{ (float) $invoice->rounded_total }}) + ')';
      };
      [q, r, a].forEach(i => i.addEventListener('input', show)); show();
    })();
  </script>
</x-layouts.app>
