@php
  // Wage slips, Form VIII-C (See Rule 156), issued under Section 50(3) of the Code on Wages 2019, in the owner's
  // Annexure II layout (owner, 14 Dec 2026): one per employee, two to an A4 page with a cut line between.
  // Figures are those of the register of wages / salary payout sheet / bank letter (amounts in paise).
  // The wage rate includes HRA (owner, 15 Dec 2026): Basic = wage ÷ (1 + HRA%), HRA = the rest, under c) Other allowances.
  $rs = fn (int $paise) => number_format($paise / 100, 2);
  $days = fn ($d) => rtrim(rtrim(number_format((float) $d, 2, '.', ''), '0'), '.');
  $from = $month->copy()->startOfMonth()->format('d.m.Y');
  $to = $month->copy()->endOfMonth()->format('d.m.Y');
  $address = \App\Support\AgencyDetails::address($agency);
  $firm = 'M/S '.strtoupper(preg_replace('/^M\/?S\.?\s*/i', '', $agency->name));
@endphp
<html><head><meta charset="utf-8">@include('pdf._style')
<style>@page{margin:18px 26px 18px}
  body{font-size:9px}
  .slip{height:515px;overflow:hidden;padding:0 0 2px}
  .slip table{width:100%;border-collapse:collapse}
  .slip td{border:1px solid #444;padding:2.6px 4px;vertical-align:middle;font-size:8.6px}
  .slip .t1{text-align:center;font-weight:bold;font-size:10.5px;border:0;padding:0}
  .slip .t2{text-align:center;font-weight:bold;font-size:9px;border:0;padding:1px 0 0}
  .slip .t3{text-align:center;font-size:8.2px;border:0;padding:1px 0 4px}
  .slip .k{width:4%;text-align:center}
  .slip .l{width:33%}
  .slip .n{text-align:right;white-space:nowrap}
  .slip .h{background:#f2f2f2;font-weight:bold;text-align:center}
  .slip .b{font-weight:bold}
  .slip .pay{font-size:8px;border:0;padding:3px 0 0}
  .slip .sig{border:0;text-align:right;padding:16px 0 0;font-size:8.6px}
  .cut{border-top:1px dashed #888;margin:6px 0 8px;text-align:center;font-size:7px;color:#888;height:6px}
  .pb{page-break-after:always}</style></head><body>
@forelse($slips as $i => $r)
  @php($e = $r['employee'])
  <div class="slip">
    <table>
      <tr><td colspan="5" class="t1">ANNEXURE – II</td></tr>
      <tr><td colspan="5" class="t2">ISSUANCE OF WAGE SLIP UNDER SECTION 50(3) OF CODE ON WAGES, 2019</td></tr>
      <tr><td colspan="5" class="t3">FORM – VIII-C &nbsp;|&nbsp; (See Rule 156) &nbsp;|&nbsp; FORMAT FOR WAGE SLIP</td></tr>
      <tr><td colspan="2" class="b">Date of issue:</td><td colspan="3">{{ $r['batch'] ? $r['batch']->paid_on->format('d.m.Y') : now()->timezone('Asia/Kolkata')->format('d.m.Y') }}</td></tr>
      <tr><td colspan="2" class="b">Name of the Establishment:</td><td colspan="3" class="b">{{ $firm }}</td></tr>
      <tr><td colspan="2" class="b">Address:</td><td colspan="2">{{ $address }}</td><td><b>Period:</b> {{ $month->format('F Y') }}</td></tr>
      <tr><td class="k">1.</td><td class="l">Name of the Employee:</td><td colspan="3" class="b">{{ $e->name }} <span style="font-weight:normal">({{ $e->emp_code }})</span></td></tr>
      <tr><td class="k">2.</td><td class="l">Father's/Mother's/Spouse's Name:</td><td colspan="3">{{ $e->father_name ?: '—' }}</td></tr>
      <tr><td class="k">3.</td><td class="l">Designation:</td><td colspan="3">{{ $r['post'] }} <span style="color:#555">· {{ $r['project']->code }} · {{ $r['contract']->contract_no }}</span></td></tr>
      <tr><td class="k">4.</td><td class="l">UAN:</td><td colspan="3">{{ $e->uan ?: '—' }}</td></tr>
      <tr><td class="k">5.</td><td class="l">Bank Account Number:</td><td colspan="3">{{ $r['account'] }}@if($e->bank_name) <span style="color:#555">· {{ $e->bank_name }}</span>@endif @if($e->ifsc)<span style="color:#555"> · IFSC {{ $e->ifsc }}</span>@endif</td></tr>
      <tr><td class="k">6.</td><td class="l">Wage period:</td><td colspan="3">{{ $from }} to {{ $to }}</td></tr>
      <tr><td class="k" rowspan="3">7.</td><td class="l">Rate of wages payable</td><td class="h" style="width:21%">a) Basic (₹)</td><td class="h" style="width:21%">b) D.A. (₹)</td><td class="h" style="width:21%">c) Other allowances (₹)@if($r['hra_percent'] > 0)<br><span style="font-weight:normal;font-size:7.6px">HRA {{ rtrim(rtrim(number_format($r['hra_percent'], 2), '0'), '.') }}% of basic{{ ($r['bonus'] + $r['allowance']) > 0 ? ' + bonus / allowance' : '' }}</span>@endif</td></tr>
      <tr><td class="l" style="color:#555">Rate</td><td class="n">{{ number_format((float) $r['rate_basic'], 2) }} / {{ $r['per'] }}</td><td class="n">0.00</td><td class="n">{{ $r['hra'] > 0 ? number_format((float) $r['rate_hra'], 2).' / '.$r['per'] : '0.00' }}{{ ($r['bonus'] + $r['allowance']) > 0 ? ' + as below' : '' }}</td></tr>
      <tr><td class="l">Amount payable (₹):</td><td class="n">{{ $rs($r['basic_only']) }}</td><td class="n">{{ $rs($r['da']) }}</td><td class="n">{{ $rs($r['hra'] + $r['bonus'] + $r['allowance']) }}</td></tr>
      <tr><td class="k">8.</td><td class="l">Total attendance / unit of work done:</td><td colspan="3">{{ $days($r['days']) }} days @if((float) $r['ot_units'] > 0) · {{ $days($r['ot_units']) }} extra hours @endif</td></tr>
      <tr><td class="k">9.</td><td class="l">Overtime wages (₹)</td><td colspan="3" class="n">{{ $rs($r['overtime']) }}</td></tr>
      <tr><td class="k">10.</td><td class="l b">Gross wages payable (₹)</td><td colspan="3" class="n b">{{ $rs($r['gross']) }}</td></tr>
      <tr><td class="k" rowspan="2">11.</td><td class="l" rowspan="2">Total deductions</td><td class="h">a) PF (₹)</td><td class="h">b) ESI (₹)</td><td class="h">c) Others (₹)</td></tr>
      <tr><td class="n">{{ $rs($r['epf']) }}</td><td class="n">{{ $rs($r['esic']) }}</td><td class="n">{{ $rs($r['other'] + $r['recovery']) }}</td></tr>
      <tr><td class="k">12.</td><td class="l b">Net wages paid (₹)</td><td colspan="3" class="n b" style="font-size:9.6px">{{ $rs($r['net']) }}</td></tr>
      <tr><td colspan="5" class="pay">{{ $r['batch'] ? $r['batch']->instrument() : 'Salary to be credited to the bank account above (not yet marked paid)' }}@if(($r['tds'] ?? $r['other']) > 0) · Others: TDS {{ $rs($r['tds'] ?? $r['other']) }}@endif @if(($r['admin'] ?? 0) > 0) · Admin charges {{ $rs($r['admin']) }}@endif @if($r['recovery'] > 0) · Recovery {{ $rs($r['recovery']) }}{{ $r['recovery_reason'] ? ' ('.$r['recovery_reason'].')' : '' }}@endif</td></tr>
      <tr><td colspan="5" class="sig"><b>For {{ $firm }}</b><br><br>Employer / Pay-in-charge signature</td></tr>
    </table>
  </div>
  @if(! $loop->last)
    @if($i % 2 === 0)<div class="cut">cut here</div>@else<div class="pb"></div>@endif
  @endif
@empty
  <p>No employees for this choice.</p>
@endforelse
</body></html>
