<x-layouts.app title="Month Tracker" crumb="Overview / <span class='text-danger'>Month Tracker</span>" :quiet-title="true">
  {{-- Month Tracker (owner, 7 Dec 2026): every project's month through Attendance → Sub-bill → Tax invoice → Payment. Display only. --}}
  @php
    $q = array_filter($filters + ['month' => $month->format('Y-m')]);
    $box = fn (?string $s) => route('month-tracker.index', $q + array_filter(['show' => $s]));
    $on = fn (?string $s) => $show === $s ? ' active' : '';
    $dot = ['done' => 'mt-done', 'wait' => 'mt-wait', 'none' => 'mt-none', 'late' => 'mt-late'];
    $lakh = fn (float $v) => $v >= 100000 ? '₹'.number_format($v / 100000, 2).' L' : inr($v);
  @endphp
  <div class="wo">
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-diagram-3"></i></div>
    <div class="me-auto"><h1>Month Tracker – {{ $month->format('F Y') }}</h1>
      <p>Every project's month from Attendance to Sub-bill, Tax invoice and Payment. Green = done, amber = waiting, grey = not reached yet, red = stuck too long (attendance not locked by the {{ \App\Services\Reports\MonthTracker::ATTENDANCE_BY_DAY }}th of next month, or payment not received {{ \App\Services\Reports\MonthTracker::PAYMENT_DAYS }} days after the tax invoice). The button on each row opens the next step.</p></div>
  </div>

  <div class="wo-kpis">
    <a class="wo-kpi k-amber kpi-link{{ $on('attendance') }}" href="{{ $box('attendance') }}"><i class="bi bi-calendar-check"></i><div><div class="l">Attendance pending</div><div class="v">{{ $f['attendance'] }} <small class="fs-6 fw-normal">projects</small></div></div></a>
    <a class="wo-kpi k-blue kpi-link{{ $on('bills') }}" href="{{ $box('bills') }}"><i class="bi bi-receipt"></i><div><div class="l">Sub-bills to make / submit</div><div class="v">{{ $f['bills'] }}</div></div></a>
    <a class="wo-kpi k-violet kpi-link{{ $on('taxes') }}" href="{{ $box('taxes') }}"><i class="bi bi-file-earmark-text"></i><div><div class="l">Tax invoices to make / submit</div><div class="v">{{ $f['taxes'] }}</div></div></a>
    <a class="wo-kpi k-red kpi-link{{ $on('due') }}" href="{{ $box('due') }}"><i class="bi bi-hourglass-split"></i><div><div class="l">Payment due</div><div class="v" style="font-size:1.2rem">{{ $lakh($f['due']) }}</div></div></a>
    <a class="wo-kpi k-green kpi-link{{ $on('paid') }}" href="{{ $box('paid') }}"><i class="bi bi-check2-circle"></i><div><div class="l">Fully paid</div><div class="v">{{ $f['paid'] }} <small class="fs-6 fw-normal">work orders</small></div></div></a>
  </div>

  <form method="get" class="wo-bar" action="{{ route('month-tracker.index') }}">
    <div class="wo-pick"><span>Month</span><x-month-picker :value="$month->format('Y-m')" /></div>
    <label class="wo-pick"><span>Agency</span><select name="agency" class="form-select" onchange="this.form.contract.value='';this.form.client.value='';this.form.project.value='';this.form.submit()"><option value="">All</option>@foreach($agencies as $a)<option value="{{ $a->id }}" @selected($filters['agency'] === $a->id)>{{ $a->name }}</option>@endforeach</select></label>
    <label class="wo-pick"><span>Client</span><select name="client" class="form-select" onchange="this.form.contract.value='';this.form.project.value='';this.form.submit()"><option value="">All</option>@foreach($clients as $c)<option value="{{ $c->id }}" @selected($filters['client'] === $c->id)>{{ $c->name }}</option>@endforeach</select></label>
    <label class="wo-pick"><span>Work order</span><select name="contract" class="form-select" onchange="this.form.project.value='';this.form.submit()"><option value="">All</option>@foreach($contracts as $c)<option value="{{ $c->id }}" @selected($filters['contract'] === $c->id)>{{ $c->contract_no }}</option>@endforeach</select></label>
    <label class="wo-pick"><span>Project</span><select name="project" class="form-select"><option value="">All projects</option>@foreach($projectOptions as $pp)<option value="{{ $pp->id }}" @selected($filters['project'] === $pp->id)>{{ $pp->label() }}</option>@endforeach</select></label>
    <x-extra-filters :show="['pi', 'post']" />
    @if($show)<input type="hidden" name="show" value="{{ $show }}">@endif
    <button class="btn wo-btn-primary">Show</button>
    @if(array_filter(\Illuminate\Support\Arr::only(request()->query(), ['client', 'contract', 'project', 'pi', 'post'])))<a class="btn btn-link px-1" href="{{ route('month-tracker.index', ['month' => $month->format('Y-m'), 'client' => '', 'contract' => '']) }}">Clear</a>@endif
  </form>

  @if($show)
    <div class="small mb-2">Showing only: <b>{{ ['attendance' => 'attendance pending', 'bills' => 'sub-bills to make or submit', 'taxes' => 'tax invoices to make or submit', 'due' => 'payment due', 'paid' => 'paid', 'late' => 'stuck too long'][$show] }}</b> · <a href="{{ $box(null) }}">Show all</a></div>
  @elseif($f['late'])
    <div class="alert alert-danger py-2 small"><b>{{ $f['late'] }} {{ \Illuminate\Support\Str::plural('project', $f['late']) }} stuck too long</b> (red below). <a href="{{ $box('late') }}">Show only those</a></div>
  @endif

  {{-- Charts --}}
  <div class="mt-charts">
    <div class="wo-card p-3">
      <h2 class="h6 fw-bold">Where the projects are ({{ $f['projects'] }})</h2>
      @php($max = max(1, $f['projects']))
      @foreach($f['funnel'] as $stage => $n)
        <div class="mt-fun"><span>{{ $stage }} done</span><div class="mt-fun-bar"><i style="width:{{ round($n / $max * 100) }}%"></i></div><b>{{ $n }}</b></div>
      @endforeach
    </div>
    <div class="wo-card p-3">
      <h2 class="h6 fw-bold">Billed vs received <small class="text-muted fw-normal">(last 6 months)</small></h2>
      @php($tmax = max(1, collect($trend)->max(fn ($t) => max($t['billed'], $t['received']))))
      <div class="mt-trend">
        @foreach($trend as $t)
          <div class="mt-tcol" title="{{ $t['label'] }}: billed {{ inr($t['billed']) }}, received {{ inr($t['received']) }}">
            <div class="mt-tbars"><i class="b" style="height:{{ round($t['billed'] / $tmax * 100) }}%"></i><i class="r" style="height:{{ round($t['received'] / $tmax * 100) }}%"></i></div>
            <small>{{ $t['label'] }}</small></div>
        @endforeach
      </div>
      <div class="small text-muted"><i class="mt-key b"></i>Billed (tax invoices) <i class="mt-key r ms-2"></i>Received (approved payments)</div>
    </div>
    @if($outstanding !== null)
    <div class="wo-card p-3">
      <h2 class="h6 fw-bold">Outstanding by work order</h2>
      @php($omax = max(1, collect($outstanding)->map(fn ($a) => array_sum($a))->max() ?? 1))
      @forelse($outstanding as $no => $ages)
        <div class="mt-out" title="{{ collect($ages)->map(fn ($v, $a) => $a.' days: '.inr($v))->join(' · ') }}"><span class="text-truncate">{{ $no }}</span>
          <div class="mt-out-bar">@foreach($ages as $a => $v)@if($v > 0)<i class="a{{ $loop->index }}" style="width:{{ $v / $omax * 100 }}%"></i>@endif @endforeach</div><b>{{ $lakh(array_sum($ages)) }}</b></div>
      @empty
        <div class="text-muted small">Nothing outstanding.</div>
      @endforelse
      <div class="small text-muted mt-1"><i class="mt-key a0"></i>0–30 <i class="mt-key a1 ms-2"></i>31–60 <i class="mt-key a2 ms-2"></i>61–90 <i class="mt-key a3 ms-2"></i>90+ days</div>
    </div>
    @endif
    <div class="wo-card p-3">
      <h2 class="h6 fw-bold">Dates for {{ $month->format('F') }}</h2>
      @foreach($calendar as $c)
        <div class="mt-cal {{ $dot[$c['state']] ?? 'mt-none' }}"><span class="mt-cal-d">{{ $c['date']->format('d M') }}</span>
          <span class="me-auto">{{ $c['label'] }}</span>
          <b>@if($c['of'] === 0)—@elseif($c['state'] === 'done')✔ all {{ $c['of'] }}@else{{ $c['done'] }} of {{ $c['of'] }}@endif</b></div>
      @endforeach
    </div>
  </div>

  {{-- Progress rows --}}
  @forelse($groups as $g)
    @php($c = $g['contract'])
    <div class="wo-card mb-3">
      <div class="d-flex align-items-center flex-wrap gap-2 px-3 pt-3 pb-1">
        <a class="fw-bold text-decoration-none" href="{{ route('contracts.show', $c) }}">{{ $c->contract_no }}</a>
        <span class="small text-secondary">{{ $c->client?->short_code ?: $c->client?->name }}</span>
        @can('billing')<a class="btn btn-sm wo-btn-blue py-0" href="{{ route('month-check.index', ['contract' => $c->id, 'month' => $month->format('Y-m')]) }}"><i class="bi bi-clipboard-check me-1"></i>Check month</a>@endcan
        <span class="ms-auto small">@foreach($g['taxes'] as $t)<a href="{{ route('tax-invoices.show', $t) }}" class="me-2">Tax invoice {{ $t->number }}</a>@endforeach
          @if($g['total'] > 0)<b>{{ $lakh($g['total']) }}</b>@endif</span>
      </div>
      <div class="px-3 pb-2">
        @foreach($g['rows'] as $r)
          <div class="mt-row">
            <div class="mt-proj" title="{{ $r['project']->name }}">{{ $r['project']->code }}</div>
            <div class="mt-steps">
              @foreach($r['stages'] as $name => [$state, $text])
                <div class="mt-step {{ $dot[$state] }}"><i class="mt-dot"></i><span><b>{{ $name }}</b>@if($text)<small>{{ $text }}</small>@endif</span></div>
              @endforeach
            </div>
            <div class="mt-next">@if($r['next'])<a class="btn btn-sm {{ $r['next'][0] === 'Approve' || $r['next'][0] === 'Approve payment' ? 'btn-warning' : 'wo-btn-primary' }}" href="{{ $r['next'][1] }}">{{ $r['next'][0] }} ›</a>@elseif($r['stages']['Payment'][0] === 'done')<span class="text-success small fw-semibold">✔ Complete</span>@endif</div>
          </div>
        @endforeach
      </div>
    </div>
  @empty
    <div class="wo-empty">No projects for {{ $month->format('F Y') }} with these filters.@if($show) <a href="{{ $box(null) }}">Show all</a>@endif</div>
  @endforelse
  </div>
</x-layouts.app>
