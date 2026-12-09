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
</style>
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
  <thead><tr><th style="width:5%">Sl</th><th>Particulars / description of service</th><th style="width:10%">No. of manpower</th><th style="width:11%">Working days</th><th style="width:12%">Rate</th><th style="width:16%">Amount (₹)</th></tr></thead>
  <tbody>
    @foreach($posts as $p)
      <tr><td class="c">{{ $loop->iteration }}</td><td>{{ $p['designation'] }}</td><td class="c">{{ $p['qty'] }}</td><td class="c">{{ $p['days'] }}</td>
        <td class="r">{{ $rs($p['rate']) }}{{ $p['daily'] ? ' /day' : ' /month' }}</td><td class="r">{{ $rs($p['amount']) }}</td></tr>
    @endforeach
    @if(count($posts) > 1)<tr class="sum"><td></td><td>Total wages</td><td class="c">{{ collect($posts)->sum('qty') }}</td><td class="c">{{ rtrim(rtrim(number_format(collect($posts)->sum(fn ($p) => (float) $p['days']), 2, '.', ''), '0'), '.') }}</td><td></td><td class="r">{{ $rs(collect($posts)->sum(fn ($p) => (float) $p['amount'])) }}</td></tr>@endif
    @foreach($rows as $row)
      <tr @class(['sum' => $row['kind'] === 'sum', 'man' => $row['kind'] === 'manual'])><td></td><td colspan="4">{{ $row['label'] }}@if($row['basis'])<span class="muted"> &nbsp;({{ $row['basis'] }})</span>@endif</td><td class="r">{{ $rs($row['amount']) }}</td></tr>
    @endforeach
    <tr class="big"><td></td><td colspan="4">GRAND TOTAL</td><td class="r">{{ $rs($invoice->total) }}</td></tr>
    <tr><td></td><td colspan="4">Rounding off ({{ $rounding >= 0 ? '+' : '' }}{{ number_format($rounding, 2) }})</td><td class="r b">{{ $rs($invoice->rounded_total) }}</td></tr>
    <tr><td colspan="6"><b>In words:</b> {{ $invoice->amountInWords() }}</td></tr>
  </tbody>
</table>
<table style="margin-top:-1px">
  <tr><td style="width:60%"><b>Bank details:</b> {{ $agency->name }}<br>A/C No: {{ $agency->bank_account_no ?: '____________' }} · IFSC: {{ $agency->bank_ifsc ?: '________' }}@if($agency->bank_name)<br>{{ $agency->bank_name }}@if($agency->bank_branch), {{ $agency->bank_branch }}@endif @endif</td>
    <td class="c" style="height:70px;vertical-align:bottom">For {{ strtoupper($agency->name) }}<br><br><br>{{ $agency->signatory_title ?: 'Managing Partner' }}</td></tr>
</table>
</div>
