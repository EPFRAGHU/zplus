<x-layouts.app title="Client desk" crumb="Overview / <span class='text-danger'>Client desk</span>" :quiet-title="true">
  @php
    $rs = fn ($v) => inr((float) $v, true);
    $m = $month->format('Y-m');
    $dot = ['done' => ['bi-check-circle-fill', 'text-success', 'Done'], 'wait' => ['bi-hourglass-split', 'text-warning', 'In progress'], 'todo' => ['bi-circle', 'text-secondary', 'Not started']];
    $stepNames = ['order' => '1 · Work order', 'attendance' => '2 · Employees & attendance', 'register' => '3 · Register of wages', 'bills' => '4 · Sub-bills', 'tax' => '5 · Tax invoice & payment'];
    $sheetState = fn ($s) => match ($s?->status) { 'locked' => ['Approved', 'text-bg-success'], 'submitted' => ['Waiting for approval', 'text-bg-warning'], 'draft' => ['Being entered', 'text-bg-primary'], default => ['Not started', 'text-bg-light border'] };
    $billState = fn ($status) => match ($status) { 'paid' => 'text-bg-success', 'submitted' => 'text-bg-info', 'draft' => 'text-bg-primary', default => 'text-bg-secondary' };
  @endphp
  <div class="wo">
    <div class="wo-head">
      <div class="wo-head-icon"><i class="bi bi-person-workspace"></i></div>
      <div class="me-auto"><h1>Client desk{{ $client ? ' – '.$client->name : '' }}</h1>
        <p>Choose a client and a month: its work orders, employees and attendance, register of wages, sub-bills and tax invoice, in the order the work is done. Click any step to open it.</p></div>
    </div>

    <form class="wo-bar" method="get" action="{{ route('client-desk.show') }}">
      <label class="wo-pick"><span>Client:</span>
        <select name="client" class="form-select" style="min-width:280px"><option value="">Choose the client…</option>
          @foreach($clients as $c)<option value="{{ $c->id }}" @selected($client?->id === $c->id)>{{ $c->name }}{{ $c->short_code ? ' ('.$c->short_code.')' : '' }} · {{ $c->agency?->code }} · {{ $c->contracts_count }} WO</option>@endforeach
        </select></label>
      <div class="wo-pick"><span>Month:</span><x-month-picker id="cd-month" :value="$m" /></div>
      <button class="btn wo-btn-primary">Show</button>
    </form>

    @if(! $client)
      <div class="wo-empty"><i class="bi bi-hand-index fs-3 d-block mb-2"></i>Choose a client above to see its work orders, attendance, register of wages and bills for {{ $month->format('F Y') }}.</div>
    @else
      <div class="wo-kpis">
        <div class="wo-kpi k-blue"><i class="bi bi-file-earmark-text"></i><div><div class="l">Work orders (active)</div><div class="v">{{ $totals['orders'] }} <small class="text-muted fs-6">({{ $totals['active'] }})</small></div></div></div>
        <div class="wo-kpi k-violet"><i class="bi bi-people"></i><div><div class="l">Staff on posts</div><div class="v">{{ $totals['staff'] }} <small class="text-muted fs-6">/ {{ $totals['capacity'] }}</small></div></div></div>
        <div class="wo-kpi k-amber"><i class="bi bi-calendar-check"></i><div><div class="l">Attendance approved</div><div class="v">{{ $totals['locked'] }} <small class="text-muted fs-6">/ {{ $totals['projects'] }}</small></div></div></div>
        <div class="wo-kpi k-green"><i class="bi bi-receipt"></i><div><div class="l">Sub-bills made</div><div class="v">{{ $totals['made'] }} <small class="text-muted fs-6">/ {{ $totals['projects'] }}</small></div></div></div>
        <div class="wo-kpi"><i class="bi bi-currency-rupee"></i><div><div class="l">Billed {{ $month->format('M Y') }}</div><div class="v" style="font-size:1.15rem">{{ $rs($totals['billed']) }}</div></div></div>
      </div>

      @if($totals['locked'])
        <div class="d-flex flex-wrap gap-2 mb-3 justify-content-end align-items-center">
          <span class="wo-meta me-1">Register of wages, all work orders of {{ $client->name }}:</span>
          <a class="btn btn-sm wo-btn-pdf" href="{{ route('wage-register.pdf', ['client' => $client->id, 'month' => $m]) }}" target="_blank"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</a>
          <x-word-button :href="route('wage-register.pdf', ['client' => $client->id, 'month' => $m])" label="Word" />
          <a class="btn btn-sm wo-btn-excel" href="{{ route('wage-register.excel', ['client' => $client->id, 'month' => $m]) }}"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
        </div>
      @endif

      @forelse($orders as $o)
        @php($c = $o['contract'])
        <article class="wo-card mb-3">
          <div class="px-3 pt-3 d-flex flex-wrap gap-2 align-items-center">
            <i class="bi bi-file-earmark-text"></i><a class="fw-bold" href="{{ route('contracts.show', $c) }}">{{ $c->contract_no }}</a>
            @if($c->contract_date)<span class="wo-meta">dated {{ $c->contract_date->format('d.m.Y') }}</span>@endif
            <span class="badge {{ $c->status === 'active' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ ucfirst($c->status) }}</span>
            <a class="badge {{ $c->wageRule ? 'text-bg-info' : 'text-bg-light border text-dark' }} text-decoration-none" href="{{ route('contracts.pay-rule', $c) }}"><i class="bi bi-sliders"></i> Pay rules{{ $c->wageRule ? '' : ': not set' }}</a>
            <span class="wo-meta">{{ $c->billing_type === 'daily' ? 'Daily rate' : 'Monthly rate' }} · {{ $o['n'] }} {{ \Illuminate\Support\Str::plural('project', $o['n']) }} · {{ $o['staff'] }}/{{ $o['capacity'] }} staff</span>
          </div>
          {{-- the five steps of the month, in order --}}
          <div class="cd-steps px-3 pt-2">
            @foreach($stepNames as $k => $label)
              @php([$icon, $color, $word] = $dot[$o['steps'][$k]])
              @php($label = $o['direct'] ? (['bills' => '4 · Bill (= tax invoice)', 'tax' => '5 · Payment'][$k] ?? $label) : $label)
              <div class="cd-step cd-{{ $o['steps'][$k] }}"><i class="bi {{ $icon }} {{ $color }}"></i><div><div class="fw-semibold">{{ $label }}</div><div class="small text-muted">{{ $word }}
                @if($k === 'attendance') · {{ $o['locked'] }}/{{ $o['n'] }} approved @elseif($k === 'bills') · {{ $o['made'] }}/{{ $o['n'] }} made @elseif($k === 'tax' && $o['tax']->isNotEmpty()) · {{ $o['tax']->pluck('number')->join(', ') }}@endif</div></div></div>
            @endforeach
          </div>
          <div class="wo-body">
            <div class="table-responsive"><table class="table table-sm align-middle wo-table mb-2 cd-table">
              <thead><tr><th>Project</th><th>Staff</th><th>Attendance {{ $month->format('M Y') }}</th><th>Register of wages</th><th>{{ $o['direct'] ? 'Bill (tax invoice)' : 'Sub-bill' }}</th><th class="num">Amount</th></tr></thead>
              <tbody>
              @foreach($o['projects'] as $r)
                @php($p = $r['project'])
                @php([$sw, $sc] = $sheetState($r['sheet']))
                <tr>
                  <td><span class="wo-code">{{ $p->code }}</span> {{ $p->name }}</td>
                  <td><span @class(['fw-semibold', 'text-success' => $r['staff'] === $r['capacity'] && $r['capacity'], 'text-warning' => $r['staff'] < $r['capacity']])>{{ $r['staff'] }}/{{ $r['capacity'] }}</span>
                    @if($r['staff'] < $r['capacity'])<a class="small ms-1" href="{{ route('contracts.show', $c) }}">fill vacancy</a>@endif</td>
                  <td>@if($r['sheet'])<a class="badge {{ $sc }} text-decoration-none" href="{{ route('attendance.show', $r['sheet']) }}">{{ $sw }}</a>
                    @else<a class="badge {{ $sc }} text-decoration-none text-dark" href="{{ route('attendance.index', ['client' => $client->id, 'contract' => $c->id, 'month' => $m]) }}">{{ $sw }} – start</a>@endif</td>
                  <td>@if($r['sheet']?->status === 'locked')
                      <a class="small" href="{{ route('wage-register.pdf', ['contract' => $c->id, 'project' => $p->id, 'month' => $m]) }}" target="_blank"><i class="bi bi-file-earmark-pdf text-danger"></i> PDF</a>
                      · <a class="small" href="{{ route('wage-register.excel', ['contract' => $c->id, 'project' => $p->id, 'month' => $m]) }}"><i class="bi bi-file-earmark-excel text-success"></i> Excel</a>
                    @else<span class="small text-muted">after attendance is approved</span>@endif
                    @if($r['sheet'] && $c->wageRule)<div><a class="small" href="{{ route('attendance.extras', $r['sheet']) }}"><i class="bi bi-plus-slash-minus"></i> Extras &amp; recovery</a></div>@endif</td>
                  <td>@if($r['bill'])<a class="mono" href="{{ route('invoices.show', $r['bill']) }}">{{ $r['bill']->invoice_no }}</a> <span class="badge {{ $billState($r['bill']->status) }}">{{ \App\Models\Invoice::STATUSES[$r['bill']->status] ?? $r['bill']->status }}</span>
                    @else<span class="small text-muted">{{ $r['sheet']?->status === 'locked' ? 'not made yet' : '—' }}</span>@endif</td>
                  <td class="num">{{ $r['bill'] ? $rs($r['bill']->rounded_total) : '' }}</td>
                </tr>
              @endforeach
              </tbody>
              <tfoot>
                <tr class="fw-bold"><td colspan="3">
                  @if($o['locked'])<a class="btn btn-sm wo-btn-pdf" href="{{ route('wage-register.pdf', ['contract' => $c->id, 'month' => $m]) }}" target="_blank"><i class="bi bi-file-earmark-pdf me-1"></i>Register of wages (work order)</a>@endif
                </td>
                <td colspan="2" class="text-end">@if($o['direct'])Bills of the month (each is the tax invoice):@else Tax invoice:
                  @forelse($o['tax'] as $t)<a class="mono" href="{{ route('tax-invoices.show', $t) }}">{{ $t->number }}</a> <span class="badge {{ $billState($t->status) }}">{{ \App\Models\TaxInvoice::STATUSES[$t->status] ?? $t->status }}</span>@empty<span class="text-muted fw-normal">not made yet</span>@endforelse @endif</td>
                <td class="num">{{ $o['tax']->isNotEmpty() ? $rs($o['tax']->sum('rounded_total')) : $rs($o['billed']) }}</td></tr>
              </tfoot>
            </table></div>
          </div>
        </article>
      @empty
        <div class="wo-empty"><i class="bi bi-inbox fs-3 d-block mb-2"></i>{{ $client->name }} has no work orders yet. <a href="{{ route('contracts.create') }}">Add a work order</a>.</div>
      @endforelse
    @endif
  </div>
</x-layouts.app>
