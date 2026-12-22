<x-layouts.app title="Register of wages" crumb="Payroll / <span class='text-danger'>Register of wages</span>" :quiet-title="true">
  @php
    $rs = fn (int $paise) => inr($paise / 100, true);
    $days = fn ($d) => rtrim(rtrim(number_format((float) $d, 2, '.', ''), '0'), '.');
    $base = array_filter(['month' => $month->format('Y-m'), 'agency' => $canPickAgency ? $agency?->id : null, 'client' => $client?->id, 'contract' => $contract?->id, 'project' => $project?->id]
      + request()->only(['status', 'leave', 'bank', 'use', 'q']), fn ($v) => filled($v));
    $money = ['gross' => 'Gross wages', 'epf' => 'EPF 12%', 'esic' => 'ESIC 0.75%', 'other' => 'Other ded.', 'deductions' => 'Total ded.', 'net' => 'Net paid'];
    // Fixed widths so every work order's table lines up (Name takes the rest); scrolls below the minimum width.
    $minW = 36 + 96 + 200 + 230 + 80 + 70 + 110 * count($money) + 110;
    $colgroup = '<colgroup><col style="width:36px"><col style="width:96px"><col><col style="width:230px"><col style="width:80px"><col style="width:70px">'
      .str_repeat('<col style="width:110px">', count($money)).'<col style="width:110px"></colgroup>';
  @endphp
  <div class="wo">
    <div class="wo-head">
      <div class="wo-head-icon"><i class="bi bi-journal-text"></i></div>
      <div class="me-auto"><h1>Register of wages – {{ $month->format('F Y') }}</h1>
        <p>{{ $agency?->name ?? 'Choose the agency' }} · Form X, Rule 26(1) of the Central Minimum Wages Rules 1950. One page per work order in the PDF. Figures are the salary payout sheet's (same as the bank letter). Only approved (locked) months.</p></div>
    </div>

    @if($data)
    <div class="wo-kpis">
      <div class="wo-kpi k-blue"><i class="bi bi-people"></i><div><div class="l">Employees</div><div class="v">{{ $data['people'] }}</div></div></div>
      <div class="wo-kpi k-violet"><i class="bi bi-calendar-check"></i><div><div class="l">Days worked</div><div class="v">{{ $days($data['total']['days']) }}</div></div></div>
      <div class="wo-kpi k-amber"><i class="bi bi-cash-stack"></i><div><div class="l">Gross wages</div><div class="v" style="font-size:1.15rem">{{ $rs($data['total']['gross']) }}</div></div></div>
      <div class="wo-kpi k-red"><i class="bi bi-dash-circle"></i><div><div class="l">Deductions</div><div class="v" style="font-size:1.15rem">{{ $rs($data['total']['deductions']) }}</div></div></div>
      <div class="wo-kpi k-green"><i class="bi bi-bank"></i><div><div class="l">Net wages paid</div><div class="v" style="font-size:1.15rem">{{ $rs($data['total']['net']) }}</div></div></div>
    </div>
    @endif

    <form class="wo-bar" method="get" action="{{ route('wage-register.show') }}">
      @if($canPickAgency)
        <label class="wo-pick"><span>Agency</span><select name="agency" class="form-select">@foreach($agencies as $a)<option value="{{ $a->id }}" @selected($agency?->id === $a->id)>{{ $a->name }}</option>@endforeach</select></label>
      @endif
      <div class="wo-pick"><span>Month</span><x-month-picker id="wr-month" :value="$month->format('Y-m')" /></div>
      <label class="wo-pick"><span>Work order</span>
        <select name="contract" class="form-select"><option value="">All work orders</option>
          @foreach($contracts as $c)<option value="{{ $c->id }}" @selected($contract?->id === $c->id)>{{ $c->contract_no }} · {{ $c->client?->name }}</option>@endforeach</select></label>
      <label class="wo-pick"><span>Project</span>
        <select name="project" class="form-select" @disabled(! $contract)><option value="">All projects</option>
          @foreach($projects as $p)<option value="{{ $p->id }}" @selected($project?->id === $p->id)>{{ $p->code }} – {{ $p->name }}</option>@endforeach</select></label>
      @include('partials.people-filters', ['agencyId' => $agency?->id])
      <button class="btn wo-btn-primary">Show</button>
      @if($contract || collect(['status', 'leave', 'client', 'bank', 'use', 'q'])->contains(fn ($k) => filled(request($k))))<a class="btn btn-link px-1" href="{{ route('wage-register.show', array_filter(['month' => $month->format('Y-m'), 'agency' => $canPickAgency ? $agency?->id : null])) }}">Clear</a>@endif
    </form>

    @if($data)
      @if($data['people'])
        <div class="d-flex flex-wrap gap-2 mb-3 justify-content-end">
          <a class="btn wo-btn-pdf" href="{{ route('wage-register.pdf', $base) }}" target="_blank"><i class="bi bi-file-earmark-pdf me-1"></i>Register of wages PDF</a>
          <x-word-button :href="route('wage-register.pdf', $base)" label="Word" />
          <a class="btn wo-btn-excel" href="{{ route('wage-register.excel', $base) }}"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
          {{-- Wage slips (Form VIII-C), once the salary is marked paid on the Bank Letter page (owner, 14 Dec 2026). --}}
          <a class="btn wo-btn-pdf" href="{{ route('wage-register.slips', $base) }}" target="_blank" title="{{ \App\Services\Payroll\SalaryLock::isPaid($agency->id, $month) ? 'With the date paid and references of the projects marked paid' : 'Salary not yet marked paid: slips dated today' }}"><i class="bi bi-file-earmark-person me-1"></i>Wage slips PDF</a>
        </div>
      @endif

      @forelse($data['groups'] as $g)
        <article class="wo-card mb-3">
          <div class="px-3 pt-3 d-flex flex-wrap gap-2 align-items-center">
            <i class="bi bi-file-earmark-text"></i><b>{{ $g['contract']->contract_no }}</b>
            <span class="wo-meta">Client: <b>{{ $g['contract']->client?->name }}</b> · {{ $g['total']['count'] }} {{ \Illuminate\Support\Str::plural('employee', $g['total']['count']) }} · net {{ $rs($g['total']['net']) }}</span>
          </div>
          <div class="wo-body">
          @foreach($g['projects'] as $p)
            <div class="d-flex flex-wrap gap-2 align-items-center mt-2 mb-1"><span class="wo-code">{{ $p['project']->code }}</span><span class="fw-semibold">{{ $p['project']->name }}</span></div>
            <div class="table-responsive"><table class="table table-sm align-middle wo-table st-table wr-table mb-2" style="min-width:{{ $minW }}px">{!! $colgroup !!}
              <thead><tr><th>#</th><th>Emp ID</th><th>Name</th><th>Designation</th><th class="num">Rate (₹)</th><th class="num">Days</th>
                @foreach($money as $label)<th class="num">{{ $label }}</th>@endforeach<th>A/c no.</th></tr></thead>
              <tbody>
              @foreach($p['rows'] as $n => $row)
                <tr><td>{{ $n + 1 }}</td><td class="mono">{{ $row['employee']->emp_code }}</td><td><a href="{{ route('employees.show', $row['employee']) }}">{{ $row['employee']->name }}</a>
                  <a class="ms-1 text-danger" href="{{ route('wage-register.slips', ['agency' => $agency->id, 'month' => $month->format('Y-m'), 'employee' => $row['employee']->id]) }}" target="_blank" title="Wage slip of {{ $row['employee']->name }} (PDF)"><i class="bi bi-file-earmark-person"></i></a></td>
                  <td>{{ $row['post'] }}</td><td class="num">{{ number_format((float) $row['rate'], 2) }}</td><td class="num">{{ $days($row['days']) }}</td>
                  @foreach(array_keys($money) as $k)<td class="num">{{ $rs($row[$k]) }}</td>@endforeach
                  <td class="mono">{{ $row['employee']->maskedAccount() }}</td></tr>
              @endforeach
              </tbody>
              <tfoot><tr class="fw-bold"><td colspan="5" class="text-end">Sub-total {{ $p['project']->code }} ({{ $p['total']['count'] }})</td><td class="num">{{ $days($p['total']['days']) }}</td>
                @foreach(array_keys($money) as $k)<td class="num">{{ $rs($p['total'][$k]) }}</td>@endforeach<td></td></tr></tfoot>
            </table></div>
          @endforeach
          </div>
        </article>
      @empty
        <div class="wo-empty"><i class="bi bi-inbox fs-3 d-block mb-2"></i>No approved (locked) attendance in {{ $month->format('F Y') }} for this choice; choose another month.</div>
      @endforelse
    @endif
  </div>
</x-layouts.app>
