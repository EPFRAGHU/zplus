@php
  $rs = fn (int $paise) => number_format($paise / 100, 2);
  $cols = \App\Http\Controllers\StatutoryReportController::columns($kind);
  $idLabel = \App\Http\Controllers\StatutoryReportController::idLabel($kind);
  $code = match ($kind) { 'epf' => \App\Support\AgencyDetails::epf($agency), 'esic' => \App\Support\AgencyDetails::esic($agency), default => null };
  $span = 6;
@endphp
<html><head><meta charset="utf-8">@include('pdf._style')
<style>@page{margin:20px 22px 52px} .grid td,.grid th{padding:3px 4px;font-size:9px}
  @if($kind === 'epf') .grid td,.grid th{padding:3px 3px;font-size:8.2px} @endif .grid td.n,.grid th.n{text-align:right;white-space:nowrap}
  .grp td{background:#e8eef8;font-weight:bold} .prj td{background:#f5f7fb;font-weight:bold} .sub td{font-weight:bold;border-top:1px solid #888} .miss{color:#c00;font-weight:bold} .grid td.mono{white-space:nowrap}</style></head><body>
@include('pdf._letterhead-footer')
@include('pdf._letterhead')
<div class="c b" style="font-size:13px">{{ strtoupper(\App\Http\Controllers\StatutoryReportController::title($kind)) }} – {{ strtoupper($month->format('F Y')) }}</div>
<table style="font-size:9.5px;margin:4px 0 6px"><tr>
  <td><b>Agency:</b> {{ $agency->name }} ({{ $agency->code }})@if($code) · <b>{{ $kind === 'epf' ? 'EPF code' : 'ESIC code' }}:</b> {{ $code }}@endif @if($kind === 'tds' && $agency->pan) · <b>PAN:</b> {{ $agency->pan }}@endif</td>
  <td class="r"><b>Work order:</b> {{ $contract?->contract_no ?? 'All' }}@if($project) · <b>Project:</b> {{ $project->code }} – {{ $project->name }}@endif</td>
</tr></table>
<table class="grid">
  <thead><tr><th>Sl.</th><th>Emp ID</th><th>Name of the staff</th><th>{{ $idLabel }}</th><th>Designation</th><th class="n">Days</th>
    @foreach($cols as $label)<th class="n">{{ $label }} (₹)</th>@endforeach</tr></thead>
  <tbody>
  @php($sl = 0)
  @foreach($data['groups'] as $g)
    <tr class="grp"><td colspan="{{ $span + count($cols) }}">Work order {{ $g['contract']->contract_no }}@if($g['contract']->bid_no) (bid {{ $g['contract']->bid_no }})@endif · Client: {{ $g['contract']->client?->name }}</td></tr>
    @foreach($g['projects'] as $p)
      <tr class="prj"><td colspan="{{ $span + count($cols) }}">Project {{ $p['project']->code }} – {{ $p['project']->name }}@if($p['project']->incharge) · PI: {{ $p['project']->incharge->name }}@endif</td></tr>
      @foreach($p['rows'] as $row)
        <tr><td class="c">{{ ++$sl }}</td><td class="mono">{{ $row['employee']->emp_code }}</td><td>{{ $row['employee']->name }}</td>
          <td class="mono">@if($row['id']){{ $row['id'] }}@else<span class="miss">missing</span>@endif</td><td>{{ $row['post'] }}</td>
          <td class="n">{{ rtrim(rtrim($row['days'], '0'), '.') }}</td>
          @foreach(array_keys($cols) as $k)<td class="n">{{ $rs($row[$k]) }}</td>@endforeach</tr>
      @endforeach
      <tr class="sub"><td colspan="{{ $span }}" class="r">Sub-total {{ $p['project']->code }} ({{ $p['total']['count'] }})</td>@foreach(array_keys($cols) as $k)<td class="n">{{ $rs($p['total'][$k]) }}</td>@endforeach</tr>
    @endforeach
    @if(count($data['groups']) > 1 || count($g['projects']) > 1)
      <tr class="sub"><td colspan="{{ $span }}" class="r">Total work order {{ $g['contract']->contract_no }} ({{ $g['total']['count'] }})</td>@foreach(array_keys($cols) as $k)<td class="n">{{ $rs($g['total'][$k]) }}</td>@endforeach</tr>
    @endif
  @endforeach
  </tbody>
  <tfoot><tr class="b"><td colspan="{{ $span }}" class="r">Grand total ({{ $data['people'] }} {{ \Illuminate\Support\Str::plural('person', $data['people']) }})</td>
    @foreach(array_keys($cols) as $k)<td class="n">{{ $rs($data['total'][$k]) }}</td>@endforeach</tr></tfoot>
</table>
@php($main = $kind === 'tds' ? $data['total']['ee'] : $data['total']['total'])
<p style="font-size:10px;margin-top:6px"><b>{{ $kind === 'tds' ? 'Total TDS deducted' : 'Total '.strtoupper($kind).' (employee + employer)' }}: ₹{{ $rs($main) }}</b> ({{ \App\Support\AmountInWords::rupees(number_format($main / 100, 2, '.', '')) }})</p>
<p style="font-size:8.5px;color:#444">
  @if($kind === 'epf')Employee EPF 12% on earned wages up to {{ \App\Support\Statutory::ceilingLabel(\App\Support\Statutory::epfCeiling($month), $month) }} (rounded to the rupee, as deducted on the salary payout sheet); employer EPF at the work order's rate (13%) on the same wages, per person to the paisa.
  @elseif($kind === 'esic')Employee ESIC 0.75% on earned wages (rounded up to the rupee, as deducted on the salary payout sheet); employer ESIC at the work order's rate (3.25%) on earned wages, per person to the paisa.
  @else TDS {{ \App\Support\Statutory::TDS_PERCENT }}% on earned wages, rounded to the rupee, as deducted on the salary payout sheet. Net paid = earned − EPF − ESIC − TDS.@endif
  Only staff with {{ strtoupper($kind) }} switched on, in approved (locked) attendance months. {{ $data['missing'] ? $data['missing'].' '.\Illuminate\Support\Str::plural('person', $data['missing']).' without '.$idLabel.' (marked "missing").' : '' }}
  Printed {{ now()->timezone('Asia/Kolkata')->format('d.m.Y h:i A') }}.</p>
<table class="sign"><tr><td style="vertical-align:bottom">Prepared by: ____________</td><td class="r">For {{ $agency->name }}<br><br><br>Authorised signatory</td></tr></table>
</body></html>
