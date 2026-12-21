<x-layouts.app title="Month-wise payments" crumb="Masters / <a href='{{ route('staff.index') }}'>Employee Management</a> / <span class='text-danger'>Month-wise payments</span>" :quiet-title="true">
  {{-- Month-wise payments of all employees (owner, 7 Dec 2026): the employee page's month table for everyone at once.
       Net = earned − EPF 12% − ESIC 0.75% − TDS 2% (when switched on), as on the salary payout sheet and bank letter. --}}
  @php
    $rs = fn ($paise) => inr($paise / 100, true);
    $people = $rows->pluck('employee.id')->unique()->count();
    $byMonth = $rows->groupBy(fn ($r) => $r['sheet']->month->format('Y-m'));
  @endphp
  <div class="wo">
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-calendar3"></i></div>
    <div class="me-auto"><h1>Month-wise payments – {{ $from->format('M Y') }}{{ $from->ne($to) ? ' to '.$to->format('M Y') : '' }}</h1>
      <p>Every employee's attendance and pay, month by month. Net paid = earned − employee EPF 12% − ESIC 0.75% (when switched on) − TDS 2%, the same figures as the salary payout sheet and bank letter. Pay shows once the month is locked.</p></div>
    <a class="btn wo-btn-blue align-self-start" href="{{ route('staff.index') }}"><i class="bi bi-arrow-left me-1"></i>Employee Management</a>
  </div>
  <div class="wo-kpis">
    <div class="wo-kpi k-blue"><i class="bi bi-people"></i><div><div class="l">Employees</div><div class="v">{{ $people }}</div></div></div>
    <div class="wo-kpi k-violet"><i class="bi bi-calendar-check"></i><div><div class="l">Months · rows</div><div class="v">{{ $byMonth->count() }} <small class="fs-6 fw-normal">· {{ $rows->count() }}</small></div></div></div>
    <div class="wo-kpi k-amber"><i class="bi bi-currency-rupee"></i><div><div class="l">Earned</div><div class="v" style="font-size:1.15rem">{{ $rs($totals['earned']) }}</div></div></div>
    <div class="wo-kpi k-red"><i class="bi bi-dash-circle"></i><div><div class="l">EPF + ESIC + TDS</div><div class="v" style="font-size:1.15rem">{{ $rs($totals['epf'] + $totals['esic'] + $totals['tds']) }}</div></div></div>
    <div class="wo-kpi k-green"><i class="bi bi-bank"></i><div><div class="l">Net paid to bank</div><div class="v" style="font-size:1.15rem">{{ $rs($totals['net']) }}</div></div></div>
  </div>

  <form method="get" class="wo-bar" action="{{ route('staff.payments') }}">
    <div class="wo-search"><i class="bi bi-search"></i><input type="search" name="q" class="form-control" value="{{ $q }}" placeholder="Name, Emp ID or project…" aria-label="Search"></div>
    <div class="wo-pick"><span>From</span><x-month-picker name="from" id="mfrom" :value="$from->format('Y-m')" /></div>
    <div class="wo-pick"><span>To</span><x-month-picker name="to" id="mto" :value="$to->format('Y-m')" /></div>
    <label class="wo-pick"><span>Agency</span><select name="agency" class="form-select" onchange="this.form.contract.value='';this.form.project.value='';this.form.submit()"><option value="">All</option>@foreach($agencies as $a)<option value="{{ $a->id }}" @selected($agency === $a->id)>{{ $a->name }}</option>@endforeach</select></label>
    <label class="wo-pick"><span>Client</span><select name="client" class="form-select" onchange="this.form.contract.value='';this.form.project.value='';this.form.submit()"><option value="">All clients</option>@foreach($clients as $c)<option value="{{ $c->id }}" @selected($client === $c->id)>{{ $c->name }}</option>@endforeach</select></label>
    <label class="wo-pick"><span>Work order</span><select name="contract" class="form-select" onchange="this.form.project.value='';this.form.submit()"><option value="">All</option>@foreach($contracts as $c)<option value="{{ $c->id }}" @selected($filters['contract'] === $c->id)>{{ $c->contract_no }}</option>@endforeach</select></label>
    <label class="wo-pick"><span>Project</span><select name="project" class="form-select" onchange="this.form.submit()"><option value="">All</option>@foreach($projects as $p)<option value="{{ $p->id }}" @selected($filters['project'] === $p->id)>{{ $p->code }}</option>@endforeach</select></label>
    <x-extra-filters :show="['pi', 'post']" />
    <label class="wo-pick"><span>Month</span><select name="state" class="form-select" onchange="this.form.submit()"><option value="">Locked + not locked</option><option value="locked" @selected($state === 'locked')>Locked (paid)</option><option value="open" @selected($state === 'open')>Not locked yet</option></select></label>
    <label class="wo-pick"><span>Salary batch</span><select name="batch" class="form-select" onchange="this.form.submit()"><option value="">All</option>@foreach($batchRefs as $g)<option value="ref:{{ $g['ref'] }}" @selected(str_starts_with((string) $batch, 'ref:') && \App\Services\Payroll\SalaryLock::normRef(substr((string) $batch, 4)) === \App\Services\Payroll\SalaryLock::normRef($g['ref']))>{{ implode(' / ', $g['kinds']) }} batch {{ $g['ref'] }} · {{ implode(', ', $g['months']) }} · {{ $g['payments']->count() }} {{ $g['payments']->count() === 1 ? 'entry' : 'entries' }} · {{ $g['employees'] }} staff</option>@endforeach
      @if(ctype_digit((string) $batch))<option value="{{ $batch }}" selected>Entry #{{ $batch }}</option>@endif</select></label>
    <label class="wo-pick"><span>Paid by</span><select name="channel" class="form-select" onchange="this.form.submit()"><option value="">All</option>@foreach(\App\Services\Payroll\MonthPayments::CHANNELS as $k => $v)<option value="{{ $k }}" @selected($channel === $k)>{{ $v }}</option>@endforeach</select></label>
    <button class="btn wo-btn-primary">Show</button>
  </form>

  <div class="wo-card">
    <div class="table-responsive"><table class="table table-hover align-middle wo-table m-0 mwp-table">
      <thead><tr><th>Emp ID</th><th>Name<div class="em-sub">Mobile</div></th><th>Project<div class="em-sub">Post</div></th><th>Attendance</th><th class="num">Paid days</th><th class="num">Earned</th><th class="num">EPF</th><th class="num">ESIC</th><th class="num">TDS 2%</th><th class="num">Net paid to bank</th><th>Paid to</th><th>Sub-bill</th></tr></thead>
      <tbody>
      @forelse($byMonth as $key => $list)
        @php($mt = \App\Services\Payroll\MonthPayments::totals($list))
        <tr class="mwp-month"><td colspan="5">{{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $key)->format('F Y') }} <span class="fw-normal small">· {{ $list->count() }} {{ \Illuminate\Support\Str::plural('employee', $list->count()) }}</span></td>
          <td class="num">{{ $rs($mt['earned']) }}</td><td class="num">{{ $rs($mt['epf']) }}</td><td class="num">{{ $rs($mt['esic']) }}</td><td class="num">{{ $rs($mt['tds']) }}</td><td class="num">{{ $rs($mt['net']) }}</td><td colspan="2"></td></tr>
        @foreach($list as $r)
          @php($e = $r['employee'])
          @php($p = $r['pay'])
          <tr>
            <td class="mono"><a href="{{ route('staff.index', ['employee' => $e->id]) }}">{{ $e->emp_code }}</a></td>
            <td><a class="fw-semibold" href="{{ route('staff.index', ['employee' => $e->id]) }}">{{ $e->name }}</a><div class="em-sub">{{ $e->mobile ?: '—' }}</div></td>
            <td class="small"><span class="wo-code" title="{{ $r['sheet']->project->name }}">{{ $r['sheet']->project->code }}</span><div class="em-sub">{{ $e->post?->designation }}</div></td>
            <td class="small">@foreach($r['codes'] as $code => $n)<span class="em-code">{{ $code }} {{ $n }}</span>@endforeach <x-status :value="$r['sheet']->status" /></td>
            <td class="num">{{ rtrim(rtrim((string) $r['entry']->paid_days, '0'), '.') }}</td>
            @if($p)
              <td class="num">{{ $rs($p['earned']) }}</td><td class="num">{{ $rs($p['epf']) }}</td><td class="num">{{ $rs($p['esic']) }}</td><td class="num">{{ $rs($p['tds'] ?? 0) }}</td><td class="num fw-bold">{{ $rs($p['net']) }}</td>
              <td class="small"><span class="badge text-bg-light border">{{ \App\Services\Payroll\MonthPayments::CHANNELS[$r['channel']] }}</span>@if(! empty($p['reliever'])) <span class="text-secondary">worked out {{ $rs($p['reliever_net'] ?? 0) }}</span>@endif
                @if(! in_array($r['channel'], ['hand', 'reliever'], true)) {{ $e->bank_name ?? '—' }} <span class="mono">{{ $e->maskedAccount() }}</span>@endif
                @if($r['batch'])<div class="em-sub"><a href="{{ route('staff.payments', request()->except('batch') + ['batch' => $r['batch']->id]) }}" title="{{ $r['batch']->instrument() }}">Batch #{{ $r['batch']->id }} · {{ $r['batch']->paid_on->format('d.m.Y') }}{{ $r['channel'] === 'sbi' && $r['batch']->sbi_reference ? ' · '.$r['batch']->sbi_reference : '' }}{{ $r['channel'] === 'neft' && $r['batch']->neft_reference ? ' · '.$r['batch']->neft_reference : '' }}</a></div>@endif
                @if($showBank) · <a href="{{ route('attendance.bank-letter', $r['sheet']) }}" target="_blank">bank letter</a>@endif</td>
            @else
              <td colspan="6" class="small text-secondary text-center">Month not locked yet</td>
            @endif
            <td class="small">@if($r['bill'])<a class="mono" href="{{ route('invoices.show', $r['bill']->invoice_id) }}">{{ $r['bill']->invoice->invoice_no }}</a><div class="em-sub">{{ inr($r['bill']->amount) }}</div>@else — @endif</td>
          </tr>
        @endforeach
      @empty
        <tr><td colspan="12" class="text-center text-secondary py-4">No attendance for these months and filters.</td></tr>
      @endforelse
      </tbody>
      @if($rows->isNotEmpty())
      <tfoot><tr class="fw-semibold"><td colspan="5">Total (locked months)</td><td class="num">{{ $rs($totals['earned']) }}</td><td class="num">{{ $rs($totals['epf']) }}</td><td class="num">{{ $rs($totals['esic']) }}</td><td class="num">{{ $rs($totals['tds']) }}</td><td class="num">{{ $rs($totals['net']) }}</td><td colspan="2"></td></tr></tfoot>
      @endif
    </table></div>
  </div>
  </div>
</x-layouts.app>
