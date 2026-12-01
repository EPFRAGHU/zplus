{{-- Forwarding letter for a tax invoice (owner, 1 Dec 2026): one per work order and month, on the agency's letterhead, in the
     sub-bill covering letter's wording, with the enclosed sub-bills listed. No cell spans rows. --}}
@php
  $contract = $tax->contract ?? $tax->subBills->first()?->contract;
  $bills = $tax->subBills;
  $billsTotal = $bills->sum(fn ($b) => (float) $b->rounded_total);
  $money = fn ($v) => number_format((float) $v, 2, '.', '');
@endphp
<html><head><meta charset="utf-8">@include('pdf._style')
<style>
  .enc { width: 100%; border-collapse: collapse; font-size: 11px; margin: 4px 0 8px; }
  .enc td, .enc th { border: 1px solid #333; padding: 3px 5px; }
  .enc th { background: #f1f1f1; text-align: center; }
  .enc .r { text-align: right; white-space: nowrap; } .enc .c { text-align: center; }
  .enc .tot td { font-weight: bold; }
</style></head><body class="letter">
@include('pdf._letterhead-footer')
<div style="font-family:'DejaVu Sans',sans-serif">@include('pdf._letterhead')</div>
<table style="font-size:11px;margin-bottom:4px"><tr><td>Ref. No. {{ $tax->number }}</td><td class="r">Date: {{ $tax->invoice_date->format('d/m/Y') }}</td></tr></table>
<p>To,<br>{{ $client->addressee ?? 'The Administrative Officer' }},<br>{!! nl2br(e($client->billing_address ?: $client->name)) !!}</p>
<table style="font-size:11px;margin-bottom:6px"><tr><td><b>Agency:</b> {{ $agency->name }}</td><td class="r"><b>Client:</b> {{ $client->name }}</td></tr></table>
<p><b>Sub:</b> Submission of Tax Invoice for the Month of {{ $tax->month->format('M-Y') }}</p>
@if($contract)
<p><b>Ref:</b> Your good office work Order No GeM Contract No:- {{ $contract->contract_no }}{{ $contract->bid_no ? ' & Bid No:- '.$contract->bid_no : '' }}{{ $contract->contract_date ? ' Dated :- '.$contract->contract_date->format('d/m/Y') : '' }}</p>
@endif
<p>Sir,</p>
<p style="text-indent:40px;text-align:justify">Here we submit the Tax Invoice bearing No- {{ $tax->number }} dated {{ $tax->invoice_date->format('d/m/Y') }} amounting to
  Rs {{ $money($tax->rounded_total) }} ({{ \App\Support\AmountInWords::rupees($money($tax->rounded_total)) }}) towards Professional Charges for Manpower Personnel
  deployed at {{ $client->name }} kind control during the month of {{ $tax->month->format('M-Y') }}, together with the following
  {{ $bills->count() === 1 ? 'sub-bill' : $bills->count().' sub-bills' }} of the projects under the above work order:</p>
<table class="enc">
  <tr><th style="width:7%">Sl.</th><th style="width:28%">Sub-bill No.</th><th>Project</th><th style="width:20%">Amount (Rs.)</th></tr>
  @foreach($bills as $i => $b)
    <tr><td class="c">{{ $i + 1 }}</td><td>{{ $b->invoice_no }}</td><td>{{ $b->project?->title ?: $b->project?->name }}</td><td class="r">{{ $money($b->rounded_total) }}</td></tr>
  @endforeach
  <tr class="tot"><td colspan="3">Total of the sub-bills</td><td class="r">{{ $money($billsTotal) }}</td></tr>
</table>
@if(abs($billsTotal - (float) $tax->rounded_total) >= 0.01)
  <p style="font-size:10.5px">The Tax Invoice works out the service charge and GST once on the combined amount of the sub-bills, so its total (Rs {{ $money($tax->rounded_total) }}) differs slightly from the total of the sub-bills.</p>
@endif
<p style="text-indent:40px">The above bill amount may kindly be released at an early date.</p>
<p style="font-size:11px"><b>Enclosures:</b> 1. Tax Invoice No. {{ $tax->number }} &nbsp; 2. {{ $bills->count() }} {{ $bills->count() === 1 ? 'sub-bill with its covering letter' : 'sub-bills with covering letters' }} &nbsp; 3. Attendance certificates signed by the Project In-charge</p>
<p>Thanking you</p>
<p>Yours sincerely</p>
<div class="sign"><b>{{ strtoupper($agency->name) }}</b><br>{{ $agency->signatory_title ?? 'Managing Partner' }}@if($agency->phone)<br>Mob: {{ $agency->phone }}@endif</div>
</body></html>
