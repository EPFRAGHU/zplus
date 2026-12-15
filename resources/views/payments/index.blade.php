<x-layouts.app title="Payments received" crumb="Billing / <span class='text-danger'>Payments received</span>" :quiet-title="true">
  @php
    $money = fn ($v) => inr((float) $v, true);
    $q = fn (array $extra = []) => array_filter(array_merge(['tab' => $tab, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'contract' => $contract?->id, 'client' => $client?->id, 'month' => $month, 'pending' => request('pending') ? 1 : null, 'status' => $tab === 'receipts' ? $status : null], $extra));
    $box = fn (array $go) => route('payments.index', array_filter(array_merge(['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'contract' => $contract?->id, 'client' => $client?->id, 'month' => $month], $go)));
    $on = fn (string $t, ?string $st = null) => $tab === $t && $status === $st ? ' active' : '';
    $gstTds = (float) $kpi['tds_cgst'] + (float) $kpi['tds_sgst'] + (float) $kpi['tds_igst'];
    // The figure boxes follow the choice below (owner, 10 Dec 2026: "received 0" on Paid / pending = nothing yet received for that month's bills).
    $scope = collect([$month ? 'for '.\Carbon\CarbonImmutable::parse($month.'-01')->format('M Y').' bills' : null, $client ? $client->name : null, $contract ? $contract->contract_no : null])->filter()->implode(' · ');
  @endphp
  <div class="wo">
    <div class="wo-head">
      <div class="wo-head-icon"><i class="bi bi-cash-coin"></i></div>
      <div class="me-auto"><h1>Payments received</h1>
        <p>Money received from the client for the sub-bills: UTR / cheque, dates, the client's TDS (2%) and GST TDS (1% CGST + 1% SGST) and the net credited. Approved by a Super Admin; a sub-bill paid in full turns Paid.</p></div>
      <div class="wo-actions d-flex gap-2 flex-wrap">
        <a class="btn wo-btn-primary" href="{{ route('payments.create', array_filter(['contract' => $contract?->id])) }}"><i class="bi bi-plus-lg me-1"></i>Enter payment received</a>
      </div>
    </div>
    @error('receipt')<div class="alert alert-danger small">{{ $message }}</div>@enderror

    @if($scope)<div class="small text-secondary mb-1"><i class="bi bi-funnel me-1"></i>Figures below are only <b>{{ $scope }}</b>. <a href="{{ route('payments.index', ['tab' => $tab, 'month' => 'all']) }}">Show all months and work orders</a></div>@endif
    <div class="wo-kpis">
      {{-- Figure boxes open the matching list (owner, 4 Dec 2026). --}}
      <a class="wo-kpi k-green kpi-link{{ $on('receipts', 'approved') }}" href="{{ $box(['tab' => 'receipts', 'status' => 'approved']) }}" title="Show the approved payments"><i class="bi bi-bank"></i><div><div class="l">Received (approved)</div><div class="v" style="font-size:1.2rem">{{ $money($kpi['received']) }}</div></div></a>
      <a class="wo-kpi k-blue kpi-link{{ $on('tds') }}" href="{{ $box(['tab' => 'tds']) }}" title="Show the TDS deducted, bill by bill"><i class="bi bi-percent"></i><div><div class="l">TDS (income tax)</div><div class="v" style="font-size:1.2rem">{{ $money($kpi['tds_it']) }}</div></div></a>
      <a class="wo-kpi k-violet kpi-link{{ $on('tds') }}" href="{{ $box(['tab' => 'tds']) }}" title="Show the GST TDS deducted, bill by bill"><i class="bi bi-receipt-cutoff"></i><div><div class="l">GST TDS</div><div class="v" style="font-size:1.2rem">{{ $money($gstTds) }}</div></div></a>
      <a class="wo-kpi k-red kpi-link{{ $on('outstanding') }}" href="{{ $box(['tab' => 'outstanding']) }}" title="Show the sub-bills not yet paid in full"><i class="bi bi-hourglass-split"></i><div><div class="l">Outstanding now</div><div class="v" style="font-size:1.2rem">{{ $money($outstanding['total']['due']) }}</div></div></a>
      <a class="wo-kpi k-amber kpi-link{{ $on('receipts', 'pending') }}" href="{{ $box(['tab' => 'receipts', 'status' => 'pending']) }}" title="Show the payments waiting for approval"><i class="bi bi-person-check"></i><div><div class="l">Waiting for approval</div><div class="v">{{ $kpi['waiting'] }}</div></div></a>
    </div>

    <form class="wo-bar" method="get" action="{{ route('payments.index') }}">
      <input type="hidden" name="tab" value="{{ $tab }}">
      @if($tab === 'receipts' && $status)<input type="hidden" name="status" value="{{ $status }}">@endif
      <nav class="wo-tabs" aria-label="Payments">
        @foreach($tabs as $k => $label)
          <a href="{{ route('payments.index', $q(['tab' => $k, 'status' => null])) }}" @class(['on' => $tab === $k])>{{ $label }}@if($k === 'outstanding') ({{ $outstanding['rows']->count() }})@elseif($k === 'receipts') ({{ $allReceipts->count() }})@endif</a>
        @endforeach
      </nav>
      @if(! in_array($tab, ['outstanding', 'month', 'workorder', 'clients'], true))
        <label class="wo-pick"><span>From:</span><input type="date" class="form-control" name="from" value="{{ $from->format('Y-m-d') }}"></label>
        <label class="wo-pick"><span>To:</span><input type="date" class="form-control" name="to" value="{{ $to->format('Y-m-d') }}"></label>
      @endif
      @if($tab !== 'tds')
        <label class="wo-pick"><span>Client:</span>
          <select name="client" class="form-select"><option value="">All clients</option>
            @foreach($clients as $c)<option value="{{ $c->id }}" @selected($client?->id === $c->id)>{{ $c->name }}</option>@endforeach</select></label>
        <label class="wo-pick"><span>Bill month:</span>
          <select name="month" class="form-select"><option value="">All months</option>
            @foreach($months as $mm)<option value="{{ $mm }}" @selected($month === $mm)>{{ \Carbon\CarbonImmutable::parse($mm.'-01')->format('M Y') }}</option>@endforeach</select></label>
      @endif
      <label class="wo-pick"><span>Work order:</span>
        <select name="contract" class="form-select"><option value="">All</option>
          @foreach($contracts as $c)<option value="{{ $c->id }}" @selected($contract?->id === $c->id)>{{ $c->contract_no }}</option>@endforeach</select></label>
      @if($tab === 'tds')<label class="form-check ms-1"><input class="form-check-input" type="checkbox" name="pending" value="1" @checked(request('pending'))> <span class="form-check-label small">Only not yet seen / accepted</span></label>@endif
      <button class="btn wo-btn-primary">Show</button>
      <span class="ms-auto d-flex gap-2">
        <a class="btn wo-btn-excel" href="{{ route('payments.export', ['tab' => $tab, 'format' => 'xlsx'] + $q()) }}"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
        <a class="btn wo-btn-pdf" href="{{ route('payments.export', ['tab' => $tab, 'format' => 'pdf'] + $q()) }}" target="_blank"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</a> <x-word-button :href="route('payments.export', ['tab' => $tab, 'format' => 'pdf'] + $q())" label="Word" />
      </span>
    </form>
    <p class="small text-secondary mb-2">
      @if($tab === 'clients') Every client{{ $month ? ', bills of '.\Carbon\CarbonImmutable::parse($month.'-01')->format('F Y') : ' (all months)' }}: how many work orders and sub-bills were sent, what was billed (due), received in the bank, deducted by the client (TDS, GST TDS, other) and is still pending. Only approved payments count; open a client to see its work orders and sub-bills.
      @elseif($tab === 'workorder') Every sub-bill sent to the client{{ $month ? ' for '.\Carbon\CarbonImmutable::parse($month.'-01')->format('F Y') : ' (all months)' }}{{ $client ? ' – '.$client->name : '' }}{{ $contract ? ' – work order '.$contract->contract_no : '' }}, work order by work order, with each payment against it, the deductions, what is received and what is still due. Only approved payments count as received; payments waiting for approval are shown in amber.
      @elseif($tab === 'month') Every sub-bill sent to the client{{ $month ? ' for '.\Carbon\CarbonImmutable::parse($month.'-01')->format('F Y') : ' (all months)' }}{{ $client ? ' – '.$client->name : '' }}, client by client: paid, part paid, entered and waiting for approval, or pending. Only approved payments count as received.
      @elseif($tab === 'outstanding') Sub-bills submitted to the client and not yet paid in full, as on today (by bill date).
      @elseif($tab === 'receipts' && $status === 'pending') <b>Payments waiting for approval</b> (any credit date). <a href="{{ route('payments.index', $q(['status' => null])) }}">Show all payments</a>
      @else @if($tab === 'receipts' && $status === 'approved')<b>Approved payments only.</b> <a href="{{ route('payments.index', $q(['status' => null])) }}">Show all payments</a> · @endif Credited {{ $from->format('d M Y') }} – {{ $to->format('d M Y') }} (default: this financial year). Totals count approved payments only. @endif
    </p>

    @if($tab === 'clients')
      {{-- Client-wise dashboard (owner, 15 Dec 2026): due, received and pending per client, from the same figures as Work order-wise. --}}
      @php($cw = $byClient)
      @php($t = $cw['total'])
      <div class="pc-kpis mb-3">
        <div class="pc-kpi"><div class="l">{{ $cw['level'] === 'clients' ? 'Clients' : ($cw['level'] === 'workorders' ? 'Work orders' : 'Sub-bills') }}</div>
          <div class="v">{{ $cw['level'] === 'clients' ? $cw['clients']->count() : ($cw['level'] === 'workorders' ? $t['work_orders'] : $t['sub_bills']) }}</div>
          <div class="s">{{ $cw['level'] === 'clients' ? $t['work_orders'].' work orders · '.$t['sub_bills'].' sub-bills' : ($cw['level'] === 'workorders' ? $t['sub_bills'].' sub-bills of '.$cw['client']?->name : 'of work order '.$cw['contract']?->contract_no) }}</div></div>
        <div class="pc-kpi"><div class="l">Billed (due)</div><div class="v">{{ $money($t['billed']) }}</div><div class="s">bills sent to the clients</div></div>
        <div class="pc-kpi pc-green"><div class="l">Received</div><div class="v">{{ $money($t['received']) }}</div><div class="s">+ {{ $money($t['deducted']) }} TDS / GST TDS / other</div></div>
        <div class="pc-kpi pc-red"><div class="l">Pending</div><div class="v">{{ $money($t['due']) }}</div><div class="s">{{ $t['open'] }} sub-bills not paid @if((float) $t['waiting'] > 0)· {{ $money($t['waiting']) }} waiting for approval @endif</div></div>
        <div class="pc-kpi"><div class="l">Settled</div><div class="v">{{ rtrim(rtrim(number_format($t['percent'], 1), '0'), '.') }}%</div>
          <div class="pc-bar"><span style="width:{{ min(100, $t['percent']) }}%"></span></div></div>
      </div>
      @php($lvl = $cw['level'])
      @php($drill = fn (array $extra) => route('payments.index', array_filter(['tab' => 'clients', 'month' => $month] + $extra)))
      @php($pct = fn ($v) => rtrim(rtrim(number_format($v, 1), '0'), '.'))
      @if($lvl !== 'clients')
        {{-- Where we are, each step a link back up (owner, 15 Dec 2026). --}}
        <div class="pc-path mb-2">
          <a href="{{ $drill([]) }}"><i class="bi bi-people me-1"></i>All clients</a>
          <i class="bi bi-chevron-right"></i>
          @if($lvl === 'workorders')<b>{{ $cw['client']?->name }}</b>
          @else<a href="{{ $drill(['client' => $cw['client']?->id]) }}">{{ $cw['client']?->name }}</a> <i class="bi bi-chevron-right"></i> <b>Work order {{ $cw['contract']?->contract_no }}</b>@endif
        </div>
      @endif
      <div class="wo-card"><div class="table-responsive"><table class="table align-middle wo-table m-0 bills-table pc-table">
        <thead><tr>
          @if($lvl === 'clients')<th>Client</th><th class="text-center">Work orders</th><th class="text-center">Sub-bills</th>
          @elseif($lvl === 'workorders')<th>Work order</th><th>Projects</th><th class="text-center">Sub-bills</th>
          @else<th>Sub-bill</th><th>Project</th><th class="text-center">Month</th>@endif
          <th class="num">Billed (due)</th><th class="num">Received</th><th class="num">TDS + GST TDS + other</th><th class="num">Pending</th>
          <th style="min-width:160px">Settled</th><th class="text-center">{{ $lvl === 'subbills' ? 'Status' : 'Paid / not paid' }}</th><th></th></tr></thead>
        <tbody>
        @forelse($cw['items'] as $c)
          @php($open = match ($lvl) { 'clients' => $drill(['client' => $c['client']?->id]), 'workorders' => $drill(['client' => $cw['client']?->id, 'contract' => $c['contract']?->id]), default => route('invoices.show', $c['bill']) })
          <tr>
            @if($lvl === 'clients')
              <td><a class="fw-semibold text-decoration-none" href="{{ $open }}">{{ $c['client']?->name ?? '—' }}</a>
                @if($c['oldest'])<div class="small text-secondary">oldest unpaid bill {{ \Carbon\CarbonImmutable::parse($c['oldest'])->format('d M Y') }}</div>@endif</td>
              <td class="text-center">{{ $c['work_orders'] }}</td><td class="text-center">{{ $c['sub_bills'] }}</td>
            @elseif($lvl === 'workorders')
              <td><a class="fw-semibold text-decoration-none mono" href="{{ $open }}">{{ $c['contract']?->contract_no }}</a>
                @if($c['oldest'])<div class="small text-secondary">oldest unpaid bill {{ \Carbon\CarbonImmutable::parse($c['oldest'])->format('d M Y') }}</div>@endif</td>
              <td class="small">@foreach($c['projects'] as $code)<span class="wo-code me-1">{{ $code }}</span>@endforeach</td>
              <td class="text-center">{{ $c['sub_bills'] }}</td>
            @else
              <td><a class="fw-semibold text-decoration-none mono" href="{{ $open }}">{{ $c['bill']->invoice_no }}</a>
                @if($c['bill']->invoice_date)<div class="small text-secondary">dated {{ $c['bill']->invoice_date->format('d M Y') }}</div>@endif</td>
              <td class="small"><span class="wo-code">{{ $c['bill']->project?->code }}</span></td>
              <td class="text-center">{{ $c['bill']->month->format('M Y') }}</td>
            @endif
            <td class="num">{{ $money($c['billed']) }}</td>
            <td class="num fw-semibold text-success">{{ $money($c['received']) }}</td>
            <td class="num" title="TDS {{ $money($c['tds']) }} · GST TDS {{ $money($c['gst_tds']) }} · other {{ $money($c['other']) }}">{{ $money($c['deducted']) }}</td>
            <td class="num fw-semibold {{ (float) $c['due'] > 0 ? 'text-danger' : '' }}">{{ (float) $c['due'] > 0 ? $money($c['due']) : '–' }}
              @if((float) $c['waiting'] > 0)<div class="small text-warning-emphasis fw-normal">{{ $money($c['waiting']) }} waiting</div>@endif</td>
            <td><div class="pc-bar"><span style="width:{{ min(100, $c['percent']) }}%"></span></div><div class="small text-secondary">{{ $pct($c['percent']) }}%</div></td>
            <td class="text-center">
              @if($lvl === 'subbills')
                <span class="badge {{ ['paid' => 'text-bg-success', 'part' => 'text-bg-warning', 'waiting' => 'text-bg-info', 'pending' => 'text-bg-danger'][$c['state']] }}">{{ \App\Services\Payments\PaymentReports::STATES[$c['state']] }}</span>
              @else
                <span class="badge text-bg-success">{{ $c['paid'] }}</span> <span class="badge {{ $c['open'] ? 'text-bg-danger' : 'text-bg-light border' }}">{{ $c['open'] }}</span>
              @endif
            </td>
            <td class="text-end text-nowrap">
              @if($lvl === 'subbills' && $c['state'] !== 'paid' && $c['state'] !== 'waiting')
                <a class="btn btn-sm wo-btn-line py-0" href="{{ route('payments.create', ['contract' => $c['bill']->gem_contract_id, 'bills' => [$c['bill']->id]]) }}">Enter payment</a>
              @else
                <a class="btn btn-sm wo-btn-blue py-0" href="{{ $open }}">Open</a>
              @endif
            </td>
          </tr>
        @empty
          <tr><td colspan="10" class="text-center text-secondary py-4">No bills sent to clients{{ $month ? ' for this month' : '' }} yet.</td></tr>
        @endforelse
        </tbody>
        @if($cw['items']->count() > 1)
          <tfoot><tr class="bills-grand"><td>Total · {{ $cw['items']->count() }} {{ ['clients' => 'clients', 'workorders' => 'work orders', 'subbills' => 'sub-bills'][$lvl] }}</td>
            <td class="text-center">{{ $lvl === 'clients' ? $t['work_orders'] : '' }}</td><td class="text-center">{{ $lvl !== 'subbills' ? $t['sub_bills'] : '' }}</td>
            <td class="num">{{ $money($t['billed']) }}</td><td class="num">{{ $money($t['received']) }}</td><td class="num">{{ $money($t['deducted']) }}</td><td class="num">{{ $money($t['due']) }}</td>
            <td>{{ $pct($t['percent']) }}%</td><td class="text-center">{{ $t['paid'] }} / {{ $t['open'] }}</td><td></td></tr></tfoot>
        @endif
      </table></div></div>

    @elseif($tab === 'workorder') Every sub-bill sent to the client{{ $month ? ' for '.\Carbon\CarbonImmutable::parse($month.'-01')->format('F Y') : ' (all months)' }}{{ $client ? ' – '.$client->name : '' }}{{ $contract ? ' – work order '.$contract->contract_no : '' }}, work order by work order, with each payment against it, the deductions, what is received and what is still due. Only approved payments count as received; payments waiting for approval are shown in amber.
      @elseif($tab === 'month') Every sub-bill sent to the client{{ $month ? ' for '.\Carbon\CarbonImmutable::parse($month.'-01')->format('F Y') : ' (all months)' }}{{ $client ? ' – '.$client->name : '' }}, client by client: paid, part paid, entered and waiting for approval, or pending. Only approved payments count as received.
      @elseif($tab === 'outstanding') Sub-bills submitted to the client and not yet paid in full, as on today (by bill date).
      @elseif($tab === 'receipts' && $status === 'pending') <b>Payments waiting for approval</b> (any credit date). <a href="{{ route('payments.index', $q(['status' => null])) }}">Show all payments</a>
      @else @if($tab === 'receipts' && $status === 'approved')<b>Approved payments only.</b> <a href="{{ route('payments.index', $q(['status' => null])) }}">Show all payments</a> · @endif Credited {{ $from->format('d M Y') }} – {{ $to->format('d M Y') }} (default: this financial year). Totals count approved payments only. @endif
    </p>

    @if($tab === 'clients')
      {{-- Client-wise dashboard (owner, 15 Dec 2026): due, received and pending per client, from the same figures as Work order-wise. --}}
      @php($cw = $byClient)
      @php($t = $cw['total'])
      <div class="pc-kpis mb-3">
        <div class="pc-kpi"><div class="l">{{ $cw['level'] === 'clients' ? 'Clients' : ($cw['level'] === 'workorders' ? 'Work orders' : 'Sub-bills') }}</div>
          <div class="v">{{ $cw['level'] === 'clients' ? $cw['clients']->count() : ($cw['level'] === 'workorders' ? $t['work_orders'] : $t['sub_bills']) }}</div>
          <div class="s">{{ $cw['level'] === 'clients' ? $t['work_orders'].' work orders · '.$t['sub_bills'].' sub-bills' : ($cw['level'] === 'workorders' ? $t['sub_bills'].' sub-bills of '.$cw['client']?->name : 'of work order '.$cw['contract']?->contract_no) }}</div></div>
        <div class="pc-kpi"><div class="l">Billed (due)</div><div class="v">{{ $money($t['billed']) }}</div><div class="s">bills sent to the clients</div></div>
        <div class="pc-kpi pc-green"><div class="l">Received</div><div class="v">{{ $money($t['received']) }}</div><div class="s">+ {{ $money($t['deducted']) }} TDS / GST TDS / other</div></div>
        <div class="pc-kpi pc-red"><div class="l">Pending</div><div class="v">{{ $money($t['due']) }}</div><div class="s">{{ $t['open'] }} sub-bills not paid @if((float) $t['waiting'] > 0)· {{ $money($t['waiting']) }} waiting for approval @endif</div></div>
        <div class="pc-kpi"><div class="l">Settled</div><div class="v">{{ rtrim(rtrim(number_format($t['percent'], 1), '0'), '.') }}%</div>
          <div class="pc-bar"><span style="width:{{ min(100, $t['percent']) }}%"></span></div></div>
      </div>
      <div class="wo-card"><div class="table-responsive"><table class="table align-middle wo-table m-0 bills-table pc-table">
        <thead><tr><th>Client</th><th class="text-center">Work orders</th><th class="text-center">Sub-bills</th><th class="num">Billed (due)</th><th class="num">Received</th>
          <th class="num">TDS + GST TDS + other</th><th class="num">Pending</th><th style="min-width:160px">Settled</th><th class="text-center">Paid / not paid</th><th></th></tr></thead>
        <tbody>
        @forelse($cw['clients'] as $c)
          @php($open = route('payments.index', array_filter(['tab' => 'workorder', 'client' => $c['client']?->id, 'month' => $month])))
          <tr>
            <td><a class="fw-semibold text-decoration-none" href="{{ $open }}">{{ $c['client']?->name ?? '—' }}</a>
              @if($c['oldest'])<div class="small text-secondary">oldest unpaid bill {{ \Carbon\CarbonImmutable::parse($c['oldest'])->format('d M Y') }}</div>@endif</td>
            <td class="text-center">{{ $c['work_orders'] }}</td><td class="text-center">{{ $c['sub_bills'] }}</td>
            <td class="num">{{ $money($c['billed']) }}</td>
            <td class="num fw-semibold text-success">{{ $money($c['received']) }}</td>
            <td class="num" title="TDS {{ $money($c['tds']) }} · GST TDS {{ $money($c['gst_tds']) }} · other {{ $money($c['other']) }}">{{ $money($c['deducted']) }}</td>
            <td class="num fw-semibold {{ (float) $c['due'] > 0 ? 'text-danger' : '' }}">{{ (float) $c['due'] > 0 ? $money($c['due']) : '–' }}
              @if((float) $c['waiting'] > 0)<div class="small text-warning-emphasis fw-normal">{{ $money($c['waiting']) }} waiting</div>@endif</td>
            <td><div class="pc-bar"><span style="width:{{ min(100, $c['percent']) }}%"></span></div><div class="small text-secondary">{{ rtrim(rtrim(number_format($c['percent'], 1), '0'), '.') }}%</div></td>
            <td class="text-center"><span class="badge text-bg-success">{{ $c['paid'] }}</span> <span class="badge {{ $c['open'] ? 'text-bg-danger' : 'text-bg-light border' }}">{{ $c['open'] }}</span></td>
            <td class="text-end"><a class="btn btn-sm wo-btn-blue py-0" href="{{ $open }}">Open</a></td>
          </tr>
        @empty
          <tr><td colspan="10" class="text-center text-secondary py-4">No bills sent to clients{{ $month ? ' for this month' : '' }} yet.</td></tr>
        @endforelse
        </tbody>
        @if($cw['clients']->count() > 1)
          <tfoot><tr class="bills-grand"><td>Total · {{ $cw['clients']->count() }} clients</td><td class="text-center">{{ $t['work_orders'] }}</td><td class="text-center">{{ $t['sub_bills'] }}</td>
            <td class="num">{{ $money($t['billed']) }}</td><td class="num">{{ $money($t['received']) }}</td><td class="num">{{ $money($t['deducted']) }}</td><td class="num">{{ $money($t['due']) }}</td>
            <td>{{ rtrim(rtrim(number_format($t['percent'], 1), '0'), '.') }}%</td><td class="text-center">{{ $t['paid'] }} / {{ $t['open'] }}</td><td></td></tr></tfoot>
        @endif
      </table></div></div>

    @elseif($tab === 'workorder')
      @php($wo = $byWorkOrder)
      @php($stateCls = ['paid' => 'text-bg-success', 'part' => 'text-bg-warning', 'waiting' => 'text-bg-info', 'pending' => 'text-bg-danger'])
      <div class="d-flex flex-wrap gap-2 mb-2">
        <span class="badge rounded-pill text-bg-light border fs-6 fw-normal">Billed: <b>{{ $money($wo['total']['billed']) }}</b></span>
        <span class="badge rounded-pill text-bg-light border fs-6 fw-normal">Received: <b class="text-success">{{ $money($wo['total']['received']) }}</b></span>
        <span class="badge rounded-pill text-bg-light border fs-6 fw-normal">TDS + GST TDS + other: <b>{{ $money((float) $wo['total']['tds'] + (float) $wo['total']['gst_tds'] + (float) $wo['total']['other']) }}</b></span>
        <span class="badge rounded-pill text-bg-light border fs-6 fw-normal">Still due: <b class="text-danger">{{ $money($wo['total']['due']) }}</b></span>
        @foreach(\App\Services\Payments\PaymentReports::STATES as $k => $label)
          <span class="badge rounded-pill {{ $stateCls[$k] }} fs-6 fw-normal">{{ $label }}: {{ $wo['counts'][$k] }}</span>
        @endforeach
      </div>
      <div class="wo-card"><div class="table-responsive"><table class="table align-middle wo-table m-0 bills-table pw-table">
        <thead><tr><th>Sub-bill no.</th><th>Project / PI</th><th>Month</th><th class="num">Bill amount</th><th class="num">TDS</th><th class="num">GST TDS</th><th class="num">Other</th><th class="num">Received</th><th class="num">Still due</th><th>Status</th><th>Payments (credit date · UTR / cheque · amount)</th></tr></thead>
        @forelse($wo['groups'] as $g)
          <tbody>
          <tr class="wo-group pw-group"><td colspan="11">
            <div class="d-flex flex-wrap align-items-center gap-2">
              <i class="bi bi-file-earmark-text"></i> Work order 
              <a class="mono fw-bold text-decoration-none" href="{{ route('contracts.show', $g['contract']) }}">{{ $g['contract']?->contract_no }}</a>
              <span class="small text-secondary">{{ $g['contract']?->client?->name }} · {{ $g['rows']->count() }} sub-bills · billed {{ $money($g['total']['billed']) }} · {{ $g['paid'] }} paid · {{ $g['open'] }} not paid</span>
              @if((float) $g['total']['due'] > 0)<span class="small">due <b class="text-danger">{{ $money($g['total']['due']) }}</b></span>
                <a class="btn btn-sm wo-btn-line py-0 ms-auto" href="{{ route('payments.create', ['contract' => $g['contract']->id, 'bills' => $g['rows']->filter(fn ($r) => ! in_array($r['state'], ['paid', 'waiting'], true))->map(fn ($r) => $r['bill']->id)->values()->all()]) }}"><i class="bi bi-plus-lg me-1"></i>Enter payment</a>
              @else<span class="badge text-bg-success ms-auto">All paid</span>@endif
            </div>
          </td></tr>
          @foreach($g['rows'] as $r)
            @php($b = $r['bill'])
            <tr>
              <td><a class="mono fw-semibold text-decoration-none" href="{{ route('invoices.show', $b) }}">{{ $b->invoice_no }}</a>
                @if($b->taxInvoice)<div class="small text-secondary">in <a class="text-decoration-none" href="{{ route('tax-invoices.show', $b->taxInvoice) }}">{{ $b->taxInvoice->number }}</a></div>@endif</td>
              <td><span class="wo-code">{{ $b->project?->code }}</span>@if($b->project?->incharge)<div class="small text-secondary">PI: {{ $b->project->incharge->name }}</div>@endif</td>
              <td>{{ $b->month->format('M Y') }}@if($b->invoice_date)<div class="small text-secondary">{{ $b->invoice_date->format('d M Y') }}</div>@endif</td>
              <td class="num">{{ $money($r['billed']) }}</td><td class="num">{{ $money($r['tds']) }}</td><td class="num">{{ $money($r['gst_tds']) }}</td><td class="num">{{ $money($r['other']) }}</td>
              <td class="num fw-semibold text-success">{{ $money($r['received']) }}</td>
              <td class="num fw-semibold">{{ (float) $r['due'] > 0 ? $money($r['due']) : '–' }}</td>
              <td><span class="badge {{ $stateCls[$r['state']] }}">{{ \App\Services\Payments\PaymentReports::STATES[$r['state']] }}</span></td>
              <td class="small">
                @forelse($r['payments'] as $p)
                  <a href="{{ route('payments.show', $p['id']) }}" @class(['d-block text-decoration-none', 'text-warning-emphasis' => ! $p['approved']]) title="{{ $p['approved'] ? 'Approved' : 'Waiting for approval' }}">{{ $p['date']?->format('d M Y') }} · <span class="mono">{{ $p['ref'] }}</span> · {{ $money($p['received']) }}@if(! $p['approved']) (waiting)@endif</a>
                @empty
                  @if($r['state'] !== 'paid')<a class="btn btn-sm wo-btn-line py-0" href="{{ route('payments.create', ['contract' => $b->gem_contract_id, 'bills' => [$b->id]]) }}">Enter payment</a>@else<span class="text-secondary">Marked paid</span>@endif
                @endforelse
              </td>
            </tr>
          @endforeach
          <tr class="pw-sub"><td colspan="3">Total {{ $g['contract']?->contract_no }} · {{ $g['rows']->count() }} sub-bills</td>
            <td class="num">{{ $money($g['total']['billed']) }}</td><td class="num">{{ $money($g['total']['tds']) }}</td><td class="num">{{ $money($g['total']['gst_tds']) }}</td><td class="num">{{ $money($g['total']['other']) }}</td>
            <td class="num">{{ $money($g['total']['received']) }}</td><td class="num">{{ $money($g['total']['due']) }}</td><td colspan="2"></td></tr>
          </tbody>
        @empty
          <tbody><tr><td colspan="11" class="text-center text-secondary py-4">No sub-bills sent to the client{{ $month ? ' for this month' : '' }}{{ $client || $contract ? ' for this choice' : '' }}.</td></tr></tbody>
        @endforelse
        @if($wo['groups']->count() > 1)
          <tfoot><tr class="bills-grand"><td colspan="3">Grand total · {{ $wo['groups']->count() }} work orders</td>
            <td class="num">{{ $money($wo['total']['billed']) }}</td><td class="num">{{ $money($wo['total']['tds']) }}</td><td class="num">{{ $money($wo['total']['gst_tds']) }}</td><td class="num">{{ $money($wo['total']['other']) }}</td>
            <td class="num">{{ $money($wo['total']['received']) }}</td><td class="num">{{ $money($wo['total']['due']) }}</td><td colspan="2"></td></tr></tfoot>
        @endif
      </table></div></div>

    @elseif($tab === 'receipts')
      <div class="wo-card"><div class="table-responsive"><table class="table align-middle wo-table m-0 bills-table">
        <thead><tr><th>Credit date</th><th>Work order</th><th>Mode / reference</th><th>Sub-bills</th><th class="num">Bill amount</th><th class="num">TDS</th><th class="num">GST TDS</th><th class="num">Other</th><th class="num">Received</th><th>Status</th></tr></thead>
        <tbody>
        @forelse($receipts as $r)
          @php($t = \App\Services\Payments\PaymentReports::lineTotals($r->lines))
          <tr>
            <td><a class="fw-semibold text-decoration-none" href="{{ route('payments.show', $r) }}">{{ $r->credit_date->format('d M Y') }}</a></td>
            <td><span class="mono small">{{ $r->contract?->contract_no }}</span></td>
            <td>{{ \App\Models\PaymentReceipt::MODES[$r->mode] ?? $r->mode }} <span class="mono small">{{ $r->reference() }}</span></td>
            <td class="small mono">{{ $r->lines->map(fn ($l) => $l->invoice?->invoice_no)->implode(', ') }}</td>
            <td class="num">{{ $money($t['bill_amount']) }}</td><td class="num">{{ $money($t['tds_it']) }}</td>
            <td class="num">{{ $money((float) $t['tds_cgst'] + (float) $t['tds_sgst'] + (float) $t['tds_igst']) }}</td><td class="num">{{ $money($t['other_deduction']) }}</td>
            <td class="num fw-semibold">{{ $money($t['received']) }}</td>
            <td>@include('payments._status', ['r' => $r])</td>
          </tr>
        @empty
          <tr><td colspan="10" class="text-center text-secondary py-4">No payments entered for this period. Use <b>Enter payment received</b> when the client's money is credited.</td></tr>
        @endforelse
        </tbody>
        @if($receipts->where('status', 'approved')->isNotEmpty())
          <tfoot><tr class="bills-grand"><td colspan="4">Total of approved payments ({{ $receipts->where('status', 'approved')->count() }})</td>
            <td class="num">{{ $money($kpi['bill_amount']) }}</td><td class="num">{{ $money($kpi['tds_it']) }}</td><td class="num">{{ $money($gstTds) }}</td><td class="num">{{ $money($kpi['other_deduction']) }}</td><td class="num">{{ $money($kpi['received']) }}</td><td></td></tr></tfoot>
        @endif
      </table></div></div>

    @elseif($tab === 'month')
      @php($ms = $monthStatus)
      @php($stateCls = ['paid' => 'text-bg-success', 'part' => 'text-bg-warning', 'waiting' => 'text-bg-info', 'pending' => 'text-bg-danger'])
      <div class="d-flex flex-wrap gap-2 mb-2">
        <span class="badge rounded-pill text-bg-light border fs-6 fw-normal">Billed: <b>{{ $money($ms['total']['billed']) }}</b></span>
        <span class="badge rounded-pill text-bg-light border fs-6 fw-normal">Received + deducted: <b>{{ $money($ms['total']['settled']) }}</b></span>
        <span class="badge rounded-pill text-bg-light border fs-6 fw-normal">Still due: <b class="text-danger">{{ $money($ms['total']['due']) }}</b></span>
        @foreach(\App\Services\Payments\PaymentReports::STATES as $k => $label)
          <span class="badge rounded-pill {{ $stateCls[$k] }} fs-6 fw-normal">{{ $label }}: {{ $ms['counts'][$k] }}</span>
        @endforeach
      </div>
      @forelse($ms['clients'] as $g)
        <div class="wo-card mb-3">
          <div class="d-flex flex-wrap align-items-center gap-2 px-3 py-2 border-bottom">
            <b class="me-auto">{{ $g['client']?->name ?? 'Client' }}</b>
            <span class="small text-secondary">{{ $g['paid'] }} paid · {{ $g['open'] }} not paid · billed {{ $money($g['billed']) }} · due <b class="text-danger">{{ $money($g['due']) }}</b></span>
          </div>
          {{-- Same fixed column widths in every client block, so the columns line up down the page (owner, 8 Dec 2026). --}}
          <div class="table-responsive"><table class="table align-middle wo-table m-0 bills-table pp-table">
            <colgroup><col style="width:15%"><col style="width:15%"><col style="width:7%"><col style="width:8%"><col style="width:9%"><col style="width:10%"><col style="width:10%"><col style="width:9%"><col style="width:10%"><col style="width:7%"></colgroup>
            <thead><tr><th>Sub-bill no.</th><th>Work order</th><th>Month</th><th>Bill date</th><th>Tax invoice</th><th class="num">Bill amount</th><th class="num">Received + deducted</th><th class="num">Still due</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @foreach($g['rows'] as $r)
              <tr>
                <td title="{{ $r['bill']->invoice_no }}"><a class="mono fw-semibold text-decoration-none" href="{{ route('invoices.show', $r['bill']) }}">{{ $r['bill']->invoice_no }}</a></td>
                <td title="{{ $r['bill']->contract?->contract_no }}"><span class="mono small">{{ $r['bill']->contract?->contract_no }}</span></td>
                <td>{{ $r['bill']->month->format('M Y') }}</td><td>{{ $r['bill']->invoice_date?->format('d M Y') }}</td>
                <td class="mono small">@if($r['bill']->taxInvoice)<a class="text-decoration-none" href="{{ route('tax-invoices.show', $r['bill']->taxInvoice) }}">{{ $r['bill']->taxInvoice->number }}</a>@else – @endif</td>
                <td class="num">{{ $money($r['billed']) }}</td><td class="num">{{ $money($r['settled']) }}</td><td class="num fw-semibold">{{ (float) $r['due'] > 0 ? $money($r['due']) : '–' }}</td>
                <td class="pp-status"><span class="badge {{ $stateCls[$r['state']] }}">{{ \App\Services\Payments\PaymentReports::STATES[$r['state']] }}</span>
                  @if($r['last_credit'])<div class="small text-secondary">credited {{ \Carbon\CarbonImmutable::parse($r['last_credit'])->format('d M Y') }}</div>@endif</td>
                <td class="text-end">@if($r['state'] !== 'paid' && $r['state'] !== 'waiting')<a class="btn btn-sm wo-btn-line py-0" href="{{ route('payments.create', ['contract' => $r['bill']->gem_contract_id, 'bills' => [$r['bill']->id]]) }}">Enter payment</a>@endif</td>
              </tr>
            @endforeach
            </tbody>
            <tfoot><tr class="bills-grand"><td colspan="5">Total · {{ $g['rows']->count() }} sub-bills</td><td class="num">{{ $money($g['billed']) }}</td><td class="num">{{ $money($g['settled']) }}</td><td class="num">{{ $money($g['due']) }}</td><td colspan="2"></td></tr></tfoot>
          </table></div>
        </div>
      @empty
        <div class="wo-card"><p class="text-center text-secondary py-4 m-0">No sub-bills sent to the client for this month{{ $client ? ' and client' : '' }}. Choose another month or client.</p></div>
      @endforelse

    @elseif($tab === 'outstanding')
      <div class="d-flex flex-wrap gap-2 mb-2">
        @foreach(\App\Services\Payments\PaymentReports::AGES as $k => $label)
          <span class="badge rounded-pill {{ $k === '90+' ? 'text-bg-danger' : ($k === '61-90' ? 'text-bg-warning' : 'text-bg-light border') }} fs-6 fw-normal">{{ $label }}: <b>{{ $money($outstanding['ages'][$k]) }}</b></span>
        @endforeach
      </div>
      <div class="wo-card"><div class="table-responsive"><table class="table align-middle wo-table m-0 bills-table">
        <thead><tr><th>Sub-bill no.</th><th>Work order</th><th>Month</th><th>Bill date</th><th class="text-center">Days</th><th class="num">Bill amount</th><th class="num">Received + deducted</th><th class="num">Still due</th><th></th></tr></thead>
        <tbody>
        @forelse($outstanding['rows'] as $r)
          <tr @class(['wo-over' => $r['age'] === '90+'])>
            <td><a class="mono fw-semibold text-decoration-none" href="{{ route('invoices.show', $r['bill']) }}">{{ $r['bill']->invoice_no }}</a></td>
            <td><span class="mono small">{{ $r['bill']->contract?->contract_no }}</span></td>
            <td>{{ $r['bill']->month->format('M Y') }}</td><td>{{ $r['bill']->invoice_date?->format('d M Y') }}</td><td class="text-center">{{ $r['days'] }}</td>
            <td class="num">{{ $money($r['billed']) }}</td><td class="num">{{ $money($r['settled']) }}</td><td class="num fw-semibold">{{ $money($r['due']) }}</td>
            <td style="min-width:170px">
              @if($r['fully_entered'])
                {{-- Already entered and waiting for a Super Admin: no second entry; the button opens the entered payment so it can be checked (owner, 4 Dec 2026). --}}
                <a class="btn btn-sm wo-btn-line py-0" href="{{ route('payments.show', $r['waiting_receipt_id']) }}" title="Already entered and waiting for approval: open it to check the details">Enter payment</a>
              @else
                <a class="btn btn-sm wo-btn-line py-0" href="{{ route('payments.create', ['contract' => $r['bill']->gem_contract_id, 'bills' => [$r['bill']->id]]) }}">Enter payment</a>
              @endif
              @if($r['waiting_receipt_id'])
                <a class="d-block small fw-semibold text-success text-decoration-none mt-1 pay-entered" href="{{ route('payments.show', $r['waiting_receipt_id']) }}" title="Open the entered payment"><i class="bi bi-check-circle-fill me-1"></i>{{ $r['fully_entered'] ? 'Already entered' : 'Entered '.$money($r['waiting']) }} · waiting for approval</a>
              @endif
            </td>
          </tr>
        @empty
          <tr><td colspan="9" class="text-center text-secondary py-4">Nothing outstanding: every submitted sub-bill is paid.</td></tr>
        @endforelse
        </tbody>
        @if($outstanding['rows']->isNotEmpty())
          <tfoot><tr class="bills-grand"><td colspan="5">Total · {{ $outstanding['rows']->count() }} sub-bills</td><td class="num">{{ $money($outstanding['total']['billed']) }}</td><td class="num">{{ $money($outstanding['total']['settled']) }}</td><td class="num">{{ $money($outstanding['total']['due']) }}</td><td></td></tr></tfoot>
        @endif
      </table></div></div>

    @else
      @php($tt = \App\Services\Payments\PaymentReports::lineTotals($tds))
      <div class="wo-card"><div class="table-responsive"><table class="table align-middle wo-table m-0 bills-table">
        <thead><tr><th>Credit date</th><th>Sub-bill no.</th><th>Work order</th><th>UTR / cheque</th><th class="num">Before GST</th><th class="num">TDS</th><th class="num">CGST TDS</th><th class="num">SGST TDS</th><th class="num">IGST TDS</th><th class="text-center">Form 16A / 26AS</th><th class="text-center">GSTR-7A</th></tr></thead>
        <tbody>
        @forelse($tds as $l)
          <tr>
            <td><a class="text-decoration-none" href="{{ route('payments.show', $l->payment_receipt_id) }}">{{ $l->receipt->credit_date->format('d M Y') }}</a></td>
            <td class="mono">{{ $l->invoice?->invoice_no }}</td><td><span class="mono small">{{ $l->receipt->contract?->contract_no }}</span></td>
            <td class="mono small">{{ $l->receipt->reference() }}</td>
            <td class="num">{{ $money($l->taxable) }}</td><td class="num">{{ $money($l->tds_it) }}</td><td class="num">{{ $money($l->tds_cgst) }}</td><td class="num">{{ $money($l->tds_sgst) }}</td><td class="num">{{ $money($l->tds_igst) }}</td>
            <td class="text-center">{!! (float) $l->tds_it > 0 ? ($l->form16a_seen ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<i class="bi bi-circle text-danger" title="Not yet seen"></i>') : '–' !!}</td>
            <td class="text-center">{!! ((float) $l->tds_cgst + (float) $l->tds_sgst + (float) $l->tds_igst) > 0 ? ($l->gstr7a_accepted ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<i class="bi bi-circle text-danger" title="Not yet accepted"></i>') : '–' !!}</td>
          </tr>
        @empty
          <tr><td colspan="11" class="text-center text-secondary py-4">No deductions on approved payments in this period.</td></tr>
        @endforelse
        </tbody>
        @if($tds->isNotEmpty())
          <tfoot><tr class="bills-grand"><td colspan="4">Total · {{ $tds->count() }}</td><td class="num">{{ $money($tt['taxable']) }}</td><td class="num">{{ $money($tt['tds_it']) }}</td><td class="num">{{ $money($tt['tds_cgst']) }}</td><td class="num">{{ $money($tt['tds_sgst']) }}</td><td class="num">{{ $money($tt['tds_igst']) }}</td><td colspan="2"></td></tr></tfoot>
        @endif
      </table></div></div>
      <p class="small text-secondary mt-2">Tick on each payment's page when the TDS shows in Form 26AS / Form 16A and the GST TDS is accepted on the GST portal (GSTR-7A), so nothing is missed in the returns.</p>
    @endif
  </div>
</x-layouts.app>
