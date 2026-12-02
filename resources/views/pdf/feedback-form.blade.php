{{-- Service feedback form of a work order's month (owner, 2 Dec 2026): on the agency letterhead, a rating per project
     for the Project In-charge / client to tick, remarks, and signature with seal. --}}
<html><head><meta charset="utf-8">@include('pdf._style')
<style>
  .fb { width: 100%; border-collapse: collapse; font-size: 10px; margin: 4px 0 8px; }
  .fb td, .fb th { border: 1px solid #333; padding: 4px 5px; vertical-align: middle; }
  .fb th { background: #f1f1f1; text-align: center; }
  .fb .c { text-align: center; }
  .box { display: inline-block; width: 9px; height: 9px; border: 1px solid #333; margin-right: 3px; }
</style></head><body class="letter">
@include('pdf._letterhead-footer')
<div style="font-family:'DejaVu Sans',sans-serif">@include('pdf._letterhead')</div>
<table style="font-size:11px;margin-bottom:4px"><tr><td>Month: <b>{{ $month->format('F Y') }}</b></td><td class="r">Date: ____________</td></tr></table>
<p>To,<br>{{ $client->addressee ?? 'The Administrative Officer' }},<br>{!! nl2br(e($client->billing_address ?: $client->name)) !!}</p>
<p><b>Sub:</b> Feedback on manpower services for the month of {{ $month->format('F Y') }}</p>
<p><b>Ref:</b> GeM Contract No:- {{ $contract->contract_no }}{{ $contract->bid_no ? ' & Bid No:- '.$contract->bid_no : '' }}{{ $contract->contract_date ? ' Dated :- '.$contract->contract_date->format('d/m/Y') : '' }}</p>
<p style="text-align:justify">Kindly give your feedback on the manpower deployed by {{ $agency->name }} under the above contract during {{ $month->format('F Y') }}, by ticking one box (Excellent to Poor) for each project, and return this form signed.</p>
<table class="fb">
  <tr><th style="width:5%">Sl.</th><th style="width:31%">Project / Project In-charge</th><th style="width:7%">Staff</th>
    @foreach(['Excellent', 'Very good', 'Good', 'Satisfactory', 'Poor'] as $g)<th style="width:8%;font-size:9px">{{ $g }}</th>@endforeach<th>Remarks</th></tr>
  @forelse($rows as $r)
    @php($pj = $r['project'])
    <tr><td class="c">{{ $loop->iteration }}</td><td><b>{{ $pj->code }}</b> – {{ $pj->title ?: $pj->name }}<br><span style="font-size:9px">PI: {{ $pj->incharge?->name ?: ($pj->pi_name ?: '—') }}</span></td>
      <td class="c">{{ $r['staff']->count() }}</td>
      @foreach(['Excellent', 'Very good', 'Good', 'Satisfactory', 'Poor'] as $g)<td class="c"><span class="box" style="margin:0"></span></td>@endforeach<td></td></tr>
  @empty
    <tr><td colspan="9" class="c">No staff on this work order.</td></tr>
  @endforelse
</table>
<p><b>Overall:</b> Attendance &amp; punctuality <span class="box"></span>Satisfactory <span class="box"></span>Not satisfactory &nbsp;&nbsp; Wages paid in time <span class="box"></span>Yes <span class="box"></span>No</p>
<p><b>Any other remarks:</b> ____________________________________________________________________________</p>
<table style="font-size:11px;margin-top:34px"><tr>
  <td>Signature of the Project In-charge / Officer<br>Name &amp; designation: ______________________</td>
  <td class="r">Office seal<br>Date: ____________</td></tr></table>
</body></html>
