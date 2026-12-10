{{-- Pin-month bar: details of one month (owner, 7 Dec 2026). Loaded into the bar's panel. --}}
@php
  $m = $d['month']; $key = $m->format('Y-m');
  $isPinned = $pinned && $pinned->format('Y-m') === $key;
  $colour = ['none' => 'secondary', 'draft' => 'primary', 'pending' => 'warning', 'done' => 'success'][$d['status']];
  $sheetsTotal = $d['sheetDraft'] + $d['sheetWaiting'] + $d['sheetLocked'];
@endphp
<div class="d-flex align-items-center flex-wrap gap-2 mb-2">
  <h2 class="h6 fw-bold mb-0">{{ $m->format('F Y') }}</h2>
  <span class="badge text-bg-{{ $colour }}">{{ \App\Services\Reports\MonthStatus::short($d) }}</span>
  @if($isPinned)<span class="badge rounded-pill text-bg-light border">📌 Pinned</span>@endif
  <div class="ms-auto d-flex gap-2 flex-wrap">
    <form method="post" action="{{ route('pinned-month') }}" class="d-inline">@csrf
      <input type="hidden" name="month" value="{{ $isPinned ? '' : $key }}">
      <button class="btn btn-sm {{ $isPinned ? 'btn-outline-secondary' : 'btn-primary' }}">{{ $isPinned ? 'Unpin' : '📌 Pin month' }}</button>
    </form>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-mb-close aria-label="Close">✕</button>
  </div>
</div>
@if($d['drafts']->isNotEmpty())
<div class="alert alert-primary py-2 px-3 small mb-2"><b>Still in draft ({{ $d['drafts']->count() }}):</b>
  @foreach($d['drafts']->take(12) as $x)<a href="{{ $x['url'] }}" class="fw-semibold">{{ $x['what'] }}</a>{{ $loop->last ? '' : ' · ' }}@endforeach{{ $d['drafts']->count() > 12 ? ' …' : '' }}
  <span class="text-muted">– submit or finish these and the month turns green.</span></div>
@endif
<div class="mb-steps">
  <a class="mb-step" href="{{ route('attendance.index', ['month' => $key]) }}">
    <div class="mb-step-h"><span class="mb-n">1</span>Prepare · Attendance</div>
    <div>{{ $d['sheetLocked'] }} approved @if($d['sheetWaiting']) · <b class="text-warning-emphasis">{{ $d['sheetWaiting'] }} waiting</b>@endif @if($d['sheetDraft']) · <b class="text-primary">{{ $d['sheetDraft'] }} being entered</b>@endif</div>
    @if($d['notStarted'])<div class="text-warning-emphasis fw-semibold">{{ $d['notStarted'] }} of {{ $d['expected'] }} projects not started</div>@elseif(! $sheetsTotal)<div class="text-muted">Not started</div>@endif
  </a>
  <a class="mb-step" href="{{ route('invoices.index', ['month' => $key]) }}">
    <div class="mb-step-h"><span class="mb-n">2</span>Check · Sub-bills</div>
    <div>{{ $d['bills'] }} made @if($d['billDraft']) · <b class="text-primary">{{ $d['billDraft'] }} draft</b>@endif @if($d['billSubmitted']) · {{ $d['billSubmitted'] }} submitted @endif</div>
    @if($d['lockedNoBill'])<div class="text-warning-emphasis fw-semibold">{{ $d['lockedNoBill'] }} approved attendance without a sub-bill</div>@endif
    @if($d['bills'])<div class="text-muted">{{ inr($d['billed'], true) }}</div>@endif
  </a>
  <a class="mb-step" href="{{ route('tax-invoices.index', ['month' => $key]) }}">
    <div class="mb-step-h"><span class="mb-n">3</span>Submit · Tax invoices</div>
    <div>{{ $d['taxCount'] }} made @if($d['taxDraft']) · <b class="text-primary">{{ $d['taxDraft'] }} draft</b>@endif</div>
    @if($d['noTax'])<div class="text-warning-emphasis fw-semibold">{{ $d['noTax'] }} sub-bills not in a tax invoice</div>@endif
    @if($d['taxCount'])<div class="text-muted small text-truncate" title="{{ $d['taxes']->pluck('number')->join(', ') }}">{{ $d['taxes']->pluck('number')->take(3)->join(', ') }}{{ $d['taxCount'] > 3 ? ' …' : '' }}@if($d['taxes']->first()?->invoice_date) · dated {{ $d['taxes']->first()->invoice_date->format('d.m.Y') }}@endif</div>@endif
  </a>
  @can('billing')
  <a class="mb-step" href="{{ route('payments.index', ['tab' => 'outstanding']) }}">
    <div class="mb-step-h"><span class="mb-n">4</span>Track · Payments</div>
    <div>{{ $d['paid'] }} of {{ $d['bills'] }} sub-bills paid</div>
    @if($d['bills'] && $d['paid'] < $d['bills'])<div class="text-muted">{{ $d['bills'] - $d['paid'] }} still to receive</div>@endif
  </a>
  @endcan
</div>
<div class="mt-2 small">
  <div class="fw-semibold text-muted mb-1">History</div>
  @forelse($d['history'] as $h)
    @php $what = \App\Models\ActivityLog::ACTIONS[$h->action][0] ?? $h->action; @endphp
    <div class="mb-hist"><span class="text-muted">{{ $h->created_at->timezone('Asia/Kolkata')->format('d M, H:i') }}</span>
      · {{ $h->user_name ?? 'System' }} · <b>{{ $what }}</b> {{ $h->section }} {{ $h->subject_label }}
      @if(filled($h->note)) — {{ \Illuminate\Support\Str::limit($h->note, 90) }} @endif</div>
  @empty
    <div class="text-muted">Nothing recorded for this month yet.</div>
  @endforelse
</div>
