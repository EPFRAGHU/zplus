@props(['project', 'month', 'current'])
{{-- Step bar (owner, 7 Dec 2026): where this project's month is in Attendance → Sub-bill → Tax invoice → Payment, and the
     next step. Shown on the Attendance, Sub-bill, Tax invoice and Payment pages; refreshed after every save. --}}
@php
  $row = $project && $month ? app(\App\Services\Reports\MonthTracker::class)->forProject($project, \Carbon\CarbonImmutable::parse($month)->startOfMonth(), auth()->user()) : null;
  $dot = ['done' => 'mt-done', 'wait' => 'mt-wait', 'none' => 'mt-none', 'late' => 'mt-late'];
  $stages = $row['stages'] ?? [];
  // A direct bill (Z Plus work order with pay rules, owner 9 Dec 2026) is the tax invoice: three steps only.
  if ($row && $row['bill']?->direct) {
      $stages = ['Attendance' => $stages['Attendance'], 'Bill / Tax invoice' => $stages['Sub-bill'], 'Payment' => $stages['Payment']];
      $current = $current === 'Sub-bill' ? 'Bill / Tax invoice' : $current;
  }
@endphp
@if($row)
<div class="fs-bar d-print-none">
  <div class="fs-steps">
    @foreach($stages as $name => [$state, $text])
      <div @class(['fs-step', $dot[$state], 'fs-here' => $name === $current])>
        <span class="fs-n">@if($state === 'done')✔@else{{ $loop->iteration }}@endif</span>
        <span><b>{{ $name }}</b>@if($name === $current)<em>you are here</em>@elseif($text)<small>{{ $text }}</small>@endif</span>
      </div>
      @unless($loop->last)<span class="fs-sep">›</span>@endunless
    @endforeach
  </div>
  <div class="fs-next">
    @if($row['next'])<span class="small text-muted me-1">Next:</span><a class="btn btn-sm wo-btn-primary" href="{{ $row['next'][1] }}">{{ $row['next'][0] }} ›</a>
    @elseif($row['stages']['Payment'][0] === 'done')<span class="text-success fw-semibold small">✔ This month is complete</span>@endif
    <a class="small ms-2" href="{{ route('month-tracker.index', ['month' => \Carbon\CarbonImmutable::parse($month)->format('Y-m'), 'contract' => $project->gem_contract_id]) }}">Month Tracker</a>
  </div>
</div>
@endif
