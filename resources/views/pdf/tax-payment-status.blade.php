{{-- Payment status of a tax invoice (owner, 22 Dec 2026): payments against each sub-bill, a separate statement next to the
     tax invoice (which is never changed). $s = TaxPaymentStatus::for($tax). Green = received in full, amber = entered and
     waiting for approval, red = not received / part received. --}}
@php($address = trim(preg_replace('/,?\s*\n\s*/', ', ', (string) $agency->address)))
@php($rs = fn ($v) => inr((float) $v, true))
@php($bg = ['paid' => '#e9f7ef', 'waiting' => '#fff6e0', 'part' => '#fdecec', 'due' => '#fdecec'])
@php($fg = ['paid' => '#146c43', 'waiting' => '#8a5a00', 'part' => '#b02a37', 'due' => '#b02a37'])
@php($gstTds = fn ($l) => (float) $l->tds_cgst + (float) $l->tds_sgst + (float) $l->tds_igst)
@php($all = $s['rows']->flatMap(fn ($r) => $r['lines'])->filter(fn ($l) => $l->receipt->status === 'approved'))
<html><head><meta charset="utf-8">
<style>
  @page { margin: 22px 26px 28px; }
  body { font-family: "DejaVu Sans", sans-serif; font-size: 8.6px; color: #111; }
  table { width: 100%; border-collapse: collapse; }
  td, th { border: 1px solid #555; padding: 3px 4px; vertical-align: top; }
  th { background: #eef2f7; font-weight: bold; text-align: center; vertical-align: middle; }
  .r { text-align: right; } .c { text-align: center; } .b { font-weight: bold; } .nw { white-space: nowrap; }
  .nb td { border: 0; padding: 1px 0; }
  .pay { margin-bottom: 2px; }
  .muted { color: #555; }
</style></head><body>
<table>
  <tr><td class="c" style="padding:5px 4px">
    <div class="b" style="font-size:15px;letter-spacing:1px">{{ strtoupper($agency->name) }}</div>
    <div>{{ $address }}</div>
    @if($agency->gstin)<div>GSTIN: {{ $agency->gstin }}</div>@endif
  </td></tr>
  <tr><td class="c b" style="font-size:12px">PAYMENT STATUS – TAX INVOICE {{ $tax->number }}</td></tr>
</table>
<table class="nb" style="margin:6px 0">
  <tr><td style="width:60%"><b>Client:</b> {{ $client?->name }}</td><td><b>Tax invoice:</b> {{ $tax->number }} dated {{ $tax->invoice_date->format('d/m/Y') }}</td></tr>
  <tr><td><b>{{ ($tax->contract?->contract_type === 'offline') ? 'Work order' : 'GeM contract' }}:</b> {{ $tax->contract?->contract_no }}</td><td><b>Bill month:</b> {{ $tax->month->format('F Y') }} &nbsp; <b>Invoice amount:</b> {{ $rs($tax->rounded_total) }}</td></tr>
</table>
<table>
  <thead><tr>
    <th style="width:3%">S.No</th><th style="width:12%">Sub-bill no.</th><th style="width:17%">Project</th><th style="width:8%">Bill amount</th>
    <th style="width:15%">NEFT / RTGS / cheque</th><th style="width:7%">Credit date</th><th style="width:8%">Received</th>
    <th style="width:6%">TDS</th><th style="width:6%">GST TDS</th><th style="width:5%">Other</th><th style="width:5%">Payment</th>
    <th style="width:8%">Still due</th>
  </tr></thead>
  <tbody>
  @foreach($s['rows'] as $i => $r)
    @php($b = $r['bill'])
    <tr style="background:{{ $bg[$r['state']] }}">
      <td class="c">{{ $i + 1 }}</td>
      <td class="nw">{{ $b->invoice_no }}</td>
      <td>{{ $b->project?->name }}</td>
      <td class="r nw">{{ $rs($b->rounded_total) }}</td>
      <td>@forelse($r['lines'] as $l)<div class="pay nw">{{ \App\Services\Payments\TaxPaymentStatus::reference($l->receipt) }}</div>@empty<span class="muted">—</span>@endforelse</td>
      <td class="c">@foreach($r['lines'] as $l)<div class="pay nw">{{ $l->receipt->credit_date->format('d/m/Y') }}</div>@endforeach</td>
      <td class="r">@foreach($r['lines'] as $l)<div class="pay nw">{{ $rs($l->received) }}</div>@endforeach</td>
      <td class="r">@foreach($r['lines'] as $l)<div class="pay nw">{{ $rs($l->tds_it) }}</div>@endforeach</td>
      <td class="r">@foreach($r['lines'] as $l)<div class="pay nw">{{ $rs($gstTds($l)) }}</div>@endforeach</td>
      <td class="r">@foreach($r['lines'] as $l)<div class="pay nw">{{ $rs($l->other_deduction) }}</div>@endforeach</td>
      <td class="c">@foreach($r['lines'] as $l)<div class="pay nw">{{ $l->receipt->status === 'approved' ? 'Approved' : 'Waiting' }}</div>@endforeach</td>
      <td class="r nw b" style="color:{{ $fg[$r['state']] }}">{{ $r['due'] > 0 ? $rs($r['due']) : 'Nil' }}<div style="font-weight:normal;font-size:7.6px">{{ \App\Services\Payments\TaxPaymentStatus::LABELS[$r['state']] }}</div></td>
    </tr>
  @endforeach
  </tbody>
  <tfoot><tr class="b" style="background:#eef2f7">
    <td colspan="3" class="r">Total · {{ $s['rows']->count() }} {{ \Illuminate\Support\Str::plural('sub-bill', $s['rows']->count()) }}</td>
    <td class="r nw">{{ $rs($s['total']) }}</td><td colspan="2"></td>
    <td class="r nw">{{ $rs($s['got']) }}</td>
    <td class="r nw">{{ $rs($all->sum(fn ($l) => (float) $l->tds_it)) }}</td>
    <td class="r nw">{{ $rs($all->sum($gstTds)) }}</td>
    <td class="r nw">{{ $rs($all->sum(fn ($l) => (float) $l->other_deduction)) }}</td>
    <td></td>
    <td class="r nw">{{ $rs($s['due']) }}</td>
  </tr></tfoot>
</table>
<div style="margin-top:6px" class="muted">
  Totals of Received, TDS, GST TDS and Other count approved payments only. "Waiting" = payment entered, not yet approved, not counted as received.
  Green rows = received in full, amber = waiting for approval, red = not received or part received.
</div>
<div style="margin-top:3px" class="muted">Statement of payments as on {{ now()->timezone('Asia/Kolkata')->format('d/m/Y, h:i A') }}. This is not a tax invoice.</div>
</body></html>
