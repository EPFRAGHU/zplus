{{-- Monthly attendance grid. Expects $sheet, $codes (code => label), $editable, $action (form URL). --}}
@php($days = $sheet->month->daysInMonth)
@php($zplus = (bool) $sheet->project?->contract?->agency?->isZplus())
@php($otRule = $zplus && ! auth()->user()->isPi() ? $sheet->project?->contract?->wageRule : null)
@php($otRate = $otRule && ($otRule->extra_hour_rate !== null || $otRule->extra_hour_mode === 'double'))
@php($woOt = ! $otRule ? $sheet->project?->contract?->ot_rate : null)
@php($postOt = ! $otRule && $sheet->entries->contains(fn ($en) => $en->employee?->post?->ot_rate !== null))
@php($otOn = $zplus && ! auth()->user()->isPi() && $sheet->entries->contains(fn ($en) => $en->employee?->post?->allowsOvertime()))
@php($legend = \App\Services\Attendance\AttendanceCodes::choices($zplus, 3) + ($zplus ? ['LV' => $codes['LV']] : []))
<form method="post" action="{{ $action }}">
  @csrf @method('put')
  <div class="z-card mb-3">
    <div class="z-card-h"><h2>Daily codes</h2>
      <div class="small text-secondary">@foreach($legend as $k => $v)<span class="me-2"><b class="mono">{{ $k }}</b> {{ $v }}</span>@endforeach</div></div>
    <div class="table-responsive"><table class="table table-sm att-grid mb-0">
      <thead><tr><th>Staff</th>
        @for($d = 1; $d <= $days; $d++)@php($sun = $sheet->month->setDay($d)->isSunday())<th @class(['att-sun' => $sun])>{{ $d }}<div @class(['fw-normal', 'text-secondary' => ! $sun])>{{ substr($sheet->month->setDay($d)->format('D'), 0, 2) }}</div></th>@endfor
        <th class="num">{{ $zplus ? 'Paid days / duties' : 'Paid days' }}</th>
        @if($zplus)<th class="num" title="Duties worked this month: P and 1 = one duty, 2 = two, 3 = three, HD = half">Duties</th>@endif
        @if($otOn)<th class="num">OT hours<div class="fw-normal text-secondary">@if($otRate){{ $otRule->extra_hour_mode === 'double' ? 'double rate' : '₹'.rtrim(rtrim((string) $otRule->extra_hour_rate, '0'), '.').'/h' }}@elseif($otRule)<a href="{{ route('contracts.pay-rule', $sheet->project->contract) }}" title="Enter the overtime ₹ an hour on this work order's Pay rules; until then the hours are recorded but not paid">Set ₹ per hour</a>@elseif($woOt)₹{{ rtrim(rtrim((string) $woOt, '0'), '.') }}/h@elseif($postOt)post rates@else<a href="{{ route('contracts.edit', $sheet->project->contract) }}#f-ot_rate" title="Enter the overtime ₹ an hour on the work order (Edit work order → Billing rules); until then the hours are recorded but not paid">Set ₹ per hour</a>@endif</div></th>@endif</tr></thead>
      <tbody>
      @forelse($sheet->entries->sortBy('employee.name') as $entry)
        @php($exit = $entry->employee->exitIn($sheet->month))
        @php($rowCodes = \App\Services\Attendance\AttendanceCodes::choices($zplus, ($entry->employee->post?->maxDuties() ?? 1)))
        @php($leaveDays = $entry->employee->leaveDaysIn($sheet->month))
        @php($otRow = $otOn && $entry->employee->post?->allowsOvertime())
        @php($oth = (array) ($entry->ot_hours ?? []))
        <tr @class(['att-left' => $exit])><td><div class="fw-semibold">{{ $entry->employee->name }}</div><div class="small text-secondary">{{ $entry->employee->post?->designation }}</div>
          @if($editable && ! auth()->user()->isPi() && auth()->user()->can('manage-masters'))
            @php($openLeave = $entry->employee->leaves->first(fn ($l) => ! $l->rejoin_date))
            <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 mt-1 att-leave-btn" data-bs-toggle="modal" data-bs-target="#attLeaveModal"
              data-name="{{ $entry->employee->name }}" data-store="{{ route('employees.leaves.store', $entry->employee) }}"
              data-rejoin="{{ $openLeave ? route('employee-leaves.rejoin', $openLeave) : '' }}" data-open="{{ $openLeave?->label() }}"
              title="Leave from / to, or the rejoining date"><i class="bi bi-calendar-x me-1"></i>Leave</button>
          @endif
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
            @php($h = (float) ($oth[$d] ?? $oth[(string) $d] ?? 0))
            @php($otOk = \App\Services\Attendance\AttendanceCodes::allowsOvertime($c))
            <td class="c-{{ $c }}{{ $sheet->month->setDay($d)->isSunday() ? ' att-sun-col' : '' }}" @if($sheet->month->setDay($d)->isSunday()) data-sun="1" @endif>@if(! $editable)<span class="mono small">{{ $c }}</span>@if($otRow && $h)<div class="att-ot-view" title="Overtime hours">{{ $h + 0 }}h</div>@endif @else
              <select name="codes[{{ $entry->id }}][{{ $d }}]" class="form-select c-{{ $c }}" aria-label="{{ $entry->employee->name }}, day {{ $d }}" onchange="this.className='form-select c-'+this.value;this.parentNode.className='c-'+this.value+(this.parentNode.dataset.sun ? ' att-sun-col' : '');attOtLock(this)">
                @foreach(array_keys($rowCodes + [$c => $c]) as $k)<option @selected((string) $k === $c)>{{ $k }}</option>@endforeach
              </select>@if($otRow)<input type="number" step="0.5" min="0" max="24" inputmode="decimal" name="oth[{{ $entry->id }}][{{ $d }}]" value="{{ $h ? $h + 0 : '' }}" class="att-ot" @disabled(! $otOk) placeholder="{{ $otOk ? 'OT' : '–' }}" title="Overtime hours on day {{ $d }}" aria-label="{{ $entry->employee->name }}, overtime hours day {{ $d }}">@endif @endif</td>
          @endfor
          <td class="num fw-bold">{{ rtrim(rtrim((string) $entry->paid_days, '0'), '.') }}</td>
          @if($zplus)<td class="num fw-bold text-primary att-duties">{{ \App\Services\Attendance\AttendanceCodes::workedDuties((array) $entry->codes) }}</td>@endif
          @if($otOn)<td class="num fw-bold att-ot-total">@if($otRow){{ $entry->otTotal() + 0 }}@else<span class="text-secondary fw-normal">–</span>@endif</td>@endif</tr>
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
@if($editable && ! auth()->user()->isPi() && auth()->user()->can('manage-masters'))
{{-- Leave from the attendance row (owner, 21 Dec 2026): the same leave as on the employee page; the grid updates after saving. --}}
<div class="modal fade" id="attLeaveModal" tabindex="-1" aria-labelledby="attLeaveTitle" aria-hidden="true"><div class="modal-dialog"><div class="modal-content">
  <div class="modal-header"><h2 class="modal-title fs-5" id="attLeaveTitle">Leave – <span class="al-name"></span></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body">
    <div class="al-rejoin d-none mb-3"><div class="alert alert-info py-2 small mb-2"><span class="al-open"></span></div>
      <form method="post" class="d-flex gap-2 align-items-end al-rejoin-form">@csrf @method('patch')<input type="hidden" name="from_attendance" value="1">
        <div><label class="form-label small mb-0">Rejoined on</label><input type="date" name="rejoin_date" class="form-control form-control-sm" required data-no-said></div>
        <button class="btn btn-sm btn-success">Save rejoining date</button></form><hr></div>
    <form method="post" class="row g-2 al-store-form">@csrf<input type="hidden" name="from_attendance" value="1">
      <div class="col-6"><label class="form-label small mb-0">On leave from</label><input type="date" name="from_date" class="form-control form-control-sm" required data-no-said></div>
      <div class="col-6"><label class="form-label small mb-0">To (blank = not known)</label><input type="date" name="to_date" class="form-control form-control-sm" data-no-said></div>
      <div class="col-12"><label class="form-label small mb-0">Reason</label><input name="reason" maxlength="300" class="form-control form-control-sm" placeholder="e.g. Medical, family"></div>
      <div class="col-12 small text-secondary">Leave days are shown as LV (not paid). Enter the rejoining date when the person comes back.</div>
      <div class="col-12 text-end"><button class="btn btn-sm wo-btn-primary">Save leave</button></div></form>
  </div></div></div></div>
