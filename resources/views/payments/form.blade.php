<x-layouts.app :title="$receipt->exists ? 'Change payment' : 'Enter payment received'" :crumb="'Billing / <a href=\''.route('payments.index').'\'>Payments received</a>'" :quiet-title="true">
  @php
    $money = fn ($v) => inr((float) $v, true);
    $old = fn (string $k, $default = null) => old($k, $default);
    $fields = ['tds_it' => 'TDS 2%', 'tds_cgst' => 'CGST TDS 1%', 'tds_sgst' => 'SGST TDS 1%', 'tds_igst' => 'IGST TDS 2%', 'other_deduction' => 'Other deduction'];
    // IGST only when a bill has IGST (another state); CGST / SGST only when a bill has them.
    $openRows = $rows->reject(fn ($r) => ! empty($r['locked']));
    if ($rows->every(fn ($r) => (float) $r['bill']->igst == 0 && (float) ($r['values']['tds_igst'] ?? 0) == 0)) unset($fields['tds_igst']);
    if ($openRows->isNotEmpty() && $openRows->every(fn ($r) => (float) $r['bill']->igst > 0 && (float) ($r['values']['tds_cgst'] ?? 0) == 0)) unset($fields['tds_cgst'], $fields['tds_sgst']);
    // One line per earlier payment: mode, UTR / cheque, dates, amounts, status.
    $payLine = function ($l) use ($money) {
        $r = $l->receipt; $cheque = in_array($r->mode, ['cheque', 'dd'], true);
        $ref = $cheque ? $r->cheque_no : $r->utr_no; $date = $cheque ? $r->cheque_date : $r->transfer_date;
        $ded = (float) $l->deducted();
        return (\App\Models\PaymentReceipt::MODES[$r->mode] ?? strtoupper($r->mode)).($ref ? ' '.$ref : '')
          .($date ? ' · '.($cheque ? 'cheque' : strtoupper($r->mode)).' date '.$date->format('d M Y') : '')
          .' · credited '.$r->credit_date->format('d M Y').' · received '.$money($l->received).($ded > 0 ? ' + deductions '.$money($ded) : '');
    };
    // New entry: each ticked row has its own mode, UTR / cheque and dates; one payment is saved per UTR / cheque (owner, 22 Dec 2026).
    // Changing a saved payment keeps one set of bank details (it is one bank credit).
    $perRow = ! $receipt->exists;
  @endphp
  <div class="wo">
    <div class="wo-head">
      <div class="wo-head-icon"><i class="bi bi-cash-coin"></i></div>
      <div class="me-auto"><h1>{{ $receipt->exists ? 'Change payment' : 'Enter payment received' }}</h1>
        <p>{{ $contract ? $contract->agency?->name.' · client: '.$contract->client?->name.' · work order '.$contract->contract_no : 'Choose the work order the client paid for' }}</p></div>
    </div>
    @if($receipt->status === 'returned' && $receipt->return_note)<div class="alert alert-warning small"><b>Returned by the Super Admin:</b> {{ $receipt->return_note }}</div>@endif
    @error('receipt')<div class="alert alert-danger small">{{ $message }}</div>@enderror
    @if($errors->any() && ! $errors->has('receipt'))<div class="alert alert-danger small">{{ $errors->first() }}</div>@endif

    @unless($receipt->exists)
      <form class="wo-bar" method="get" action="{{ route('payments.create') }}">
        <label class="wo-pick"><span>Work order</span>
          <select name="contract" class="form-select" onchange="this.form.submit()"><option value="">Choose…</option>
            @foreach($contracts as $c)<option value="{{ $c->id }}" @selected($contract?->id === $c->id)>{{ $c->contract_no }} – {{ $c->client?->short_code ?: $c->client?->name }}</option>@endforeach</select></label>
        <a class="btn btn-link px-1" href="{{ route('payments.index') }}">Back to Payments</a>
      </form>
    @endunless

    @if($contract)
      @if($rows->isEmpty())
        <div class="wo-empty"><i class="bi bi-inbox fs-3 d-block mb-2"></i>No sub-bills of this work order are waiting for payment. A sub-bill can be paid once it is <b>Submitted</b> to the client.</div>
      @else
      <form method="post" enctype="multipart/form-data" action="{{ $receipt->exists ? route('payments.update', $receipt) : route('payments.store') }}" id="pay-form">
        @csrf @if($receipt->exists) @method('PUT') @endif
        <input type="hidden" name="gem_contract_id" value="{{ $contract->id }}">
        <div class="wo-card p-3 mb-3">
          @if($perRow)<div class="small mb-2"><b>Fill all ticked rows</b> <span class="text-secondary">· type here once; it is copied into every ticked row below. Change only the rows that differ.</span></div>@endif
          <div class="row g-3">
            <div class="col-md-2"><label class="form-label small fw-semibold">Mode</label>
              <select name="mode" class="form-select" id="pay-mode">@foreach(\App\Models\PaymentReceipt::MODES as $k => $v)<option value="{{ $k }}" @selected($old('mode', $receipt->mode) === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-md-3" data-for="neft rtgs other"><label class="form-label small fw-semibold">UTR number</label><input name="utr_no" class="form-control mono" maxlength="40" value="{{ $old('utr_no', $receipt->utr_no) }}"></div>
            <div class="col-md-2" data-for="neft rtgs other"><label class="form-label small fw-semibold">NEFT / RTGS date</label><input type="date" name="transfer_date" class="form-control" value="{{ $old('transfer_date', $receipt->transfer_date?->format('Y-m-d')) }}"></div>
            <div class="col-md-2" data-for="cheque dd"><label class="form-label small fw-semibold">Cheque / DD no.</label><input name="cheque_no" class="form-control mono" maxlength="20" value="{{ $old('cheque_no', $receipt->cheque_no) }}"></div>
            <div class="col-md-2" data-for="cheque dd"><label class="form-label small fw-semibold">Cheque / DD date</label><input type="date" name="cheque_date" class="form-control" value="{{ $old('cheque_date', $receipt->cheque_date?->format('Y-m-d')) }}"></div>
            <div class="col-md-3" data-for="cheque dd"><label class="form-label small fw-semibold">Drawn on (bank)</label><input name="cheque_bank" class="form-control" maxlength="120" value="{{ $old('cheque_bank', $receipt->cheque_bank) }}"></div>
            <div class="col-md-2"><label class="form-label small fw-semibold">Credit date (bank statement)</label><input type="date" name="credit_date" class="form-control" @unless($perRow) required @endunless max="{{ now()->format('Y-m-d') }}" value="{{ $old('credit_date', $receipt->credit_date?->format('Y-m-d')) }}"></div>
            <div class="col-md-3"><label class="form-label small fw-semibold">Our account credited</label><input name="bank_account" class="form-control" maxlength="120" value="{{ $old('bank_account', $receipt->bank_account ?? $account) }}" placeholder="e.g. SBI A/c ****1234"></div>
            @unless($perRow)<div class="col-md-2"><label class="form-label small fw-semibold">Amount credited (₹)</label><input name="amount" id="pay-amount" class="form-control text-end fw-semibold" inputmode="decimal" required value="{{ $old('amount', $receipt->amount) }}"></div>@endunless
            <div class="col-md-3"><label class="form-label small fw-semibold">Payment advice (PDF / photo)</label><input type="file" name="advice" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
              @if($receipt->advice_path)<div class="small mt-1">Now: <a href="{{ route('payments.advice', $receipt) }}" target="_blank">{{ $receipt->advice_name }}</a> (a new file replaces it)</div>@endif</div>
            <div class="col-md-12"><label class="form-label small fw-semibold">Remarks</label><input name="remarks" class="form-control" maxlength="2000" value="{{ $old('remarks', $receipt->remarks) }}"></div>
          </div>
        </div>

        <div class="wo-card"><div class="table-responsive"><table class="table align-middle wo-table m-0 bills-table pay-lines">
          <thead><tr><th style="width:2rem"></th><th>Sub-bill no.</th><th>Month</th><th class="num">Before GST</th><th class="num">Still due</th>
            @foreach($fields as $f => $label)<th class="num">{{ $label }}</th>@endforeach<th class="num">Received (net)</th><th>Result</th></tr></thead>
          <tbody>
          @foreach($rows as $r)
            @php($b = $r['bill'])
            @if(! empty($r['locked']))
              {{-- Already paid in full (or fully entered and waiting for approval): shown, cannot be ticked (owner, 22 Dec 2026). --}}
              @php($waiting = $r['payments']->contains(fn ($l) => $l->receipt->status === 'pending'))
              <tr class="pay-locked">
                <td><i class="bi bi-lock-fill text-secondary" title="{{ $waiting ? 'Payment already entered, waiting for approval' : 'Payment already received in full' }}" aria-label="Locked"></i></td>
                <td><a class="mono fw-semibold text-decoration-none" href="{{ route('invoices.show', $b) }}" target="_blank">{{ $b->invoice_no }}</a></td>
                <td>{{ $b->month->format('M Y') }}</td><td class="num">{{ $money($b->taxable) }}</td><td class="num">{{ $money(0) }}</td>
                @foreach(array_keys($fields) as $f)<td class="num">{{ $money($r['payments']->sum(fn ($l) => (float) $l->{$f})) }}</td>@endforeach
                <td class="num fw-semibold">{{ $money($r['payments']->sum(fn ($l) => (float) $l->received)) }}</td>
                <td class="small">@if($waiting)<span class="text-warning-emphasis fw-semibold">Already entered · waiting for approval</span>@else<span class="text-success fw-semibold">Payment received already</span>@endif</td>
              </tr>
              <tr class="pay-history pay-locked"><td></td><td colspan="{{ 6 + count($fields) }}">
                @forelse($r['payments'] as $l)<div><i class="bi bi-bank me-1"></i><a href="{{ route('payments.show', $l->payment_receipt_id) }}" target="_blank">{{ $payLine($l) }}</a> @include('payments._status', ['r' => $l->receipt])</div>
                @empty<div>Marked paid (no payment entered here).</div>@endforelse
              </td></tr>
              @continue
            @endif
            @php($picked = old("lines.{$b->id}.pick", $r['line'] || in_array($b->id, $preselect, true) || (! $receipt->exists && ! $preselect)))
            <tr data-due="{{ $r['due'] }}" @class(['pay-has-history' => $r['payments']->isNotEmpty()])>
              <td><input class="form-check-input" type="checkbox" name="lines[{{ $b->id }}][pick]" value="1" @checked($picked) aria-label="Pay {{ $b->invoice_no }}"></td>
              <td><a class="mono fw-semibold text-decoration-none" href="{{ route('invoices.show', $b) }}" target="_blank">{{ $b->invoice_no }}</a></td>
              <td>{{ $b->month->format('M Y') }}</td><td class="num">{{ $money($b->taxable) }}</td><td class="num">{{ $money($r['due']) }}</td>
              @foreach(array_keys($fields) as $f)
                <td><input class="form-control form-control-sm text-end" style="min-width:90px" name="lines[{{ $b->id }}][{{ $f }}]" inputmode="decimal" value="{{ old("lines.{$b->id}.{$f}", $r['values'][$f] ?? '0.00') }}" ></td>
              @endforeach
              <td><input class="form-control form-control-sm text-end fw-semibold" style="min-width:110px" name="lines[{{ $b->id }}][received]" inputmode="decimal" value="{{ old("lines.{$b->id}.received", $r['values']['received'] ?? '0.00') }}"></td>
              <td class="small" data-result></td>
            </tr>
            @if($r['payments']->isNotEmpty())
              <tr class="pay-history"><td></td><td colspan="{{ 6 + count($fields) }}"><span class="text-secondary">Already received on this sub-bill:</span>
                @foreach($r['payments'] as $l)<div><i class="bi bi-bank me-1"></i><a href="{{ route('payments.show', $l->payment_receipt_id) }}" target="_blank">{{ $payLine($l) }}</a> @include('payments._status', ['r' => $l->receipt])</div>@endforeach
              </td></tr>
            @endif
            @if($perRow)
              <tr class="pay-bank" data-bank-for="{{ $b->id }}"><td></td><td colspan="{{ 6 + count($fields) }}"><div class="pay-bank-line">
                <i class="bi bi-bank text-secondary" aria-hidden="true"></i>
                <label><span>Mode</span><select class="form-select form-select-sm" name="lines[{{ $b->id }}][mode]" data-bk="mode">@foreach(\App\Models\PaymentReceipt::MODES as $k => $v)<option value="{{ $k }}" @selected(old("lines.{$b->id}.mode", $old('mode', 'neft')) === $k)>{{ $v }}</option>@endforeach</select></label>
                <label><span data-bk-label="ref">UTR number</span><input class="form-control form-control-sm mono" name="lines[{{ $b->id }}][ref]" maxlength="40" data-bk="ref" value="{{ old("lines.{$b->id}.ref") }}"></label>
                <label><span data-bk-label="ref_date">NEFT date</span><input type="date" class="form-control form-control-sm" name="lines[{{ $b->id }}][ref_date]" data-bk="ref_date" data-no-said value="{{ old("lines.{$b->id}.ref_date") }}"></label>
                <label><span>Credit date</span><input type="date" class="form-control form-control-sm" name="lines[{{ $b->id }}][credit_date]" data-bk="credit_date" data-no-said max="{{ now()->format('Y-m-d') }}" value="{{ old("lines.{$b->id}.credit_date") }}"></label>
                <span class="small pay-bank-note" data-bk-note></span>
              </div></td></tr>
            @endif
            <tr class="pay-reason" data-reason-for="{{ $b->id }}"><td></td><td colspan="{{ 6 + count($fields) }}"><input class="form-control form-control-sm" name="lines[{{ $b->id }}][other_reason]" maxlength="200" placeholder="Reason for the other deduction on {{ $b->invoice_no }} (penalty, shortfall, LD…)" value="{{ old("lines.{$b->id}.other_reason", $r['values']['other_reason'] ?? '') }}"></td></tr>
          @endforeach
          </tbody>
          <tfoot><tr class="bills-grand"><td colspan="5">Total of ticked sub-bills</td>@foreach(array_keys($fields) as $f)<td class="num" data-sum="{{ $f }}"></td>@endforeach<td class="num" data-sum="received"></td><td data-check></td></tr></tfoot>
        </table></div></div>
        @if($perRow)
          <div class="wo-card p-3 mt-3 pay-groups" id="pay-groups" aria-live="polite"><div class="d-flex flex-wrap align-items-baseline gap-2 mb-1"><b data-groups-title>Will be saved as 1 payment</b>
            <span class="small text-secondary">one per UTR / cheque, as the bank statement shows them. Check each total against the statement.</span></div>
            <table class="pay-groups-table"><tbody data-groups></tbody></table></div>
        @endif
        <p class="small text-secondary mt-2">The deductions are filled in as expected (TDS 2% and GST TDS 2% of the value before GST, rounded to the rupee). <b>Change them to what the client actually deducted</b> (see the payment advice). Received + deductions must not be more than what is still due; within ₹1 the sub-bill counts as paid in full. @if($perRow) Rows with the same UTR / cheque are added together into one payment; each payment waits for a Super Admin's approval. @else The amount credited must equal the total received. @endif</p>
        <div class="d-flex gap-2 mt-2">
          <button class="btn wo-btn-primary"><i class="bi bi-check-lg me-1"></i><span id="pay-save">{{ $receipt->exists ? 'Save changes' : 'Save payment' }}</span></button>
          {{-- Two NEFTs for one work order (owner, 7 Dec 2026): one payment = one bank credit; save this one and open the form again for the next. --}}
          @unless($receipt->exists)<button class="btn wo-btn-blue" name="next" value="1" title="Save this NEFT and open the form again for the same work order, to enter the next NEFT (its own UTR, dates and amount)"><i class="bi bi-plus-lg me-1"></i>Save and enter next NEFT</button>@endunless
          <a class="btn btn-link" href="{{ $receipt->exists ? route('payments.show', $receipt) : route('payments.index') }}">Cancel</a>
        </div>
      </form>
      @endif
    @endif
  </div>
  <script>
    (function () {
      const form = document.getElementById('pay-form');
      if (!form) return;
      const mode = document.getElementById('pay-mode'), amount = document.getElementById('pay-amount') || { value: '', addEventListener() {} };
      const perRow = {{ $perRow ? 'true' : 'false' }};
      const MODES = @json(\App\Models\PaymentReceipt::MODES);
      const cheque = m => m === 'cheque' || m === 'dd';
      const topVal = n => (form.querySelector('[name="' + n + '"]') || {}).value || '';
      // What the boxes at the top give a row: its mode, reference and dates.
      const topFor = k => { const m = topVal('mode'); return k === 'mode' ? m : k === 'ref' ? topVal(cheque(m) ? 'cheque_no' : 'utr_no')
        : k === 'ref_date' ? topVal(cheque(m) ? 'cheque_date' : 'transfer_date') : topVal('credit_date'); };
      const bankRows = () => Array.from(form.querySelectorAll('tr[data-bank-for]'));
      // A row field typed in by hand keeps its own value; the others follow the top boxes.
      bankRows().forEach(tr => tr.querySelectorAll('[data-bk]').forEach(el => {
        if (el.value !== '' && el.value !== topFor(el.dataset.bk)) el.dataset.own = '1';
        el.addEventListener('input', () => { el.dataset.own = el.value !== '' && el.value !== topFor(el.dataset.bk) ? '1' : ''; });
        el.addEventListener('change', () => { el.dataset.own = el.value !== '' && el.value !== topFor(el.dataset.bk) ? '1' : ''; });
      }));
      function syncRows() {
        if (!perRow) return;
        bankRows().forEach(tr => {
          tr.querySelectorAll('[data-bk]').forEach(el => { if (!el.dataset.own && el.value !== topFor(el.dataset.bk)) { el.value = topFor(el.dataset.bk); if (window.zDate) window.zDate(el); } });
          const m = tr.querySelector('[data-bk="mode"]').value;
          tr.querySelector('[data-bk-label="ref"]').textContent = cheque(m) ? (m === 'dd' ? 'DD no.' : 'Cheque no.') : 'UTR number';
          tr.querySelector('[data-bk-label="ref_date"]').textContent = (cheque(m) ? (m === 'dd' ? 'DD' : 'Cheque') : (MODES[m] || 'Transfer')) + ' date';
          const own = Array.from(tr.querySelectorAll('[data-bk]')).some(el => el.dataset.own);
          tr.classList.toggle('own', own);
          tr.querySelector('[data-bk-note]').innerHTML = own ? '<i class="bi bi-pencil"></i> changed for this row' : 'same as top';
        });
      }
      function groups() {
        const out = {}, fmtD = d => d ? new Date(d + 'T00:00').toLocaleDateString('en-IN', { day: '2-digit', month: 'short' }) : '—';
        bankRows().forEach(tr => {
          const id = tr.dataset.bankFor, pick = form.querySelector('[name="lines[' + id + '][pick]"]');
          if (!pick || !pick.checked) return;
          const v = k => tr.querySelector('[data-bk="' + k + '"]').value.trim();
          const m = v('mode'), ref = v('ref'), key = m + '|' + ref.replace(/\s+/g, '').toUpperCase();
          const bill = form.querySelector('tr[data-due] [name="lines[' + id + '][pick]"]').closest('tr').querySelector('a').textContent.trim();
          const got = num(form.querySelector('[name="lines[' + id + '][received]"]').value);
          const g = out[key] || (out[key] = { m, ref, d: v('ref_date'), c: v('credit_date'), bills: [], sum: 0, clash: false });
          if (g.d !== v('ref_date') || g.c !== v('credit_date')) g.clash = true;
          g.bills.push(bill); g.sum += got;
        });
        const list = Object.values(out), body = form.querySelector('[data-groups]');
        let total = 0;
        body.innerHTML = list.map((g, i) => { total += g.sum; return '<tr' + (g.clash ? ' class="text-danger"' : '') + '><td>' + (i + 1) + '.</td><td>' + (MODES[g.m] || g.m) + '</td><td class="mono">'
          + (g.ref ? g.ref.replace(/</g, '&lt;') : '<span class="text-danger">UTR / cheque no. missing</span>') + '</td><td>' + fmtD(g.d) + ' → credited ' + fmtD(g.c)
          + (g.clash ? ' <b>· same number with different dates</b>' : '') + '</td><td>' + g.bills.join(', ') + '</td><td class="num fw-semibold">₹' + fmt(g.sum) + '</td></tr>'; }).join('')
          + (list.length > 1 ? '<tr class="pay-groups-total"><td></td><td colspan="4" class="small text-secondary">Rows with the same UTR / cheque are added together into one payment.</td><td class="num fw-bold">₹' + fmt(total) + '</td></tr>' : '');
        const n = list.length;
        form.querySelector('[data-groups-title]').textContent = 'Will be saved as ' + n + ' payment' + (n === 1 ? '' : 's');
        document.getElementById('pay-save').textContent = n > 1 ? 'Save ' + n + ' payments' : 'Save payment';
      }
      const showMode = () => form.querySelectorAll('[data-for]').forEach(el => el.classList.toggle('d-none', !el.dataset.for.split(' ').includes(mode.value)));
      mode.addEventListener('change', showMode); showMode();
      const num = v => { const n = parseFloat(String(v).replace(/,/g, '')); return isNaN(n) ? 0 : n; };
      const fmt = n => n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      const keys = @json(array_keys($fields));
      let amountTouched = amount.value !== '';
      amount.addEventListener('input', () => { amountTouched = true; update(); });
      function update() {
        const sums = { received: 0 }; keys.forEach(k => sums[k] = 0);
        form.querySelectorAll('tr[data-due]').forEach(tr => {
          const on = tr.querySelector('[name$="[pick]"]').checked, id = tr.querySelector('[name$="[pick]"]').name.match(/\d+/)[0];
          tr.querySelectorAll('input:not([type=checkbox])').forEach(i => i.disabled = !on);
          tr.classList.toggle('opacity-50', !on);
          const bank = form.querySelector('[data-bank-for="' + id + '"]');
          if (bank) { bank.classList.toggle('d-none', !on); bank.querySelectorAll('input, select').forEach(i => i.disabled = !on); }
          const val = k => num(tr.querySelector('[name$="[' + k + ']"]').value);
          const other = val('other_deduction');
          const reason = form.querySelector('[data-reason-for="' + id + '"]');
          reason.classList.toggle('d-none', !on || other <= 0);
          reason.querySelector('input').disabled = !on;
          const res = tr.querySelector('[data-result]');
          if (!on) { res.textContent = ''; return; }
          let settles = val('received'); keys.forEach(k => { sums[k] += val(k); settles += val(k); });
          sums.received += val('received');
          const left = num(tr.dataset.due) - settles;
          res.innerHTML = left > 1 ? '<span class="text-warning-emphasis">Part paid · ₹' + fmt(left) + ' left</span>'
            : (left < -1 ? '<span class="text-danger">More than due by ₹' + fmt(-left) + '</span>' : '<span class="text-success fw-semibold">Paid in full</span>');
        });
        keys.concat(['received']).forEach(k => form.querySelector('[data-sum="' + k + '"]').textContent = '₹' + fmt(sums[k]));
        if (perRow) { syncRows(); groups(); return; }
        if (!amountTouched) amount.value = sums.received.toFixed(2);
        const diff = num(amount.value) - sums.received;
        form.querySelector('[data-check]').innerHTML = Math.abs(diff) < 0.005 ? '<span class="text-white">= amount credited</span>' : '<span class="text-warning">Amount credited differs by ₹' + fmt(diff) + '</span>';
      }
      form.addEventListener('input', update); form.addEventListener('change', update); update();
    })();
  </script>
</x-layouts.app>
