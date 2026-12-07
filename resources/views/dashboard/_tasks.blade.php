{{-- My tasks (owner, 7 Dec 2026): what this user should do next, by role. Display only. --}}
@php($myTasks = app(\App\Services\Reports\Checklist::class)->tasks(auth()->user()))
<div class="wo-card p-3 mb-3 my-tasks">
  <div class="d-flex align-items-center gap-2 mb-2"><i class="bi bi-list-check fs-5 text-primary"></i><b>My tasks</b>
    <span class="small text-secondary">{{ \App\Models\User::ROLES[auth()->user()->role] ?? '' }}{{ \App\Services\Approvals\Approvals::canApprove(auth()->user()) ? ' · Super Admin' : '' }}</span>
    <a class="btn btn-sm wo-btn-blue ms-auto" href="{{ route('month-tracker.index') }}"><i class="bi bi-diagram-3 me-1"></i>Month Tracker</a></div>
  @forelse($myTasks as $t)
    <a class="mytask mytask-{{ $t['tone'] }}" href="{{ $t['url'] }}"><b>{{ $t['count'] }}</b> {{ $t['label'] }} <span class="ms-auto">›</span></a>
  @empty
    <div class="text-success small fw-semibold"><i class="bi bi-check2-circle me-1"></i>Nothing waiting for you. All done.</div>
  @endforelse
</div>
