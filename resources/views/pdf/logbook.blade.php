{{-- Logbook of a work order's month (owner, 2 Dec 2026): for each project the staff deployed, their post and days worked,
     with a box for the Project In-charge to certify and sign. One project per block; long work orders run onto more pages. --}}
<html><head><meta charset="utf-8">@include('pdf._style')
<style>
  .lb { width: 100%; border-collapse: collapse; font-size: 10px; margin: 2px 0 4px; }
  .lb td, .lb th { border: 1px solid #333; padding: 2px 5px; }
  .lb th { background: #f1f1f1; text-align: center; }
  .lb .c { text-align: center; } .lb .r { text-align: right; }
  .blk { page-break-inside: avoid; margin-bottom: 10px; }
  .hd { font-size: 11px; margin: 0 0 2px; }
</style></head><body>
<div style="font-family:'DejaVu Sans',sans-serif">@include('pdf._letterhead')</div>
<table style="font-size:11px;margin:2px 0 6px"><tr>
  <td><b>LOGBOOK OF MANPOWER DEPLOYED – {{ strtoupper($month->format('F Y')) }}</b></td>
  <td class="r">GeM Contract No: <b>{{ $contract->contract_no }}</b>@if($contract->bid_no) &nbsp; Bid No: {{ $contract->bid_no }}@endif</td></tr>
  <tr><td><b>Agency:</b> {{ $agency->name }}</td><td class="r"><b>Client:</b> {{ $client->name }}</td></tr></table>
@forelse($rows as $r)
  @php($pj = $r['project'])
  <div class="blk">
    <p class="hd"><b>{{ $loop->iteration }}. {{ $pj->title ?: $pj->name }}</b> ({{ $pj->code }}) &nbsp;·&nbsp; Project In-charge: <b>{{ $pj->incharge?->name ?: ($pj->pi_name ?: '—') }}</b>
      &nbsp;·&nbsp; {{ $r['staff']->count() }} {{ $r['staff']->count() === 1 ? 'person' : 'persons' }}@if(! $r['sheet']) &nbsp;<i>(attendance of the month not entered yet: fill in the days)</i>@endif</p>
    <table class="lb">
      <tr><th style="width:5%">Sl.</th><th style="width:28%">Name</th><th style="width:11%">Emp ID</th><th style="width:30%">Post</th><th style="width:10%">Days worked</th><th>Remarks</th></tr>
      @foreach($r['staff'] as $i => $s)
        <tr><td class="c">{{ $i + 1 }}</td><td>{{ $s['name'] }}</td><td class="c">{{ $s['code'] }}</td><td>{{ $s['post'] }}</td><td class="c">{{ $s['days'] ?? '' }}</td><td></td></tr>
      @endforeach
    </table>
    <table style="font-size:10px"><tr><td style="width:60%">Certified that the above staff worked on the project for the days shown during {{ $month->format('F Y') }}.</td>
      <td class="r">Signature of the Project In-charge with date &nbsp;________________________</td></tr></table>
  </div>
@empty
  <p>No staff on this work order.</p>
@endforelse
<table style="font-size:10px;margin-top:8px"><tr><td>Prepared by: <b>{{ strtoupper($agency->name) }}</b></td><td class="r">Authorised signatory &nbsp;________________________</td></tr></table>
</body></html>
