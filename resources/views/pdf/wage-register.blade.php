@php
  // Register of Wages, Form X, in the owner's layout (Z Plus ASI wage sheets, Oct 2026): one page per work order.
  $rs = fn (int $paise) => number_format($paise / 100, 2);
  $days = fn ($d) => rtrim(rtrim(number_format((float) $d, 2, '.', ''), '0'), '.');
  $generated = now()->timezone('Asia/Kolkata')->format('d-M-Y');
  $title = $agency->signatory_title ?: 'Managing Partner';
  $firm = 'M/S '.strtoupper(preg_replace('/^M\/?S\.?\s*/i', '', $agency->name));
@endphp
<html><head><meta charset="utf-8">@include('pdf._style')
<style>@page{margin:22px 22px 30px} body{font-size:9px}
  .grid td,.grid th{padding:3px 3px;font-size:8.4px;vertical-align:middle} .grid th{font-size:8px;text-align:center}
  .grid td.n{text-align:right;white-space:nowrap} .grid .no th{background:#fafafa;font-weight:normal;font-size:7.5px}
  .tot td{font-weight:bold;border-top:1.5px solid #333} .page{page-break-after:always} .page:last-child{page-break-after:auto}
  .hd{font-size:9.5px;margin:2px 0} .mono{white-space:nowrap}</style></head><body>
@foreach($data['groups'] as $g)
  @php($rows = collect($g['projects'])->flatMap(fn ($p) => $p['rows'])->values())
  @php($place = $g['projects'][0]['project']->location ?: 'Bhubaneswar')
  <div class="page">
    <div class="c b" style="font-size:13px">REGISTER OF WAGES</div>
    <div class="c" style="font-size:9.5px">(Prescribed under Rule 26(1) of the Central Minimum Wages Rules 1950)</div>
    <div class="c" style="font-size:9px;margin-bottom:4px">Form X · Rule 26(1)</div>
    <table class="hd"><tr><td><b>CONTRACT NO-{{ $g['contract']->contract_no }}</b>@if($g['contract']->contract_date) dated {{ $g['contract']->contract_date->format('d.m.Y') }}@endif
        · {{ $g['contract']->client?->name }} · {{ collect($g['projects'])->map(fn ($p) => $p['project']->code)->join(', ') }}</td>
      <td class="r"><b>Generated Date:</b> {{ $generated }}</td></tr></table>
    <table class="hd"><tr><td><b>Name of Establishment:</b> {{ $agency->name }}</td><td><b>Place-</b> {{ $place }}</td>
      <td class="r"><b>Wages for the month of</b> {{ $month->format('F-Y') }}</td></tr></table>
    <table class="grid">
      <thead>
        <tr><th rowspan="2">Sl. No.</th><th rowspan="2" style="width:15%">Name of the employee</th><th rowspan="2">Desgn.</th><th rowspan="2">Minimum rate (basic) ₹</th>
          <th colspan="2">Rate of wages paid</th><th rowspan="2">Total attendance / unit of work done</th><th rowspan="2">Overtime worked</th>
          <th rowspan="2">Gross wages payable ₹</th><th colspan="4">Deductions</th><th rowspan="2">Net wages paid ₹</th>
          <th rowspan="2">A/C number</th><th rowspan="2">Bank</th><th rowspan="2">Remarks</th></tr>
        <tr><th>Basic ₹</th><th>D.A. ₹</th><th>Employees contribution to P.F.</th><th>E.S.I.</th><th>Other deduction</th><th>Total deduction</th></tr>
        <tr class="no">@foreach(range(1, 17) as $i)<th>{{ $i }}</th>@endforeach</tr>
      </thead>
      <tbody>
      @foreach($rows as $n => $row)
        @php($e = $row['employee'])
        <tr><td class="c">{{ $n + 1 }}</td><td>{{ $e->name }}</td><td>{{ $row['post'] }}</td><td class="n">{{ number_format((float) $row['min_rate'], 2) }}</td>
          <td class="n">{{ $rs($row['basic']) }}</td><td class="n">{{ $rs($row['da']) }}</td><td class="c">{{ $days($row['days']) }}</td><td class="c">{{ $days($row['ot_units']) }}</td>
          <td class="n">{{ $rs($row['gross']) }}</td><td class="n">{{ $rs($row['epf']) }}</td><td class="n">{{ $rs($row['esic']) }}</td><td class="n">{{ $rs($row['other']) }}</td>
          <td class="n">{{ $rs($row['deductions']) }}</td><td class="n b">{{ $rs($row['net']) }}</td>
          <td class="mono">{{ $fullAccounts ? $e->account_number : $e->maskedAccount() }}</td><td>{{ $e->bank_name }}</td><td></td></tr>
      @endforeach
      </tbody>
      <tfoot><tr class="tot"><td colspan="4" class="r">Total ({{ $g['total']['count'] }})</td><td class="n">{{ $rs($g['total']['basic']) }}</td><td class="n">{{ $rs($g['total']['da']) }}</td>
        <td class="c">{{ $days($g['total']['days']) }}</td><td></td><td class="n">{{ $rs($g['total']['gross']) }}</td><td class="n">{{ $rs($g['total']['epf']) }}</td>
        <td class="n">{{ $rs($g['total']['esic']) }}</td><td class="n">{{ $rs($g['total']['other']) }}</td><td class="n">{{ $rs($g['total']['deductions']) }}</td>
        <td class="n">{{ $rs($g['total']['net']) }}</td><td colspan="3"></td></tr></tfoot>
    </table>
    <p style="font-size:8px;color:#444;margin-top:5px">Basic = rate per day × days worked. Employee EPF 12% (rounded to the rupee) and ESIC 0.75% (rounded up), as deducted on the salary payout sheet; other deduction = TDS where applicable.
      Net wages paid = gross − total deduction ({{ \App\Support\AmountInWords::rupees(number_format($g['total']['net'] / 100, 2, '.', '')) }}).</p>
    <table class="sign" style="margin-top:34px"><tr><td></td><td class="r b">{{ $firm }}<br><br><br>{{ $title }}</td></tr></table>
  </div>
@endforeach
</body></html>
