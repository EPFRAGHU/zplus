{{-- Pin-month bar (owner, 7 Dec 2026): FY months April–March with status colours; click a month for its panel,
     pin it so every month page opens on it. Per user, kept across sign-in/sign-out. --}}
@php
  $pinnedMonth = \App\Support\WorkingMonth::pinned();
  $working = \App\Support\WorkingMonth::current();
  $shown = request('month') && preg_match('/^\d{4}-\d{2}$/', request('month')) ? request('month') : $working->format('Y-m');
  $fy = \App\Support\WorkingMonth::fyStart(\Carbon\CarbonImmutable::createFromFormat('!Y-m', $shown))->year;
@endphp
<section class="mb-bar" id="monthBar" data-fy="{{ $fy }}" data-selected="{{ $shown }}" data-pinned="{{ $pinnedMonth?->format('Y-m') }}"
  data-statuses="{{ route('month-bar.statuses') }}" data-panel="{{ route('month-bar.panel') }}" aria-label="Month bar">
  <div class="mb-row">
    <button type="button" class="mb-fy-btn" data-mb-fy="-1" title="Previous financial year" aria-label="Previous financial year">‹</button>
    <div class="mb-fy" title="Financial year"><span data-mb-fylabel>FY {{ $fy }}-{{ substr((string) ($fy + 1), 2) }}</span></div>
    <button type="button" class="mb-fy-btn" data-mb-fy="1" title="Next financial year" aria-label="Next financial year">›</button>
    <div class="mb-track" tabindex="0" role="listbox" aria-label="Months (use arrow keys)">
      <div class="mb-msg text-muted small">Loading months…</div>
    </div>
    <div class="mb-pin small" title="Every month page opens on the pinned month">
      @if($pinnedMonth)📌 <b>{{ $pinnedMonth->format('M Y') }}</b>
        <form method="post" action="{{ route('pinned-month') }}" class="d-inline">@csrf<input type="hidden" name="month" value=""><button class="btn btn-link btn-sm p-0 ms-1 align-baseline">Unpin</button></form>
      @else<span class="text-muted">No month pinned</span>@endif
    </div>
  </div>
  <div class="mb-legend small text-muted"><span><i class="mb-dot done"></i>Submitted / paid</span><span><i class="mb-dot pending"></i>Pending</span><span><i class="mb-dot draft"></i>Draft</span><span><i class="mb-dot none"></i>No work</span></div>
  <div class="mb-panel" hidden></div>
</section>
