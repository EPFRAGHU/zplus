{{-- Direct bill = tax invoice of a Z Plus work order (owner, 9 Dec 2026), in the owner's own TAX INVOICE format (CPWD /
     ASI / CRPF bills, Oct 2026): text header, invoice and reference no., contract, from / to, period, one row per post
     (persons × days × rate), the lines below it as worked out, GST, grand total, rounding off and words. The same markup
     is shown live on the bill page and printed in the PDF / Word file. Needs $invoice, $agency, $client, $contract. --}}
@php($rs = fn ($v) => number_format((float) $v, 2))
@php($rows = $invoice->bill_rows['rows'] ?? [])
@php($posts = $invoice->bill_rows['posts'] ?? [])
@php($epfNo = \App\Support\AgencyDetails::epf($agency))
@php($esicNo = \App\Support\AgencyDetails::esic($agency))
@php($phone = $agency->phones ?: $agency->phone)
@php($from = $invoice->period_from ?? $invoice->month->startOfMonth())
@php($to = $invoice->period_to ?? $invoice->month->endOfMonth())
@php($wholeMonth = $from->toDateString() === $invoice->month->startOfMonth()->toDateString() && $to->toDateString() === $invoice->month->endOfMonth()->toDateString())
@php($rounding = round((float) $invoice->rounded_total - (float) $invoice->total, 2))
{{-- Bill layouts per work order (owner, 20 Dec 2026): ASI sheet, TBPM letter-head, Khurda place-wise rows. Same figures. --}}
@php($layout = $contract->wageRule?->bill_layout ?? 'standard')
@php($ord = fn ($d) => $d->format('j').(in_array($d->day % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$d->day % 10] ?? 'th')).' '.$d->format('M Y'))
@php($period = $ord($from).' To '.$ord($to))
@php($perMonth = fn ($p) => $p['daily'] ? (float) $p['rate'] * 30 : (float) $p['rate'])
@php($perDay = fn ($p) => $p['daily'] ? (float) $p['rate'] : (float) $p['rate'] / 30)
@php($sign = $contract->wageRule?->bill_sign_note)
@php($msName = preg_match('/^M\/?S\b/i', trim((string) $agency->name)) ? strtoupper($agency->name) : 'M/S '.strtoupper($agency->name))
@php($intro = filled($contract->wageRule?->bill_intro) ? str_replace('{period}', $period, $contract->wageRule->bill_intro) : null)
<div class="dbill">
<style>
  .dbill { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 10.5px; color: #111; background: #fff; }
  .dbill table { width: 100%; border-collapse: collapse; }
  .dbill td, .dbill th { border: 1px solid #333; padding: 3px 5px; vertical-align: top; }
  .dbill th { font-weight: bold; background: #f2f2f2; text-align: center; }
  .dbill .r { text-align: right; } .dbill .c { text-align: center; } .dbill .b { font-weight: bold; }
  .dbill .nb td { border: 0; padding: 1px 0; }
  .dbill .sum td { font-weight: bold; background: #fafafa; }
  .dbill .man td { color: #6b3d00; }
  .dbill .big td { font-size: 12px; font-weight: bold; }
  .dbill .muted { color: #555; font-size: 9.5px; }
  .dbill .place { font-weight: bold; font-style: italic; } .dbill .desig { font-weight: bold; font-style: italic; text-transform: uppercase; }
</style>
@if($layout === 'asi')
@php($n = 0)
<table>
  <tr><td class="c" colspan="2">
    <div class="b" style="font-size:15px">{{ strtoupper($agency->name) }}</div>
    <div>{{ \App\Support\AgencyDetails::address($agency) }}</div>
    <div>{{ collect([$agency->gstin ? 'GSTIN- '.$agency->gstin : null, $phone ? 'MOB- '.$phone : null])->filter()->implode(', ') }}</div>
    @if($agency->email)<div>Email ID- {{ $agency->email }}</div>@endif
  </td></tr>
  <tr><td class="c b" colspan="2" style="font-size:14px;letter-spacing:1px">TAX INVOICE</td></tr>
  <tr><td style="width:60%"><b>Invoice No-</b> {{ $invoice->invoice_no }}@if($invoice->ref_no)<br><b>Ref No:</b> {{ $invoice->ref_no }}@endif</td><td class="r"><b>Date:-</b> {{ $invoice->invoice_date->format('d.m.Y') }}</td></tr>
  <tr><td colspan="2"><b>{{ $contract->contract_type === 'offline' ? 'WORK ORDER' : 'CONTRACT' }} NO-</b>{{ $contract->contract_no }}@if($contract->contract_date) &nbsp; <b>Generated Date:</b> {{ $contract->contract_date->format('d-F-Y') }}@endif</td></tr>
  <tr><td><b>FROM</b><br>{{ strtoupper($agency->name) }}<br><span class="muted">{{ \App\Support\AgencyDetails::address($agency) }}@if($agency->gstin)<br>GSTIN- {{ $agency->gstin }}@endif @if($phone)<br>MOB- {{ $phone }}@endif</span></td>
    <td><b>TO</b><br>{{ $client->addressee ? $client->addressee.',' : '' }}<br><span class="muted">{!! nl2br(e($client->billing_address ?: $client->name)) !!}</span>@if($client->gstin)<br><span class="muted">GSTIN: {{ $client->gstin }}</span>@endif</td></tr>
  <tr><td colspan="2"><b>Category of Service:</b> Manpower Service</td></tr>
  <tr><td colspan="2"><b>Bank Detail of Company:-</b> Account Holder- {{ strtoupper($agency->name) }}, Bank A/C: {{ $agency->bank_account_no ?: '____________' }}, Bank IFSC: {{ $agency->bank_ifsc ?: '________' }}@if($agency->bank_name), Bank Name: {{ $agency->bank_name }}@if($agency->bank_branch) ({{ $agency->bank_branch }})@endif @endif</td></tr>
  <tr><td colspan="2" class="c b">Particulars/Description of Service</td></tr>
  <tr><td colspan="2"><b>Bill for the period from :-</b> {{ $ord($from) }} to {{ $ord($to) }} &nbsp;&nbsp;&nbsp; <b>Month-</b> {{ $invoice->month->format('F-Y') }}</td></tr>
</table>
<table style="margin-top:-1px">
  <thead><tr><th style="width:6%">Sl No</th><th style="width:12%">HSN CODE</th><th>Sub-Divn</th><th style="width:11%">No of Manpower</th><th style="width:13%">Total no of Working Days</th><th style="width:11%">Basic Wages</th><th style="width:15%">Amount (In Rs.)</th></tr></thead>
  <tbody>
    @foreach($posts as $p)
      @php($n++)
      <tr><td class="c">{{ $n }}</td><td class="c">{{ $contract->sac_code ?: '998514' }}</td><td class="c">{{ $p['place'] ?? null ?: ($client->short_code ?: $p['designation']) }}</td><td class="c">{{ $p['qty'] }}</td><td class="c">{{ $p['days'] }}</td><td class="r">{{ $rs($p['rate']) }}</td><td class="r">{{ $rs($p['amount']) }}</td></tr>
    @endforeach
    @php($beforeSub = true)
    @foreach($rows as $row)
      @php($code = $row['code'] ?? null)
      @if($code === 'subtotal' || $row['kind'] === 'sum')@php($beforeSub = false)@endif
      @if($code === 'sc' && ! empty($row['incl_gst']))
        <tr><td></td><td colspan="5">Service Charge @ {{ $row['pct'] }}% on {{ $row['on'] === 'sub-total' ? 'sub total' : $row['on'] }} (including GST)</td><td class="r">{{ $rs($row['gross']) }}</td></tr>
        <tr><td></td><td colspan="5">Service Charge @ {{ $row['pct'] }}% on {{ $row['on'] === 'sub-total' ? 'sub total' : $row['on'] }} (Excluding GST)</td><td class="r">{{ $rs($row['amount']) }}</td></tr>
      @elseif($code === 'cgst' || $code === 'sgst' || $code === 'igst')
        <tr><td></td><td colspan="3">{{ $code === 'sgst' ? '' : 'GST @ '.rtrim(rtrim(number_format((float) ($contract->gst_percent ?? 18), 2), '0'), '.').'%' }}</td><td colspan="2">{{ str_replace(' @ ', '@', $row['label']) }}</td><td class="r">{{ $rs($row['amount']) }}</td></tr>
      @else
        @php($numbered = $beforeSub && $row['kind'] !== 'sum')
        @if($numbered)@php($n++)@endif
        <tr @class(['sum' => $row['kind'] === 'sum', 'man' => $row['kind'] === 'manual'])><td class="c">{{ $numbered ? $n : '' }}</td><td colspan="5">{{ match ($code) { 'subtotal' => 'Sub Total', 'taxable' => 'Total', 'esi' => str_replace('ESI @ 3.25% (employer share)', 'ESI @ 3.25%', $row['label']), default => $row['label'] } }}</td><td class="r">{{ $rs($row['amount']) }}</td></tr>
      @endif
    @endforeach
    <tr class="big"><td></td><td colspan="5">GRAND TOTAL</td><td class="r">{{ $rs($invoice->total) }}</td></tr>
    <tr><td></td><td colspan="5">Rounding off</td><td class="r b">{{ $rs($invoice->rounded_total) }}</td></tr>
    <tr><td colspan="7"><b>In Words:</b> ( {{ $invoice->amountInWords() }} )</td></tr>
  </tbody>
</table>
<table style="margin-top:-1px"><tr><td style="width:55%;border-right:0"></td><td class="c" style="height:80px;vertical-align:bottom;border-left:0">{{ $msName }}<br><br><br>{{ $agency->signatory_title ?: 'Managing Partner' }}@if($sign)<br><span class="muted">{{ $sign }}</span>@endif</td></tr></table>
@elseif($layout === 'tbpm')
@php($tLabel = fn ($row) => match ($row['code'] ?? null) {
    'esi' => 'ESIC ('.($row['pct'] ?? '3.25').'%) Cont. Employer share',
    'epf' => 'EPF ('.($row['pct'] ?? '13').'%) Cont. Employer share',
    'edli' => 'EDLI ('.($row['pct'] ?? '0.5').'%)', 'pf_admin' => 'PF administrative charges ('.($row['pct'] ?? '0.5').'%)',
    'subtotal' => 'Total Including EPF/ESIC',
    'sc' => 'Service charge (Including '.str_replace(['wages + EPF + ESI', 'sub-total'], ['Wages, EPF, ESIC', 'Wages, EPF, ESIC'], $row['on'] ?? 'wages').') @ '.($row['pct'] ?? '').'%',
    'taxable' => 'Total Amount including EPF, ESIC and Service Charge',
    'cgst' => str_replace('CGST @ ', 'CGST @', $row['label']).' On total by GOI', 'sgst' => str_replace('SGST @ ', 'SGST @', $row['label']).' On total by the GOI',
    'igst' => $row['label'].' On total by GOI',
    default => $row['label'],
})
{{-- ESIC is shown before EPF on the TBPM bill --}}
@php($tRows = (function (array $r) { $codes = array_map(fn ($x) => $x['code'] ?? null, $r); $e = array_search('esi', $codes, true); $p = null; foreach ($codes as $i => $c) { if (in_array($c, ['epf', 'edli', 'pf_admin'], true)) { $p = $i; break; } } if ($e !== false && $p !== null && $e > $p) { $row = $r[$e]; unset($r[$e]); $r = array_values($r); array_splice($r, $p, 0, [$row]); } return $r; })($rows))
<table>
  <tr><td class="c" style="border-bottom:0"><div class="b" style="font-size:16px;letter-spacing:2px">BILL</div>
    <div class="b" style="font-size:15px">{{ $msName }}</div>
    <div>{{ \App\Support\AgencyDetails::address($agency) }}</div>
    <div>{{ collect([$phone ? 'Mob: '.$phone : null, $epfNo ? 'EPF Regd No: '.$epfNo : null])->filter()->implode(', ') }}</div>
    <div>{{ collect([$esicNo ? 'ESIC Regd No: '.$esicNo : null, $agency->gstin ? 'GSTIN NO: '.$agency->gstin : null])->filter()->implode(', ') }}</div></td></tr>
  <tr><td class="b">Date: {{ $invoice->invoice_date->format('d.m.Y') }} &nbsp;&nbsp; Month - {{ $invoice->month->format('F-y') }} &nbsp;&nbsp;&nbsp;&nbsp; SL No:- {{ $invoice->invoice_no }}@if($invoice->ref_no) &nbsp; (Ref: {{ $invoice->ref_no }})@endif</td></tr>
  <tr><td>To<br>{{ $client->addressee ?: '' }}@if($client->addressee)<br>@endif{{ $client->name }}<br>{!! nl2br(e($client->billing_address ?: '')) !!}@if($client->gstin)<br>GSTIN: {{ $client->gstin }}@endif</td></tr>
</table>
<table style="margin-top:-1px">
  <thead><tr><th style="width:6%">SL NO</th><th>DESCRIPTION</th><th style="width:9%">QUANTITY</th><th style="width:10%">Nos of Working Day</th><th style="width:11%">Rate per day/ head/8hrs</th><th style="width:12%">Rate per Month/ head/8hrs</th><th style="width:14%">Amount</th></tr></thead>
  <tbody>
    @if($intro)<tr><td></td><td colspan="6" class="b">{!! nl2br(e($intro)) !!}</td></tr>@endif
    @foreach($posts as $p)
      <tr><td class="c">{{ $loop->iteration }}</td><td class="b">{{ strtoupper($p['designation']) }}@if(! empty($p['place']))<div class="muted">{{ $p['place'] }}</div>@endif @if(! empty($p['note']))<div>{{ $p['note'] }}</div>@endif</td>
        <td class="c">{{ $p['qty'] }}</td><td class="c">{{ $p['days'] }}</td><td class="r">{{ $rs($perDay($p)) }}</td><td class="r">{{ $rs($perMonth($p)) }}</td><td class="r">{{ $rs($p['amount']) }}</td></tr>
    @endforeach
    <tr class="sum"><td></td><td>Total Monthly Wages</td><td class="c">{{ collect($posts)->sum('qty') }}</td><td class="c">{{ rtrim(rtrim(number_format(collect($posts)->sum(fn ($p) => (float) $p['days']), 2, '.', ''), '0'), '.') }}</td><td colspan="2"></td><td class="r">{{ $rs(collect($posts)->sum(fn ($p) => (float) $p['amount'])) }}</td></tr>
    @foreach($tRows as $row)
      <tr @class(['sum' => $row['kind'] === 'sum', 'man' => $row['kind'] === 'manual'])><td class="c">{{ $row['kind'] === 'sum' ? '' : 'Add' }}</td><td colspan="5">{{ $tLabel($row) }}</td><td class="r">{{ $rs($row['amount']) }}</td></tr>
    @endforeach
    <tr class="big"><td class="c">Add</td><td colspan="5">Grand Total</td><td class="r">{{ $rs($invoice->total) }}</td></tr>
    <tr><td></td><td colspan="5">Rounding off ({{ $rounding >= 0 ? '+' : '' }}{{ number_format($rounding, 2) }})</td><td class="r b">{{ $rs($invoice->rounded_total) }}</td></tr>
    <tr><td colspan="7" class="b">({{ $invoice->amountInWords() }})</td></tr>
  </tbody>
</table>
<table style="margin-top:-1px"><tr><td style="width:55%;border-right:0"></td><td class="c" style="height:80px;vertical-align:bottom;border-left:0">{{ $msName }}<br><br><br>{{ $agency->signatory_title ?: 'Managing Partner' }}@if($sign)<br>{{ $sign }}@endif</td></tr></table>
@else
<table>
  <tr><td class="c" colspan="2">
    <div class="b" style="font-size:15px">{{ strtoupper($agency->name) }}</div>
    <div>{{ \App\Support\AgencyDetails::address($agency) }}</div>
    <div class="muted">{{ collect([$phone ? 'Mob: '.$phone : null, $epfNo ? 'EPF Regd No: '.$epfNo : null, $esicNo ? 'ESIC Regd No: '.$esicNo : null])->filter()->implode(' · ') }}</div>
    <div class="muted">{{ collect([$agency->gstin ? 'GSTIN: '.$agency->gstin : null, $agency->pan ? 'PAN: '.$agency->pan : null])->filter()->implode(' · ') }}</div>
  </td></tr>
  <tr><td class="c b" colspan="2" style="font-size:14px;letter-spacing:1px">TAX INVOICE</td></tr>
  <tr><td style="width:60%"><b>Invoice No:</b> {{ $invoice->invoice_no }}@if($invoice->ref_no)<br><b>Ref No:</b> {{ $invoice->ref_no }}@endif</td>
    <td class="r"><b>Date:</b> {{ $invoice->invoice_date->format('d.m.Y') }}<br><b>Invoice month:</b> {{ $invoice->month->format('F Y') }}</td></tr>
  <tr><td colspan="2"><b>{{ $contract->contract_type === 'offline' ? 'WORK ORDER' : 'CONTRACT' }} NO:</b> {{ $contract->contract_no }}@if($contract->contract_date) &nbsp;Dt. {{ $contract->contract_date->format('d.m.Y') }}@endif
    &nbsp;·&nbsp; <b>State:</b> Odisha (21) &nbsp;·&nbsp; <b>Reverse charge:</b> No</td></tr>
  <tr><td><b>FROM</b><br>{{ $agency->name }}<br><span class="muted">{{ \App\Support\AgencyDetails::address($agency) }}</span></td>
    <td><b>TO</b><br>{{ $client->addressee ? $client->addressee.',' : '' }} {{ $client->name }}<br><span class="muted">{!! nl2br(e($client->billing_address ?: '')) !!}</span>@if($client->gstin)<br><span class="muted">GSTIN: {{ $client->gstin }}</span>@endif</td></tr>
  <tr><td colspan="2"><b>Category of service:</b> Manpower service (SAC {{ $contract->sac_code ?: '998514' }}) &nbsp;·&nbsp;
    <b>{{ $wholeMonth ? 'Month' : 'Bill for the period' }}:</b> {{ $wholeMonth ? $invoice->month->format('F Y') : 'from '.$from->format('d.m.Y').' to '.$to->format('d.m.Y') }}</td></tr>
</table>
<table style="margin-top:-1px">
  @if($layout === 'hostel')
  <thead><tr><th style="width:5%">Sl</th><th>Particulars / description of service</th><th style="width:8%">Qty</th><th style="width:9%">Days</th><th style="width:11%">Rate per day</th><th style="width:11%">Rate per month</th><th style="width:15%">Amount (₹)</th></tr></thead>
  @else
  <thead><tr><th style="width:5%">Sl</th><th>Particulars / description of service</th><th style="width:10%">No. of manpower</th><th style="width:11%">Working days</th><th style="width:12%">Rate</th><th style="width:16%">Amount (₹)</th></tr></thead>
  @endif
  @php($span = $layout === 'hostel' ? 5 : 4)
  <tbody>
    @foreach($posts as $p)
      @if($layout === 'hostel')
      <tr><td class="c">{{ $loop->iteration }}</td><td>@if(! empty($p['place']))<div class="place">{{ $p['place'] }}</div>@endif<div class="desig">{{ $p['designation'] }}</div>@if(! empty($p['note']))<div class="muted">{{ $p['note'] }}</div>@endif</td>
        <td class="c">{{ $p['qty'] }}</td><td class="c">{{ $p['days'] }}</td><td class="r">{{ $rs($perDay($p)) }}</td><td class="r">{{ $rs($perMonth($p)) }}</td><td class="r">{{ $rs($p['amount']) }}</td></tr>
      @else
      <tr><td class="c">{{ $loop->iteration }}</td><td>{{ $p['designation'] }}</td><td class="c">{{ $p['qty'] }}</td><td class="c">{{ $p['days'] }}</td>
        <td class="r">{{ $rs($p['rate']) }}{{ $p['daily'] ? ' /day' : ' /month' }}</td><td class="r">{{ $rs($p['amount']) }}</td></tr>
      @endif
    @endforeach
    @if(count($posts) > 1)<tr class="sum"><td></td><td>Total wages</td><td class="c">{{ collect($posts)->sum('qty') }}</td><td class="c">{{ rtrim(rtrim(number_format(collect($posts)->sum(fn ($p) => (float) $p['days']), 2, '.', ''), '0'), '.') }}</td><td @if($layout === 'hostel') colspan="2" @endif></td><td class="r">{{ $rs(collect($posts)->sum(fn ($p) => (float) $p['amount'])) }}</td></tr>@endif
    @foreach($rows as $row)
      <tr @class(['sum' => $row['kind'] === 'sum', 'man' => $row['kind'] === 'manual'])><td></td><td colspan="{{ $span }}">{{ $row['label'] }}@if($row['basis'])<span class="muted"> &nbsp;({{ $row['basis'] }})</span>@endif</td><td class="r">{{ $rs($row['amount']) }}</td></tr>
    @endforeach
    <tr class="big"><td></td><td colspan="{{ $span }}">GRAND TOTAL</td><td class="r">{{ $rs($invoice->total) }}</td></tr>
    <tr><td></td><td colspan="{{ $span }}">Rounding off ({{ $rounding >= 0 ? '+' : '' }}{{ number_format($rounding, 2) }})</td><td class="r b">{{ $rs($invoice->rounded_total) }}</td></tr>
    <tr><td colspan="{{ $span + 2 }}"><b>In words:</b> {{ $invoice->amountInWords() }}</td></tr>
  </tbody>
</table>
<table style="margin-top:-1px">
  <tr><td style="width:60%"><b>Bank details:</b> {{ $agency->name }}<br>A/C No: {{ $agency->bank_account_no ?: '____________' }} · IFSC: {{ $agency->bank_ifsc ?: '________' }}@if($agency->bank_name)<br>{{ $agency->bank_name }}@if($agency->bank_branch), {{ $agency->bank_branch }}@endif @endif</td>
    <td class="c" style="height:70px;vertical-align:bottom">For {{ strtoupper($agency->name) }}<br><br><br>{{ $agency->signatory_title ?: 'Managing Partner' }}</td></tr>
</table>
@endif
</div>
