<x-layouts.app title="Tax Invoices" crumb="Billing / <span class='text-danger'>Tax Invoices</span>" :quiet-title="true">
  {{-- Work Orders style (owner, 26 Nov 2026): heading, figure boxes, status tabs and filter bar; the table below is unchanged. --}}
  @php
    $tabUrl = fn (?string $st) => route('tax-invoices.index', array_filter(array_merge(request()->except(['status']), ['status' => $st])));
    $sumOf = fn (string $f) => $taxInvoices->sum(fn ($x) => (float) $x->{$f});
  @endphp
  <div class="wo">
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-file-earmark-ruled"></i></div>
    <div class="me-auto"><h1>Tax Invoices</h1>
      <p>A tax invoice combines a work order's sub-bills for one month (one sub-bill per project) into a single GST invoice.</p></div>
    @can('billing')<div class="wo-actions"><a class="btn wo-btn-make" href="{{ route('tax-invoices.create') }}"><i class="bi bi-plus-lg me-1"></i>Make tax invoice</a></div>@endcan
  </div>

  {{-- Each figure box opens the page holding those records, with the same month / client / work order (owner, 30 Dec 2026). --}}
  @php($keep = array_filter(['month' => substr((string) request('month'), 0, 7) ?: null, 'client' => request()->integer('client') ?: null, 'contract' => request()->integer('contract') ?: null]))
  <div class="wo-kpis">
    <div @class(['wo-kpi k-blue wo-kpi-link', 'on' => ! request('status')])><i class="bi bi-file-earmark-ruled"></i><div><div class="l"><a class="kpi-go" href="{{ $tabUrl(null) }}" title="Show all these tax invoices">Tax invoices listed</a></div><div class="v">{{ $taxInvoices->count() }} <small>/ {{ $taxInvoices->sum('sub_bills_count') }} sub-bills</small></div></div></div>
    <div class="wo-kpi k-violet wo-kpi-link"><i class="bi bi-cash-stack"></i><div><div class="l"><a class="kpi-go" href="{{ route('post-summary.show', array_intersect_key($keep, ['month' => 1, 'contract' => 1])) }}" title="Open the post-wise summary: wages, EPF, ESIC, service charge and before GST per post">Before GST</a></div><div class="v" style="font-size:1.2rem">{{ inr($sumOf('taxable'), true) }}</div></div></div>
    <div class="wo-kpi k-green wo-kpi-link"><i class="bi bi-percent"></i><div><div class="l"><a class="kpi-go" href="{{ route('post-summary.show', array_intersect_key($keep, ['month' => 1, 'contract' => 1])) }}" title="Open the post-wise summary: GST per post and sub-bill">GST</a></div><div class="v" style="font-size:1.2rem">{{ inr($sumOf('cgst') + $sumOf('sgst') + $sumOf('igst'), true) }}</div></div></div>
    <div class="wo-kpi k-amber wo-kpi-link"><i class="bi bi-currency-rupee"></i><div><div class="l"><a class="kpi-go" href="{{ route('invoices.index', $keep) }}" title="Open the sub-bills that make up these tax invoices">Invoice amount</a></div><div class="v" style="font-size:1.2rem">{{ inr($sumOf('rounded_total'), true) }}</div></div></div>
    {{-- Still due on sent, unpaid tax invoices = sum of each one's "Still due" (paid sub-bills drop out), like Sub-bills
         "Awaiting payment"; already received on them and drafts (not sent yet) shown under it (owner, 22 Dec 2026). --}}
    @php($draftTax = $taxInvoices->where('status', 'draft'))
    @php($gotOnOpen = $money->sum('received'))
    <div @class(['wo-kpi k-red wo-kpi-link', 'on' => request('status') === 'unpaid'])><i class="bi bi-hourglass-split"></i><div><div class="l"><a class="kpi-go" href="{{ $tabUrl('unpaid') }}" title="Show only the tax invoices sent and not yet paid">Awaiting payment</a></div><div class="v" style="font-size:1.2rem">{{ inr($money->sum('due'), true) }}</div><div class="kpi-sub">@if($gotOnOpen > 0)<div class="small"><a class="text-secondary" href="{{ route('payments.index', array_filter(['status' => 'approved', 'client' => $keep['client'] ?? null, 'contract' => $keep['contract'] ?? null])) }}" title="Open the approved payments received">Already received on these: {{ inr($gotOnOpen, true) }}</a></div>@endif @if($draftTax->isNotEmpty())<div class="small"><a href="{{ $tabUrl('draft') }}" class="text-secondary" title="Draft tax invoices are not sent to the client yet">+ Draft (not sent): {{ inr($draftTax->sum(fn ($x) => (float) $x->rounded_total), true) }} · {{ $draftTax->count() }}</a></div>@endif</div></div></div>
  </div>

  <form class="wo-bar" method="get" action="{{ route('tax-invoices.index') }}">
    <nav class="wo-tabs" aria-label="Tax invoice status">
      <a href="{{ $tabUrl(null) }}" @class(['t-all', 'on' => ! request('status')])>All ({{ $statusCounts->sum() }})</a>
      @foreach(\App\Models\TaxInvoice::STATUSES as $k => $v)<a href="{{ $tabUrl($k) }}" @class(['t-'.($k === 'approved' ? 'submitted' : $k), 'on' => request('status') === $k])>{{ $v }} ({{ $statusCounts[$k] ?? 0 }})</a>@endforeach
      <a href="{{ $tabUrl('unpaid') }}" @class(['t-unpaid', 'on' => request('status') === 'unpaid']) title="Sent to the client and not yet paid">Not paid ({{ $statusCounts->except(['draft', 'paid'])->sum() }})</a>
      <a href="{{ route('payments.index', array_filter(['tab' => 'month', 'client' => request('client'), 'month' => request('month')])) }}" class="t-pending" title="Paid / pending sub-bills client by client on the Payments page">Paid / pending by client <i class="bi bi-box-arrow-up-right small"></i></a>
    </nav>
    <span class="wo-break" aria-hidden="true"></span>{{-- tabs on line 1, filters on line 2 (owner, 21 Dec 2026) --}}
    @if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
    <div class="wo-pick"><span>Month</span><x-month-picker :value="request('month')" clearable /></div>
    <label class="wo-pick" for="f-agency"><span>Agency</span>
      <select id="f-agency" name="agency" class="form-select"><option value="">All agencies</option>@foreach($agencies as $a)<option value="{{ $a->id }}" @selected($agencyId === $a->id)>{{ $a->name }}</option>@endforeach</select></label>
    <label class="wo-pick" for="f-client"><span>Client</span>
      <select id="f-client" name="client" class="form-select"><option value="">All clients</option>@foreach($clients as $c)<option value="{{ $c->id }}" data-agency="{{ $c->agency_id }}" @selected($clientId === $c->id)>{{ $c->label() }}</option>@endforeach</select></label>
    <label class="wo-pick" for="f-contract"><span>Work order</span>
      <select id="f-contract" name="contract" class="form-select"><option value="">All work orders</option>@foreach($contracts as $k)<option value="{{ $k->id }}" data-agency="{{ $k->agency_id }}" data-client="{{ $k->client_id }}" @selected(request()->integer('contract') === $k->id)>{{ $k->pickLabel() }}</option>@endforeach</select></label>
    <label class="wo-pick" for="f-project"><span>Project</span>
      <select id="f-project" name="project" class="form-select"><option value="">All projects</option>@foreach($allProjects as $pp)<option value="{{ $pp->id }}" data-agency="{{ $pp->contract?->agency_id }}" data-client="{{ $pp->contract?->client_id }}" data-contract="{{ $pp->gem_contract_id }}" @selected(request()->integer('project') === $pp->id)>{{ $pp->label() }}</option>@endforeach</select></label>
    <x-extra-filters :show="['pi', 'post']" search="Tax invoice no., e.g. SW/001" />
    <button class="btn wo-btn-primary">Show</button>
    @if(request()->hasAny(['month', 'agency', 'client', 'contract', 'project', 'pi', 'post', 'q', 'status']))<a class="btn btn-link px-1" href="{{ route('tax-invoices.index') }}">Clear</a>@endif
  </form>
  {{-- GST split in columns and a total of everything listed at the bottom (owner, 22 Nov 2026). --}}
  @php($igst = $taxInvoices->sum(fn ($x) => (float) $x->igst) > 0)
  @php($apOn = \App\Services\Approvals\Approvals::typeOn('tax_invoice'))   {{-- the Approval column only while tax invoices need the owner --}}
  @php($cols = ($igst ? 10 : 9) + ($apOn ? 1 : 0))
  <div class="wo-card"><div class="table-responsive"><table class="table table-hover align-middle wo-table m-0 bills-table">
    <thead><tr><th>Tax invoice no.</th><th class="text-center">Sub-bills</th><th>Month</th><th>Date</th><th class="num">Before GST</th><th class="num">CGST</th><th class="num">SGST</th>@if($igst)<th class="num">IGST</th>@endif<th class="num">Invoice amount</th><th>Status</th>@if($apOn)<th>Approval</th>@endif</tr></thead>
    <tbody>
    @php($agencyBlock = false) @php($clientBlock = false)
    @forelse($taxInvoices as $t)
      @if($agencyBlock !== $t->agency_id)
        @php($agencyBlock = $t->agency_id) @php($clientBlock = false)
        @php($inAgency = $taxInvoices->where('agency_id', $t->agency_id))
        <tr class="table-secondary"><td colspan="{{ $cols }}" class="py-2"><b class="fs-6">{{ $t->agency->name }}</b>
          <span class="small text-secondary ms-2">{{ $inAgency->count() }} {{ \Illuminate\Support\Str::plural('tax invoice', $inAgency->count()) }} · {{ inr($inAgency->sum(fn ($x) => (float) $x->rounded_total)) }}</span></td></tr>
      @endif
      @if($clientBlock !== $t->client_id)
        @php($clientBlock = $t->client_id)
        @php($inClient = $taxInvoices->where('client_id', $t->client_id))
        <x-client-block :client="$t->client" :colspan="$cols" :meta="$inClient->count().' '.\Illuminate\Support\Str::plural('tax invoice', $inClient->count()).' · '.inr($inClient->sum(fn ($x) => (float) $x->rounded_total))">
          @can('billing')<a class="btn btn-sm wo-btn-make" href="{{ route('tax-invoices.create', array_filter(['contract' => $t->gem_contract_id])) }}"><i class="bi bi-plus-lg"></i> Tax invoice for this client</a>@endcan
        </x-client-block>
      @endif
      <tr>
        <td class="text-nowrap"><a class="mono" href="{{ route('tax-invoices.show', $t) }}">{{ $t->number }}</a></td>
        {{-- How many sub-bills it combines; click to see and open them (owner, 22 Nov 2026). --}}
        <td class="text-center"><x-names-pop class="n-full" :title="'Sub-bills in '.$t->number" empty="No sub-bills"
          :items="$t->subBills->map(fn ($b) => ['text' => $b->invoice_no, 'url' => route('invoices.show', $b), 'sub' => inr($b->rounded_total)])">{{ $t->sub_bills_count }}</x-names-pop></td>
        <td>{{ $t->month->format('M Y') }}</td><td>{{ $t->invoice_date->format('d/m/Y') }}</td>
        <td class="num">{{ inr($t->taxable, true) }}</td>
        <td class="num">{{ inr($t->cgst, true) }}</td><td class="num">{{ inr($t->sgst, true) }}</td>@if($igst)<td class="num">{{ inr($t->igst, true) }}</td>@endif
        <td class="num fw-semibold">{{ inr($t->rounded_total, true) }}</td>
        <td>@if(($money[$t->id]["received"] ?? 0) > 0)<span class="badge rounded-pill text-bg-warning" title="Received {{ inr($money[$t->id]['received'], true) }} · still due {{ inr($money[$t->id]['due'], true) }}">Part paid</span>@else<x-status :value="$t->status" />@endif</td>@if($apOn)<td><x-approval-badge type="tax_invoice" :subject="$t" /></td>@endif
      </tr>
    @empty
      <tr><td colspan="{{ $cols }}" class="text-center text-secondary py-4">No tax invoices yet. Make the month's sub-bills first, then click <b>Make tax invoice</b>.</td></tr>
    @endforelse
    </tbody>
    @if($taxInvoices->isNotEmpty())
    <tfoot><tr class="bills-grand"><td colspan="2">Total of all {{ $taxInvoices->count() }} {{ \Illuminate\Support\Str::plural('tax invoice', $taxInvoices->count()) }} listed{{ request('month') ? ' for '.\Carbon\CarbonImmutable::parse(request('month').'-01')->format('F Y') : '' }}</td>
      <td class="text-center">{{ $taxInvoices->sum('sub_bills_count') }} sub-bills</td><td></td>
      <td class="num">{{ inr($taxInvoices->sum(fn ($x) => (float) $x->taxable), true) }}</td>
      <td class="num">{{ inr($taxInvoices->sum(fn ($x) => (float) $x->cgst), true) }}</td><td class="num">{{ inr($taxInvoices->sum(fn ($x) => (float) $x->sgst), true) }}</td>
      @if($igst)<td class="num">{{ inr($taxInvoices->sum(fn ($x) => (float) $x->igst), true) }}</td>@endif
      <td class="num">{{ inr($taxInvoices->sum(fn ($x) => (float) $x->rounded_total), true) }}</td><td></td>@if($apOn)<td></td>@endif</tr></tfoot>
    @endif
    </table></div></div>
  </div>
  @include('partials.cascade-filters')
</x-layouts.app>
