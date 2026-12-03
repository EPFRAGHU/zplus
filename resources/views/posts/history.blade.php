{{-- Post history (owner, 3 Dec 2026): everyone who has held this post, with the months billed for each, joining date,
     last working day and the date they became Inactive. --}}
<x-layouts.app :title="'History – '.$post->designation" crumb="Masters / Posts / <span class='text-danger'>History</span>" :quiet-title="true">
  @php
    $pj = $post->project; $k = $pj->contract;
    $now = $staff->where('state', 'now')->count(); $leaving = $staff->where('state', 'leaving')->count(); $earlier = $staff->where('state', 'earlier')->count();
    $days = fn ($d) => rtrim(rtrim(number_format((float) $d, 1, '.', ''), '0'), '.');
  @endphp
  <div class="wo">
    <div class="wo-head">
      <div class="wo-head-icon"><i class="bi bi-clock-history"></i></div>
      <div class="me-auto"><h1>{{ $post->designation }} <span class="badge text-bg-light border align-middle">{{ $pj->code }}</span></h1>
        <p>Work order: <b>{{ $k->contract_no }}</b> <span class="mx-1">|</span> Agency: <b>{{ $k->agency->name }} ({{ $k->agency->code }})</b> <span class="mx-1">|</span> Client: <b>{{ $k->client?->name }}</b> <span class="mx-1">|</span> Project: {{ $pj->name }}</p></div>
      <div class="wo-actions d-flex gap-2 flex-wrap">
        @can('manage-masters')@if($post->replaceable->isNotEmpty())<button type="button" class="btn wo-btn-primary" data-replace="{{ $post->replaceData() }}" data-post="{{ $post->id }}"><i class="bi bi-arrow-left-right me-1"></i>Replace staff</button>@endif @endcan
        <a class="btn wo-btn-blue" href="{{ route('posts.index') }}"><i class="bi bi-arrow-left me-1"></i>Posts</a></div>
    </div>

    <div class="wo-kpis">
      <div class="wo-kpi k-amber"><i class="bi bi-clipboard-check"></i><div><div class="l">Sanctioned</div><div class="v">{{ $post->sanctionedLabel() }}</div></div></div>
      <div class="wo-kpi k-green"><i class="bi bi-person-check"></i><div><div class="l">On the post now</div><div class="v">{{ $now }}</div></div></div>
      <div class="wo-kpi k-violet"><i class="bi bi-hourglass-split"></i><div><div class="l">Left, month not locked yet</div><div class="v">{{ $leaving }}</div></div></div>
      <div class="wo-kpi k-red"><i class="bi bi-person-dash"></i><div><div class="l">Earlier on this post</div><div class="v">{{ $earlier }}</div></div></div>
      <div class="wo-kpi k-blue"><i class="bi bi-currency-rupee"></i><div><div class="l">Rate</div><div class="v" style="font-size:1.2rem">{{ inr($post->rate) }}</div></div></div>
    </div>

    @if($replacements->isNotEmpty())
      <div class="wo-card"><div class="wo-body"><div class="fw-semibold mb-2"><i class="bi bi-arrow-left-right me-1"></i>Replacements on this post</div>
        <div class="table-responsive"><table class="table table-sm align-middle wo-table mb-0">
          <thead><tr><th>Left</th><th>Last working day</th><th>Reason</th><th>Replaced by</th><th>Joined</th><th>Entered by</th></tr></thead>
          <tbody>@foreach($replacements as $rp)
            <tr><td class="fw-semibold">{{ $rp->oldEmployee?->name }} <span class="text-secondary small">{{ $rp->oldEmployee?->emp_code }}</span></td>
              <td>{{ $rp->last_working_day->format('d.m.Y') }}</td><td>{{ $rp->reasonLabel() }}@if($rp->note)<div class="small text-secondary">{{ $rp->note }}</div>@endif</td>
              <td class="fw-semibold">{{ $rp->newEmployee?->name }} <span class="text-secondary small">{{ $rp->newEmployee?->emp_code }}</span>@if($rp->newEmployee?->status === 'inactive' && ! $rp->newEmployee->exit_date)<span class="badge text-bg-warning ms-1">waiting for approval</span>@endif</td>
              <td>{{ $rp->joining_date->format('d.m.Y') }}</td><td class="small text-secondary">{{ $rp->creator?->name }}, {{ $rp->created_at->format('d.m.Y') }}</td></tr>
          @endforeach</tbody></table></div></div></div>
    @endif

    @forelse($staff as $r)
      @php($e = $r['employee'])
      <article class="wo-card">
        <div class="wo-row">
          <div class="me-auto min-w-0">
            <div class="d-flex align-items-center gap-2 flex-wrap">
              <a class="wo-no text-decoration-none" href="{{ route('employees.show', $e) }}">{{ $e->name }}</a><span class="text-secondary small">{{ $e->emp_code }}</span>
              @if($r['state'] === 'now')<span class="wo-fill full">On the post now</span>
              @elseif($r['state'] === 'leaving')<span class="wo-fill part" title="Stays Active until the month of the last working day is locked, then becomes Inactive by itself">Left – Active till {{ $e->exit_date->format('F Y') }} is locked</span>
              @else<span class="wo-fill none">{{ $r['movedOff'] && in_array($e->status, ['active', 'notice'], true) ? 'Moved to another post' : 'Inactive' }}</span>@endif
            </div>
            <div class="wo-meta">Joined: <b>{{ $e->joining_date?->format('d.m.Y') ?? '—' }}</b>
              <span class="mx-1">|</span> Last working day: <b>{{ $e->exit_date?->format('d.m.Y') ?? '—' }}</b>
              @if($e->exit_date)<span class="mx-1">|</span> Inactive from: <b>{{ $r['inactiveFrom']->format('d.m.Y') }}</b>@endif
              <span class="mx-1">|</span> Months billed: <b>{{ $r['lines']->count() }}</b>
              @if($rb = $replacements->firstWhere('old_employee_id', $e->id))<span class="mx-1">|</span> Replaced by <b>{{ $rb->newEmployee?->name }}</b> from {{ $rb->joining_date->format('d.m.Y') }} ({{ strtolower($rb->reasonLabel()) }})@endif
              @if($rf = $replacements->firstWhere('new_employee_id', $e->id))<span class="mx-1">|</span> Replacement for <b>{{ $rf->oldEmployee?->name }}</b>@endif</div>
          </div>
        </div>
        @if($r['lines']->isNotEmpty())
          <div class="wo-body"><div class="table-responsive"><table class="table table-sm align-middle wo-table mb-0">
            <thead><tr><th>Month</th><th>Sub-bill</th><th class="text-center">Days paid</th><th class="text-end">Rate</th><th class="text-end">Wages billed</th><th>Bill status</th></tr></thead>
            <tbody>
            @foreach($r['lines'] as $l)
              <tr><td class="fw-semibold">{{ $l->invoice->month->format('F Y') }}</td>
                <td>@can('billing')<a href="{{ route('invoices.show', $l->invoice_id) }}">{{ $l->invoice->invoice_no }}</a>@else{{ $l->invoice->invoice_no }}@endcan</td>
                <td class="text-center">{{ $days($l->paid_days) }}@if($l->rate_type === 'monthly' && $l->days_in_month) / {{ $l->days_in_month }}@endif</td>
                <td class="text-end">{{ inr($l->rate, true) }}{{ $l->rate_type === 'daily' ? '/day' : '' }}</td>
                <td class="text-end">{{ inr($l->amount, true) }}</td>
                <td><span class="badge text-bg-light border">{{ ucfirst($l->invoice->status) }}</span></td></tr>
            @endforeach
            </tbody>
            <tfoot><tr class="fw-semibold"><td colspan="2">Total</td><td class="text-center">{{ $days($r['lines']->sum('paid_days')) }}</td><td></td><td class="text-end">{{ inr($r['lines']->sum('amount'), true) }}</td><td></td></tr></tfoot>
          </table></div></div>
        @endif
      </article>
    @empty
      <div class="wo-empty">Nobody has been placed on this post yet.</div>
    @endforelse

    @if($unlinked->isNotEmpty())
      <p class="small text-secondary mt-3">Also billed on this designation (older bills not linked to an employee record):
        @foreach($unlinked as $l){{ $l->employee_name }} – {{ $l->invoice->month->format('M Y') }}{{ $loop->last ? '.' : ';' }} @endforeach</p>
    @endif
  </div>
  @can('manage-masters')@include('posts._replace-modal')@endcan
</x-layouts.app>
