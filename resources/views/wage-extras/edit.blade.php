<x-layouts.app title="Extras and recovery" crumb="Attendance / <span class='text-danger'>Extras &amp; recovery</span>" :quiet-title="true">
  @php
    $rs = fn (int $paise) => inr($paise / 100, true);
    $days = fn ($d) => rtrim(rtrim((string) $d, '0'), '.');
    $hasHours = $rule->extra_hour_rate !== null;
  @endphp
  <div class="wo">
    <div class="wo-head">
      <div class="wo-head-icon"><i class="bi bi-plus-slash-minus"></i></div>
      <div class="me-auto"><h1>Extras &amp; recovery – {{ $sheet->project->code }}, {{ $sheet->month->format('F Y') }}</h1>
        <p>{{ $sheet->project->contract->client?->name }} · {{ $sheet->project->contract->contract_no }}.
          @if($hasHours) Extra hours at ₹{{ number_format((float) $rule->extra_hour_rate, 2) }} an hour{{ $rule->extra_hours_max ? ', at most '.$rule->extra_hours_max.' hours' : '' }} (paid and billed).@endif
          Recovery: taken from the employee's salary and kept by the agency; the bill to the client stays at the tender value. {{ $canRecover ? '' : 'Only the owner (Super Admin) can enter a recovery.' }}</p></div>
      <a class="btn wo-btn-blue" href="{{ route('attendance.show', $sheet) }}"><i class="bi bi-arrow-left me-1"></i>Attendance</a>
    </div>
    @if($closed)<div class="alert alert-warning py-2">The sub-bill of this month is paid; these figures can no longer be changed.</div>@endif
    @if($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif
    <form method="post" action="{{ route('attendance.extras.update', $sheet) }}">@csrf @method('put')
      <fieldset @disabled($closed)>
      <div class="wo-card p-3 mb-3"><div class="table-responsive"><table class="table table-sm align-middle wo-table mb-0">
        <thead><tr><th>#</th><th>Employee</th><th class="num">Days paid</th><th class="num">Basic</th>@if($hasHours)<th style="width:110px">Extra hours</th><th class="num">Extra wages</th>@endif
          <th class="num">Bonus + allow.</th><th class="num">EPF + ESIC + TDS</th><th style="width:130px">Recovery (₹)</th><th style="width:240px">Recovery for</th><th class="num">Net paid</th></tr></thead>
        <tbody>
        @foreach($lines as $i => $l)
          @php($e = $l['employee'])
          @php($x = $extras->get($e->id))
          <tr><td>{{ $i + 1 }}</td><td>{{ $e->name }} <span class="wo-meta">{{ $e->emp_code }}</span></td>
            <td class="num">{{ $days($l['paid_days']) }}@if((float) $l['attended_days'] > (float) $l['paid_days'])<div class="small text-muted">present {{ $days($l['attended_days']) }}</div>@endif</td>
            <td class="num">{{ $rs($l['basic']) }}</td>
            @if($hasHours)<td><input name="rows[{{ $e->id }}][extra_hours]" class="form-control form-control-sm" inputmode="decimal" value="{{ old("rows.{$e->id}.extra_hours", $x ? (float) $x->extra_hours : '') }}"></td><td class="num">{{ $rs($l['extra']) }}</td>@endif
            <td class="num">{{ $rs($l['bonus'] + $l['allowance']) }}</td><td class="num">{{ $rs($l['epf'] + $l['esic'] + $l['tds']) }}</td>
            <td>@if($canRecover)<input name="rows[{{ $e->id }}][recovery]" class="form-control form-control-sm" inputmode="decimal" value="{{ old("rows.{$e->id}.recovery", $x && $x->recovery ? $x->recovery / 100 : '') }}">@else{{ $x && $x->recovery ? $rs($x->recovery) : '—' }}@endif</td>
            <td>@if($canRecover)<input name="rows[{{ $e->id }}][recovery_reason]" class="form-control form-control-sm" maxlength="255" value="{{ old("rows.{$e->id}.recovery_reason", $x?->recovery_reason) }}" placeholder="e.g. uniform, advance">@else<span class="small">{{ $x?->recovery_reason }}</span>@endif</td>
            <td class="num fw-semibold">{{ $rs($l['net']) }}</td></tr>
        @endforeach
        </tbody>
        <tfoot><tr class="fw-bold"><td colspan="3" class="text-end">Total</td><td class="num">{{ $rs($lines->sum('basic')) }}</td>@if($hasHours)<td></td><td class="num">{{ $rs($lines->sum('extra')) }}</td>@endif
          <td class="num">{{ $rs($lines->sum('bonus') + $lines->sum('allowance')) }}</td><td class="num">{{ $rs($lines->sum('epf') + $lines->sum('esic') + $lines->sum('tds')) }}</td><td class="num">{{ $rs($lines->sum('recovery')) }}</td><td></td><td class="num">{{ $rs($lines->sum('net')) }}</td></tr></tfoot>
      </table></div></div>
      </fieldset>
      @unless($closed)<div class="wo-savebar"><a class="btn wo-btn-line" href="{{ route('attendance.show', $sheet) }}">Cancel</a><button class="btn btn-primary">Save extras</button></div>@endunless
    </form>
  </div>
</x-layouts.app>
