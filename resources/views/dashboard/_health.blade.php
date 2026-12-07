{{-- System health and data checks (owner, 7 Dec 2026): developer only. Display only. --}}
@can('view-activity')
@php($ck = app(\App\Services\Reports\Checklist::class))
@php($hl = $ck->health())
<div class="wo-card p-3 mb-3">
  <div class="d-flex align-items-center gap-2 mb-2"><i class="bi bi-heart-pulse fs-5 text-danger"></i><b>System health</b><span class="small text-secondary">developer only · today (IST)</span>
    <a class="btn btn-sm wo-btn-blue ms-auto" href="{{ route('activity.index') }}"><i class="bi bi-clock-history me-1"></i>Activity log</a></div>
  <div class="hl-tiles">
    <a class="hl-tile" href="{{ route('releases') }}"><small>Version live</small><b>v{{ $hl['version'] }}</b><small>{{ $hl['released'] }}</small></a>
    <div @class(['hl-tile', 'hl-bad' => $hl['errors'] > 0, 'hl-ok' => $hl['errors'] === 0])><small>Errors today</small><b>{{ $hl['errors'] ?? '—' }}</b><small>{{ $hl['errors'] === null ? 'no log file' : 'in the app log' }}</small></div>
    <div class="hl-tile"><small>Signed in today</small><b>{{ $hl['signedIn'] }}</b><small>users</small></div>
    <a class="hl-tile" href="{{ route('activity.index') }}"><small>Changes today</small><b>{{ $hl['activity'] }}</b><small>Activity log entries</small></a>
  </div>
  <div class="row g-3 mt-1">
    <div class="col-lg-6">
      <div class="small fw-semibold text-muted mb-1">Data checks</div>
      @foreach($ck->checks() as $c)
        <a class="hl-check {{ $c['count'] ? 'hl-bad' : 'hl-ok' }}" href="{{ $c['url'] }}" title="{{ $c['hint'] }}">
          <i class="bi {{ $c['count'] ? 'bi-x-circle-fill' : 'bi-check-circle-fill' }}"></i><span class="me-auto">{{ $c['label'] }}</span><b>{{ $c['count'] }}</b></a>
      @endforeach
    </div>
    <div class="col-lg-6">
      <div class="small fw-semibold text-muted mb-1">Today's timeline</div>
      @forelse($hl['timeline'] as $e)
        <div class="hl-tl"><span class="text-muted">{{ $e->created_at->timezone('Asia/Kolkata')->format('H:i') }}</span> <b>{{ $e->user_name ?? 'System' }}</b> · {{ \App\Models\ActivityLog::ACTIONS[$e->action][0] ?? $e->action }} {{ $e->section }} {{ $e->subject_label }}</div>
      @empty
        <div class="text-muted small">Nothing yet today.</div>
      @endforelse
    </div>
  </div>
</div>
@endcan