<script>
  document.querySelectorAll('.att-leave-btn').forEach(b => b.addEventListener('click', () => {
    const m = document.getElementById('attLeaveModal');
    m.querySelector('.al-name').textContent = b.dataset.name;
    m.querySelector('.al-store-form').action = b.dataset.store;
    const rj = m.querySelector('.al-rejoin');
    rj.classList.toggle('d-none', !b.dataset.rejoin);
    if (b.dataset.rejoin) { m.querySelector('.al-rejoin-form').action = b.dataset.rejoin; m.querySelector('.al-open').textContent = b.dataset.open; }
  }));
</script>
@endif
@if($editable)
<script>
  // Overtime only on a day worked (P, 1, 2, 3, HD; owner 21 Dec 2026): any other code locks and empties the day's OT box.
  function attOtLock(sel) {
    const box = sel.parentNode.querySelector('.att-ot'); if (!box) return;
    const ok = ['P', '1', '2', '3', 'HD'].includes(sel.value);
    box.disabled = !ok; box.placeholder = ok ? 'OT' : '–';
    if (!ok && box.value) { box.value = ''; box.dispatchEvent(new Event('input', { bubbles: true })); }
  }
</script>
@endif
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
  // Total overtime hours of the row as the day boxes are filled (owner, 21 Dec 2026)
  document.addEventListener('input', function (e) {
    const box = e.target; if (!box.matches('.att-grid .att-ot')) return;
    const row = box.closest('tr'), cell = row && row.querySelector('.att-ot-total'); if (!cell) return;
    let t = 0; row.querySelectorAll('.att-ot').forEach(b => { t += parseFloat(b.value) || 0; });
    cell.textContent = Math.round(t * 100) / 100;
  });
</script>
@endif
