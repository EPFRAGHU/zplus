{{-- Monthly attendance grid. Expects $sheet, $codes (code => label), $editable, $action (form URL). --}}
@php($days = $sheet->month->daysInMonth)
@php($zplus = (bool) $sheet->project?->contract?->agency?->isZplus())
@php($otRule = $zplus && ! auth()->user()->isPi() ? $sheet->project?->contract?->wageRule : null)
@php($otRate = $otRule && ($otRule->extra_hour_rate !== null || $otRule->extra_hour_mode === 'double'))
@php($otOn = (bool) $otRule)
@php($otHours = $otRate ? \App\Models\WageExtra::query()->where('attendance_sheet_id', $sheet->id)->pluck('extra_hours', 'employee_id') : collect())
@php($legend = \App\Services\Attendance\AttendanceCodes::choices($zplus, 3) + ($zplus ? ['LV' => $codes['LV']] : []))
<form method="post" action="{{ $action }}">
  @csrf @method('put')
  <div class="z-card mb-3">
    <div class="z-card-h"><h2>Daily codes</h2>
      <div class="small text-secondary">@foreach($legend as $k => $v)<span class="me-2"><b class="mono">{{ $k }}</b> {{ $v }}</span>@endforeach</div></div>
    <div class="table-responsive"><table class="table table-sm att-grid mb-0">
      <thead><tr><th>Staff</th>
        @for($d = 1; $d <= $days; $d++)<th>{{ $d }}<div class="fw-normal text-secondary">{{ substr($sheet->month->setDay($d)->format('D'), 0, 2) }}</div></th>@endfor
        <th class="num">{{ $zplus ? 'Paid days / duties' : 'Paid days' }}</th>
        @if($zplus)<th class="num" title="Duties worked this month: P and 1 = one duty, 2 = two, 3 = three, HD = half">Duties</th>@endif
        @if($otOn)<th class="num">OT hours<div class="fw-normal text-secondary">@if($otRate){{ $otRule->extra_hour_mode === 'double' ? 'double rate' : '₹'.rtrim(rtrim((string) $otRule->extra_hour_rate, '0'), '.').'/h' }}@else<a href="{{ route('contracts.pay-rule', $sheet->project->contract) }}" title="Enter the overtime ₹ an hour on this work order's Pay rules">Set ₹ per hour</a>@endif</div></th>@endif</tr></thead>
      <tbody>
      @forelse($sheet->entries->sortBy('employee.name') as $entry)
        @php($exit = $entry->employee->exitIn($sheet->month))
        @php($rowCodes = \App\Services\Attendance\AttendanceCodes::choices($zplus, ($entry->employee->post?->maxDuties() ?? 1)))
        @php($leaveDays = $entry->employee->leaveDaysIn($sheet->month))
        <tr @class(['att-left' => $exit])><td><div class="fw-semibold">{{ $entry->employee->name }}</div><div class="small text-secondary">{{ $entry->employee->post?->designation }}</div>
          @if($entry->employee->is_reliever)<span class="badge text-bg-warning" title="Works the others' off days; worked out and shown, not paid or billed">Reliever · not paid</span>@endif
          @foreach($entry->employee->leaves as $lv)@if($lv->from_date->lte($sheet->month->endOfMonth()) && (! $lv->lastDay() || $lv->lastDay()->gte($sheet->month->startOfMonth())))<div><span class="badge c-LV">{{ $lv->label() }}</span></div>@endif @endforeach
          @if($exit)<span class="badge text-bg-danger">{{ $entry->employee->replacedBy?->reasonLabel() ?? 'Resigned' }} · last day {{ $exit->format('d.m.Y') }}</span>
            @if($entry->employee->replacedBy?->newEmployee)<div class="small text-secondary">Replaced by {{ $entry->employee->replacedBy->newEmployee->name }} from {{ $entry->employee->replacedBy->joining_date->format('d.m.Y') }}</div>@endif
          @elseif(($rf = $entry->employee->replacementFor) && $rf->joining_date->isSameMonth($sheet->month))<span class="badge text-bg-success">Joined {{ $rf->joining_date->format('d.m.Y') }}</span><div class="small text-secondary">In place of {{ $rf->oldEmployee?->name }}</div>@endif
          @if($editable)<label class="d-block small text-secondary mt-1">Last working day <input type="date" name="exit[{{ $entry->id }}]" value="{{ $exit?->toDateString() }}"
            min="{{ $sheet->month->startOfMonth()->toDateString() }}" max="{{ $sheet->month->endOfMonth()->toDateString() }}" class="form-control form-control-sm d-inline-block w-auto"
            title="Only if the person resigned or left this month; days after it are not paid"></label>@endif</td>
          @for($d = 1; $d <= $days; $d++)
            @php($c = $entry->codes[$d] ?? $entry->codes[(string) $d] ?? 'A')
            @if($exit && $d > $exit->day)<td class="c-LEFT" title="After the last working day: not paid"><span class="mono small">–</span></td>@continue @endif
            @if(in_array($d, $leaveDays, true))<td class="c-LV" title="On leave: not paid"><span class="mono small">LV</span></td>@continue @endif
            <td class="c-{{ $c }}">@if(! $editable)<span class="mono small">{{ $c }}</span>@else
              <select name="codes[{{ $entry->id }}][{{ $d }}]" class="form-select c-{{ $c }}" aria-label="{{ $entry->employee->name }}, day {{ $d }}" onchange="this.className='form-select c-'+this.value;this.parentNode.className='c-'+this.value">
                @foreach(array_keys($rowCodes + [$c => $c]) as $k)<option @selected((string) $k === $c)>{{ $k }}</option>@endforeach
              </select>@endif</td>
          @endfor
          <td class="num fw-bold">{{ rtrim(rtrim((string) $entry->paid_days, '0'), '.') }}</td>
          @if($zplus)<td class="num fw-bold text-primary att-duties">{{ \App\Services\Attendance\AttendanceCodes::workedDuties((array) $entry->codes) }}</td>@endif
          @if($otOn)<td class="num">@if(\App\Services\Masters\SameAccount::allowedOn($entry->employee->post ?? new \App\Models\Post))
            @if($editable && $otRate)<input type="number" step="0.5" min="0" max="744" name="ot[{{ $entry->employee_id }}]" value="{{ (float) ($otHours[$entry->employee_id] ?? 0) ?: '' }}" class="form-control form-control-sm text-end" style="width:5rem" aria-label="Overtime hours of {{ $entry->employee->name }}">
            @elseif(! $otRate)<span class="text-secondary" title="Enter the overtime ₹ an hour on the work order's Pay rules first">–</span>
            @else{{ (float) ($otHours[$entry->employee_id] ?? 0) ?: '–' }}@endif
          @else<span class="text-secondary">–</span>@endif</td>@endif</tr>
      @empty
        <tr><td colspan="{{ $days + 2 + ($otOn ? 1 : 0) + ($zplus ? 1 : 0) }}" class="text-center text-secondary py-4">No staff on this project yet.</td></tr>
      @endforelse
      </tbody></table></div>
    <div class="d-flex gap-2 justify-content-between align-items-center p-3 border-top flex-wrap">
      <span class="small text-secondary">Paid days count every code except A, L{{ $zplus ? ', OFF and LV' : '' }}. HD counts as half a day.@if($zplus) 1, 2 and 3 count one, two and three duties (paid and billed per duty; set the most duties a day on the post).@endif Days before joining or after the last working day are not paid; enter the last working day of anyone who resigned this month (shown in red).</span>
      @if($editable)<button class="btn btn-outline-primary">Save attendance</button>@endif
    </div>
  </div>
</form>
@if($zplus && $editable)
<script>
  // Duties worked update as codes change (owner, 21 Dec 2026): P / 1 = 1, 2 = 2, 3 = 3, HD = ½; saved figures come from the server.
  document.addEventListener('change', function (e) {
    const sel = e.target; if (!sel.matches('.att-grid select')) return;
    const row = sel.closest('tr'), cell = row && row.querySelector('.att-duties'); if (!cell) return;
    let halves = 0;
    row.querySelectorAll('select[name^="codes"]').forEach(s => { const v = s.value; halves += v === 'P' || v === '1' ? 2 : v === '2' ? 4 : v === '3' ? 6 : v === 'HD' ? 1 : 0; });
    cell.textContent = Math.floor(halves / 2) + (halves % 2 ? '.5' : '');
  });
</script>
@endif
