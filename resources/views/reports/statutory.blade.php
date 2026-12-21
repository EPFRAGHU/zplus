<x-layouts.app title="Statutory deductions" crumb="Payroll / <span class='text-danger'>Statutory deductions</span>" :quiet-title="true">
  @php
    $rs = fn (int $paise) => inr($paise / 100, true);
    $cols = \App\Http\Controllers\StatutoryReportController::columns($kind);
    $base = array_filter(['month' => $month->format('Y-m'), 'agency' => $canPickAgency ? $agency?->id : null, 'contract' => $contract?->id, 'project' => $project?->id]
      + request()->only(['status', 'leave', 'client', 'bank', 'use', 'q']), fn ($v) => filled($v));
    $tabUrl = fn ($k) => route('statutory.show', $base + ['tab' => $k]);
    // Same column widths in every project table so the columns line up down the page (owner, 4 Dec 2026).
    // Fixed widths; Name takes the rest. Below the minimum width the table scrolls instead of cutting figures.
    $minW = 36 + 96 + 200 + 130 + 170 + 56 + 124 * count($cols);
    $colgroup = '<colgroup><col style="width:36px"><col style="width:96px"><col><col style="width:130px"><col style="width:170px"><col style="width:56px">'
      .str_repeat('<col style="width:124px">', count($cols)).'</colgroup>';
  @endphp
  <div class="wo">
    <div class="wo-head">
      <div class="wo-head-icon"><i class="bi bi-shield-check"></i></div>
      <div class="me-auto"><h1>Statutory deductions – {{ $month->format('F Y') }}</h1>
        <p>{{ $agency?->name ?? 'Choose the agency' }} · staff whose EPF, ESIC or TDS was deducted, by work order and project. Each report is its own PDF / Word / Excel. Only approved (locked) months.</p></div>
    </div>

    @if($data)
    <div class="wo-kpis">
      @foreach(\App\Services\Reports\StatutoryDeductions::KINDS as $k => $label)
        @php($d = $all[$k])
        <div @class(['wo-kpi', 'k-blue' => $k === 'epf', 'k-violet' => $k === 'esic', 'k-amber' => $k === 'tds'])><i class="bi {{ ['epf' => 'bi-piggy-bank', 'esic' => 'bi-heart-pulse', 'tds' => 'bi-percent'][$k] }}"></i>
          <div><div class="l">{{ $label }} deducted · {{ $d['people'] }} staff</div><div class="v" style="font-size:1.15rem">{{ $rs($d['total']['ee'] ?? 0) }}</div></div></div>
      @endforeach
      <div class="wo-kpi k-green"><i class="bi bi-calendar-check"></i><div><div class="l">Approved project months</div><div class="v">{{ $data['sheets'] }}</div></div></div>
      <div class="wo-kpi k-red"><i class="bi bi-exclamation-circle"></i><div><div class="l">{{ \App\Http\Controllers\StatutoryReportController::idLabel($kind) }} missing ({{ \App\Services\Reports\StatutoryDeductions::KINDS[$kind] }})</div><div class="v">{{ $data['missing'] }}</div></div></div>
    </div>
    @endif

    <form class="wo-bar" method="get" action="{{ route('statutory.show') }}">
      <input type="hidden" name="tab" value="{{ $kind }}">
      @if($canPickAgency)
        <label class="wo-pick"><span>Agency:</span><select name="agency" class="form-select">@foreach($agencies as $a)<option value="{{ $a->id }}" @selected($agency?->id === $a->id)>{{ $a->name }}</option>@endforeach</select></label>
      @endif
      <div class="wo-pick"><span>Month:</span><x-month-picker id="st-month" :value="$month->format('Y-m')" /></div>
      <label class="wo-pick"><span>Work order:</span>
        <select name="contract" class="form-select"><option value="">All work orders</option>
          @foreach($contracts as $c)<option value="{{ $c->id }}" @selected($contract?->id === $c->id)>{{ $c->contract_no }}</option>@endforeach</select></label>
      <label class="wo-pick"><span>Project:</span>
        <select name="project" class="form-select" @disabled(! $contract)><option value="">All projects</option>
          @foreach($projects as $p)<option value="{{ $p->id }}" @selected($project?->id === $p->id)>{{ $p->code }} – {{ $p->name }}</option>@endforeach</select></label>
      @include('partials.people-filters', ['agencyId' => $agency?->id])
      <button class="btn wo-btn-primary">Show</button>
      @if($contract || collect(['status', 'leave', 'client', 'bank', 'use', 'q'])->contains(fn ($k) => filled(request($k))))<a class="btn btn-link px-1" href="{{ route('statutory.show', array_filter(['tab' => $kind, 'month' => $month->format('Y-m'), 'agency' => $canPickAgency ? $agency?->id : null])) }}">Clear</a>@endif
    </form>

    @if($data)
      <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <nav class="wo-tabs" aria-label="Report">
          @foreach(\App\Services\Reports\StatutoryDeductions::KINDS as $k => $label)
            <a href="{{ $tabUrl($k) }}" @class(['on' => $kind === $k])>{{ $label }} ({{ $all[$k]['people'] }})</a>
          @endforeach
        </nav>
        @if($data['people'])
          <div class="ms-auto d-flex gap-2 flex-wrap">
            <a class="btn wo-btn-pdf" href="{{ route('statutory.pdf', ['kind' => $kind] + $base) }}" target="_blank"><i class="bi bi-file-earmark-pdf me-1"></i>{{ \App\Services\Reports\StatutoryDeductions::KINDS[$kind] }} report PDF</a>
            <x-word-button :href="route('statutory.pdf', ['kind' => $kind] + $base)" label="Word" />
            <a class="btn wo-btn-excel" href="{{ route('statutory.excel', ['kind' => $kind] + $base) }}"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
          </div>
        @endif
      </div>

      @forelse($data['groups'] as $g)
        <article class="wo-card mb-3">
          <div class="px-3 pt-3 d-flex flex-wrap gap-2 align-items-center">
            <i class="bi bi-file-earmark-text"></i><b>{{ $g['contract']->contract_no }}</b>
            <span class="wo-meta">Client: <b>{{ $g['contract']->client?->name }}</b> · {{ $g['total']['count'] }} staff · {{ \App\Services\Reports\StatutoryDeductions::KINDS[$kind] }} {{ $rs($g['total']['ee']) }}</span>
          </div>
          <div class="wo-body">
          @foreach($g['projects'] as $p)
            <div class="d-flex flex-wrap gap-2 align-items-center mt-2 mb-1"><span class="wo-code">{{ $p['project']->code }}</span><span class="fw-semibold">{{ $p['project']->name }}</span>
              @if($p['project']->incharge)<span class="wo-meta">PI: <b>{{ $p['project']->incharge->name }}</b></span>@endif</div>
            <div class="table-responsive"><table class="table table-sm align-middle wo-table st-table mb-2" style="min-width:{{ $minW }}px">{!! $colgroup !!}
              <thead><tr><th>#</th><th>Emp ID</th><th>Name</th><th>{{ \App\Http\Controllers\StatutoryReportController::idLabel($kind) }}</th><th>Post</th><th class="num">Days</th>
                @foreach($cols as $label)<th class="num">{{ $label }}</th>@endforeach</tr></thead>
              <tbody>
              @foreach($p['rows'] as $n => $row)
                <tr><td>{{ $n + 1 }}</td><td class="mono">{{ $row['employee']->emp_code }}</td><td><a href="{{ route('employees.show', $row['employee']) }}">{{ $row['employee']->name }}</a></td>
                  <td class="mono">@if($row['id']){{ $row['id'] }}@else<span class="badge text-bg-danger">missing</span>@endif</td><td>{{ $row['post'] }}</td>
                  <td class="num">{{ rtrim(rtrim($row['days'], '0'), '.') }}</td>
                  @foreach(array_keys($cols) as $k)<td class="num">{{ $rs($row[$k]) }}</td>@endforeach</tr>
              @endforeach
              </tbody>
              <tfoot><tr class="fw-bold"><td colspan="6" class="text-end">Sub-total {{ $p['project']->code }} ({{ $p['total']['count'] }})</td>@foreach(array_keys($cols) as $k)<td class="num">{{ $rs($p['total'][$k]) }}</td>@endforeach</tr></tfoot>
            </table></div>
          @endforeach
          </div>
        </article>
      @empty
        <div class="wo-empty"><i class="bi bi-inbox fs-3 d-block mb-2"></i>No staff with {{ \App\Services\Reports\StatutoryDeductions::KINDS[$kind] }} deducted in {{ $month->format('F Y') }} for this choice.
          @if(! $data['sheets']) No approved (locked) attendance month yet; choose another month.@endif</div>
      @endforelse
      @if($data['people'])
        <div class="wo-card px-3 py-2"><div class="table-responsive"><table class="table table-sm align-middle wo-table st-table st-grand mb-0" style="min-width:{{ $minW }}px">{!! $colgroup !!}
          <tbody><tr><td colspan="6" class="text-end">Grand total ({{ $data['people'] }} staff)</td>@foreach(array_keys($cols) as $k)<td class="num">{{ $rs($data['total'][$k]) }}</td>@endforeach</tr></tbody>
        </table></div></div>
      @endif
    @endif
  </div>
</x-layouts.app>
