{{-- Monthly attendance grid. Expects $sheet, $codes (code => label), $editable, $action (form URL). --}}
@php($days = $sheet->month->daysInMonth)
<form method="post" action="{{ $action }}">
  @csrf @method('put')
  <div class="z-card mb-3">
    <div class="z-card-h"><h2>Daily codes</h2>
      <div class="small text-secondary">@foreach($codes as $k => $v)<span class="me-2"><b class="mono">{{ $k }}</b> {{ $v }}</span>@endforeach</div></div>
    <div class="table-responsive"><table class="table table-sm att-grid mb-0">
      <thead><tr><th>Staff</th>
        @for($d = 1; $d <= $days; $d++)<th>{{ $d }}<div class="fw-normal text-secondary">{{ substr($sheet->month->setDay($d)->format('D'), 0, 2) }}</div></th>@endfor
        <th class="num">Paid days</th></tr></thead>
      <tbody>
      @forelse($sheet->entries->sortBy('employee.name') as $entry)
        @php($exit = $entry->employee->exitIn($sheet->month))
        <tr @class(['att-left' => $exit])><td><div class="fw-semibold">{{ $entry->employee->name }}</div><div class="small text-secondary">{{ $entry->employee->post?->designation }}</div>
          @if($exit)<span class="badge text-bg-danger">{{ $entry->employee->replacedBy?->reasonLabel() ?? 'Resigned' }} · last day {{ $exit->format('d.m.Y') }}</span>
            @if($entry->employee->replacedBy?->newEmployee)<div class="small text-secondary">Replaced by {{ $entry->employee->replacedBy->newEmployee->name }} from {{ $entry->employee->replacedBy->joining_date->format('d.m.Y') }}</div>@endif
          @elseif(($rf = $entry->employee->replacementFor) && $rf->joining_date->isSameMonth($sheet->month))<span class="badge text-bg-success">Joined {{ $rf->joining_date->format('d.m.Y') }}</span><div class="small text-secondary">In place of {{ $rf->oldEmployee?->name }}</div>@endif
          @if($editable)<label class="d-block small text-secondary mt-1">Last working day <input type="date" name="exit[{{ $entry->id }}]" value="{{ $exit?->toDateString() }}"
            min="{{ $sheet->month->startOfMonth()->toDateString() }}" max="{{ $sheet->month->endOfMonth()->toDateString() }}" class="form-control form-control-sm d-inline-block w-auto"
            title="Only if the person resigned or left this month; days after it are not paid"></label>@endif</td>
          @for($d = 1; $d <= $days; $d++)
            @php($c = $entry->codes[$d] ?? $entry->codes[(string) $d] ?? 'A')
            @if($exit && $d > $exit->day)<td class="c-LEFT" title="After the last working day: not paid"><span class="mono small">–</span></td>@continue @endif
            <td class="c-{{ $c }}">@if(! $editable)<span class="mono small">{{ $c }}</span>@else
              <select name="codes[{{ $entry->id }}][{{ $d }}]" class="form-select c-{{ $c }}" aria-label="{{ $entry->employee->name }}, day {{ $d }}" onchange="this.className='form-select c-'+this.value;this.parentNode.className='c-'+this.value">
                @foreach(array_keys($codes) as $k)<option @selected($k === $c)>{{ $k }}</option>@endforeach
              </select>@endif</td>
          @endfor
          <td class="num fw-bold">{{ rtrim(rtrim((string) $entry->paid_days, '0'), '.') }}</td></tr>
      @empty
        <tr><td colspan="{{ $days + 2 }}" class="text-center text-secondary py-4">No staff on this project yet.</td></tr>
      @endforelse
      </tbody></table></div>
    <div class="d-flex gap-2 justify-content-between align-items-center p-3 border-top flex-wrap">
      <span class="small text-secondary">Paid days count every code except A and L. HD counts as half a day. Days before joining or after the last working day are not paid; enter the last working day of anyone who resigned this month (shown in red).</span>
      @if($editable)<button class="btn btn-outline-primary">Save attendance</button>@endif
    </div>
  </div>
</form>
