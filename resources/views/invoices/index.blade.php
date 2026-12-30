<x-layouts.app title="Sub-bills" crumb="Billing / <span class='text-danger'>Sub-bills</span>" :quiet-title="true">
  {{-- Work Orders style (owner, 26 Nov 2026): heading, figure boxes, status tabs and filter bar; the table below is unchanged. --}}
  @php
    $money = fn ($v) => inr((float) $v, true);
    $tabUrl = fn (?string $st) => route('invoices.index', array_filter(array_merge(request()->except(['status', 'page']), ['status' => $st])));
    $unpaid = $blockTotals->sum(fn ($t) => (float) $t->unpaid);
  @endphp
  <div class="wo">
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-receipt"></i></div>
    <div class="me-auto"><h1>Sub-bills</h1>
      <p>One sub-bill per project per month. Combine a work order's sub-bills into one GST <a href="{{ route('tax-invoices.index') }}">tax invoice</a> with <b>Make tax invoice</b> on its row.</p></div>
    @can('billing')<div class="wo-actions d-flex gap-2 flex-wrap">
      <a class="btn wo-btn-report" href="{{ route('reports.post-wise', array_filter(['month' => substr((string) request('month'), 0, 7) ?: null])) }}"><i class="bi bi-diagram-3 me-1"></i>Post-wise sub-bills</a>
      <a class="btn wo-btn-report" href="{{ route('post-summary.show', array_filter(['month' => substr((string) request('month'), 0, 7) ?: null, 'contract' => request()->integer('contract') ?: null])) }}"><i class="bi bi-table me-1"></i>Post-wise summary (GeM)</a>
    </div>@endcan
  </div>

  {{-- Each figure box opens the page holding those records, with the same month / client / work order (owner, 30 Dec 2026). --}}
  @php($keep = array_filter(['month' => substr((string) request('month'), 0, 7) ?: null, 'client' => request()->integer('client') ?: null, 'contract' => request()->integer('contract') ?: null]))
  <div class="wo-kpis wo-kpis-6">
    <div @class(['wo-kpi k-blue wo-kpi-link', 'on' => ! request('status')])><i class="bi bi-receipt"></i><div><div class="l"><a class="kpi-go" href="{{ $tabUrl(null) }}" title="Show all these sub-bills">Sub-bills listed</a></div><div class="v">{{ (int) ($grandTotal->bills ?? 0) }}</div></div></div>
    <div class="wo-kpi k-green wo-kpi-link"><i class="bi bi-people"></i><div><div class="l"><a class="kpi-go" href="{{ route('staff.index', $keep) }}" title="Open Employee Management: the staff, their attendance and pay for the month">Staff billed</a></div><div class="v">{{ (int) ($grandTotal->staff ?? 0) }}</div></div></div>
    <div class="wo-kpi k-violet wo-kpi-link"><i class="bi bi-cash-stack"></i><div><div class="l"><a class="kpi-go" href="{{ route('post-summary.show', array_intersect_key($keep, ['month' => 1, 'contract' => 1])) }}" title="Open the post-wise summary: wages, EPF, ESIC, service charge and before GST per post">Before GST</a></div><div class="v" style="font-size:1.2rem">{{ $money($grandTotal->taxable ?? 0) }}</div></div></div>
    {{-- GST of the listed sub-bills, as on Tax Invoices (owner, 22 Dec 2026) --}}
    <div class="wo-kpi k-green wo-kpi-link"><i class="bi bi-percent"></i><div><div class="l"><a class="kpi-go" href="{{ route('post-summary.show', array_intersect_key($keep, ['month' => 1, 'contract' => 1])) }}" title="Open the post-wise summary: GST per post and sub-bill">GST</a></div><div class="v" style="font-size:1.2rem">{{ $money((float) ($grandTotal->cgst ?? 0) + (float) ($grandTotal->sgst ?? 0) + (float) ($grandTotal->igst ?? 0)) }}</div></div></div>
    <div class="wo-kpi k-amber wo-kpi-link"><i class="bi bi-currency-rupee"></i><div><div class="l"><a class="kpi-go" href="{{ route('tax-invoices.index', $keep) }}" title="Open the tax invoices these sub-bills are combined into">Bill amount</a></div><div class="v" style="font-size:1.2rem">{{ $money($grandTotal->billed ?? 0) }}</div></div></div>
    <div @class(['wo-kpi k-red wo-kpi-link', 'on' => request('status') === 'unpaid'])><i class="bi bi-hourglass-split"></i><div><div class="l"><a class="kpi-go" href="{{ $tabUrl('unpaid') }}" title="Show only the sub-bills sent and not yet paid">Awaiting payment</a></div><div class="v" style="font-size:1.2rem">{{ $money($unpaid) }}</div></div></div>
  </div>

  <form class="wo-bar" method="get" action="{{ route('invoices.index') }}">
    <nav class="wo-tabs" aria-label="Sub-bill status">
      <a href="{{ $tabUrl(null) }}" @class(['t-all', 'on' => ! request('status')])>All ({{ $statusCounts->sum() }})</a>
      @foreach(\App\Models\Invoice::STATUSES as $k => $v)
        @if($k !== 'approved' || ($statusCounts[$k] ?? 0))<a href="{{ $tabUrl($k) }}" @class(['t-'.($k === 'approved' ? 'submitted' : $k), 'on' => request('status') === $k])>{{ $v }} ({{ $statusCounts[$k] ?? 0 }})</a>@endif
      @endforeach
      <a href="{{ $tabUrl('unpaid') }}" @class(['t-unpaid', 'on' => request('status') === 'unpaid']) title="Sent to the client and not yet paid">Not paid ({{ ($statusCounts['approved'] ?? 0) + ($statusCounts['submitted'] ?? 0) }})</a>
      <a href="{{ route('payments.index', array_filter(['tab' => 'month', 'client' => request('client'), 'month' => request('month')])) }}" class="t-pending" title="Paid / pending sub-bills client by client on the Payments page">Paid / pending by client <i class="bi bi-box-arrow-up-right small"></i></a>
    </nav>
    <span class="wo-break" aria-hidden="true"></span>{{-- tabs on line 1, filters on line 2 (owner, 21 Dec 2026) --}}
    @if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
    <div class="wo-pick"><span>Month</span><x-month-picker :value="request('month')" clearable /></div>
    <label class="wo-pick" for="f-agency"><span>Agency</span>
      <select id="f-agency" name="agency" class="form-select"><option value="">All agencies</option>@foreach($agencies as $a)<option value="{{ $a->id }}" @selected($agencyId === $a->id)>{{ $a->name }}</option>@endforeach</select></label>
    <label class="wo-pick" for="f-client"><span>Client</span>
      <select id="f-client" name="client" class="form-select"><option value="">All clients</option>@foreach($clients as $c)<option value="{{ $c->id }}" data-agency="{{ $c->agency_id }}" @selected($clientId === $c->id)>{{ $c->name }}</option>@endforeach</select></label>
    <label class="wo-pick" for="f-contract"><span>Work order</span>
      <select id="f-contract" name="contract" class="form-select"><option value="">All work orders</option>@foreach($contracts as $k)<option value="{{ $k->id }}" data-agency="{{ $k->agency_id }}" data-client="{{ $k->client_id }}" @selected(request('contract') == $k->id)>{{ $k->pickLabel() }}</option>@endforeach</select></label>
    <label class="wo-pick" for="f-project"><span>Project</span>
      <select id="f-project" name="project" class="form-select"><option value="">All projects</option>@foreach($allProjects as $pp)<option value="{{ $pp->id }}" data-agency="{{ $pp->contract->agency_id }}" data-client="{{ $pp->contract->client_id }}" data-contract="{{ $pp->gem_contract_id }}" @selected(request('project') == $pp->id)>{{ $pp->label() }}</option>@endforeach</select></label>
    <x-extra-filters :show="['pi', 'post']" search="Bill no., e.g. SW/001" />
    <button class="btn wo-btn-primary">Show</button>
    @if(request()->hasAny(['month', 'agency', 'client', 'contract', 'project', 'status', 'pi', 'post', 'q']))<a class="btn btn-link px-1" href="{{ route('invoices.index') }}">Clear</a>@endif
  </form>

  @can('billing')
  @php($outdated = \App\Services\Billing\InvoiceGenerator::outdated()->get(['id', 'invoice_no'])
      ->concat(\App\Services\Billing\TaxInvoiceBuilder::outdated()->get(['id', 'number'])->map(fn ($t) => (object) ['invoice_no' => $t->number.' (tax invoice)'])))
  @if($outdated->isNotEmpty())
  <div class="alert alert-warning d-flex flex-wrap gap-2 align-items-center">
    <div><b>{{ $outdated->count() }} {{ \Illuminate\Support\Str::plural('bill', $outdated->count()) }} made with the old rules</b> (service charge 3.85% on the amount, or old-style number):
      <span class="mono small">{{ $outdated->pluck('invoice_no')->implode(', ') }}</span>. Draft, approved and submitted bills are worked out again (send the client the new PDF of any bill already submitted); paid bills are never changed.</div>
    <form method="post" action="{{ route('invoices.recalculate-outdated') }}" class="ms-auto" onsubmit="return confirm('Recalculate these bills with the current rules? Their status stays the same; every change is recorded in the Activity log.')">@csrf
      <button class="btn btn-sm btn-warning"><i class="bi bi-arrow-repeat me-1"></i>Recalculate all</button></form>
  </div>
  @endif
  @endcan
  @if($ready->isNotEmpty())
  <div class="wo-card mb-3">
    <div class="px-3 pt-3 pb-2 d-flex align-items-center gap-2"><i class="bi bi-lightning-charge text-success"></i><b>Ready to bill</b><span class="badge text-bg-light border">{{ $ready->count() }}</span><span class="small text-secondary ms-2">Locked attendance without a bill</span></div>
    <div class="table-responsive"><table class="table align-middle wo-table m-0">
      <thead><tr><th>Client</th><th>Work order</th><th>Project</th><th>Month</th><th class="text-end">Action</th></tr></thead>
      <tbody>
      @foreach($ready as $s)
        <tr><td>{{ $s->project->contract->client->name }}</td><td class="mono small">{{ $s->project->contract->contract_no }}</td>
          <td class="fw-semibold">{{ $s->project->name }}</td><td>{{ $s->month->format('F Y') }}</td>
          <td class="text-end">@can('billing')<form method="post" action="{{ route('invoices.store') }}">@csrf<input type="hidden" name="attendance_sheet_id" value="{{ $s->id }}"><button class="btn btn-sm wo-btn-make">Make bill</button></form>@endcan</td></tr>
      @endforeach
      </tbody>
    </table></div>
  </div>
  @endif
  @if($ready->isEmpty())
  <details class="wo-card p-3 mb-3" @if($invoices->isEmpty()) open @endif>
    <summary class="fw-semibold">How a bill is made</summary>
    <ol class="mb-2 mt-2 small">
      <li>Open <a href="{{ route('attendance.index') }}">Attendance</a>, choose the month and click <b>Start sheet</b> on the project.</li>
      <li>Check the daily codes, upload the certificate signed by the PI and click <b>Lock month</b>.</li>
      <li>The month then appears here under <b>Ready to bill</b>. Click <b>Make bill</b>.</li>
    </ol>
    @if($drafts->isNotEmpty())
      <div class="small text-secondary mb-1">Attendance started but not locked yet:</div>
      <ul class="list-group list-group-flush small">
        @foreach($drafts as $s)
          <li class="list-group-item d-flex gap-2 align-items-center px-0"><span>{{ $s->project->contract->client->name }}</span><span class="mono small text-secondary">{{ $s->project->contract->contract_no }}</span><b>{{ $s->project->name }}</b><span class="text-secondary">{{ $s->month->format('F Y') }}</span>
            <a class="btn btn-sm wo-btn-line ms-auto" href="{{ route('attendance.show', $s) }}">Open and lock</a></li>
        @endforeach
      </ul>
    @else
      <div class="small text-secondary">No attendance is waiting to be locked.</div>
    @endif
  </details>
  @endif
  @can('billing')
  @php($zipAgency = $agencyId ?: ($agencies->count() === 1 ? $agencies->first()->id : null))
  @if(request('month') && $zipAgency)
    {{-- Submission date of the month (owner, 3 Dec 2026): printed on all the month's sub-bills, covering letters, tax invoices and forwarding letters. --}}
    @can('edit-bill-number')
    @php($subMonth = \Carbon\CarbonImmutable::createFromFormat('!Y-m', substr(request('month'), 0, 7)))
    @php($subDate = \App\Models\SubmissionDate::for($zipAgency, $subMonth))
    <form method="post" action="{{ route('submission-date') }}" class="wo-card p-3 mb-3 d-flex flex-wrap gap-2 align-items-center" data-no-auto>@csrf
      <input type="hidden" name="agency" value="{{ $zipAgency }}"><input type="hidden" name="month" value="{{ $subMonth->format('Y-m') }}">
      <i class="bi bi-calendar-event text-primary"></i><b>Submission date for {{ $agencies->firstWhere('id', $zipAgency)?->name }}, {{ $subMonth->format('F Y') }}:</b>
      <input type="date" name="date" class="form-control form-control-sm w-auto @error('date') is-invalid @enderror" value="{{ old('date', $subDate?->format('Y-m-d')) }}" required>
      <button class="btn btn-sm wo-btn-make"><i class="bi bi-check2 me-1"></i>{{ $subDate ? 'Change date' : 'Set date' }}</button>
      <span class="small text-secondary">{{ $subDate ? 'Now '.$subDate->format('d/m/Y').'.' : 'Not set: each bill shows the day it was made.' }} Printed on every sub-bill, covering letter, tax invoice and forwarding letter of the month (paid bills keep theirs). The bank letter keeps the day it is downloaded.</span>
      @error('date')<span class="small text-danger w-100">{{ $message }}</span>@enderror
    </form>
    @endcan
    <div class="mb-3 d-flex flex-wrap gap-2 align-items-center">
      <a class="btn wo-btn-zip" href="{{ route('month-documents.zip', ['agency' => $zipAgency, 'month' => substr(request('month'), 0, 7)]) }}"><i class="bi bi-file-zip me-1"></i>Download all PDFs of this month (ZIP)</a>
      <span class="small text-secondary">A folder per work order with its sub-bills, covering letters, attendance sheets (and the PI's signed certificates) and tax invoice{{ \Illuminate\Support\Facades\Gate::allows('view-bank-details') ? ', plus the bank letter' : '' }}. One work order only: <b>Download PDFs (ZIP)</b> on its row below. Sign them with the DSC token, then upload each signed copy on its page.</span>
      @error('zip')<span class="small text-danger">{{ $message }}</span>@enderror
    </div>
  @elseif(request('month'))
    <div class="small text-secondary mb-3">Choose one agency to download this month's PDFs as a ZIP.</div>
  @endif
  @endcan
  {{-- Bill components in columns, a total row closing each work order and a total of everything listed (owner, 22 Nov 2026). --}}
  @php($igst = (float) ($grandTotal->igst ?? 0) > 0)
  @php($apOn = \App\Services\Approvals\Approvals::typeOn('sub_bill'))   {{-- the Approval column only while sub-bills need the owner --}}
  @php($cols = ($igst ? 14 : 13) + ($apOn ? 1 : 0))
  @php($money = fn ($v) => inr((float) $v, true))
  <div class="wo-card"><div class="table-responsive"><table class="table table-hover align-middle wo-table m-0 bills-table">
    <thead><tr><th>Bill no.</th><th>Project</th><th>Month</th><th class="text-center">Staff</th><th class="num">Wages</th><th class="num">EPF</th><th class="num">ESIC</th><th class="num">Service charge</th>
      <th class="num">Before GST</th><th class="num">CGST</th><th class="num">SGST</th>@if($igst)<th class="num">IGST</th>@endif<th class="num">Bill amount</th><th>Status</th>@if($apOn)<th>Approval</th>@endif</tr></thead>
    <tbody>
    @php($block = false) @php($contractBlock = false) @php($openGroup = null)
    @forelse($invoices as $i)
      @if($openGroup !== null && ($openGroup->gem_contract_id !== $i->gem_contract_id || $block !== $i->agency_id || $clientBlock !== $i->contract->client_id))
        @include('invoices._group-total', ['bill' => $openGroup, 't' => $contractTotals[$openGroup->gem_contract_id] ?? null])
        @php($openGroup = null)
      @endif
      @if($block === false || $block !== $i->agency_id)
        @php($clientBlock = false)
        @php($continued = $block === false && $carriedAgency !== false && $carriedAgency === $i->agency_id)
        @php($block = $i->agency_id)
        @php($t = $blockTotals[$i->agency_id] ?? null)
        <tr class="table-secondary"><td colspan="{{ $cols }}" class="py-2">
          <b class="fs-6">{{ $i->contract->agency->name }}</b>
          @if($t)<span class="small text-secondary ms-2">{{ $t->bills }} {{ \Illuminate\Support\Str::plural('bill', $t->bills) }} · {{ inr($t->billed) }} billed · {{ inr($t->unpaid) }} awaiting payment{{ $continued ? ' · continued from the previous page' : '' }}</span>@endif
        </td></tr>
      @endif
      @if($clientBlock === false || $clientBlock !== $i->contract->client_id)
        @php($contractBlock = false)
        @php($clientBlock = $i->contract->client_id)
        @php($ct = $clientTotals[$i->contract->client_id] ?? null)
        <x-client-block :client="$i->contract->client" :colspan="$cols" :meta="$ct ? $ct->bills.' '.\Illuminate\Support\Str::plural('sub-bill', $ct->bills).' · '.inr($ct->billed).' billed · '.inr($ct->unpaid).' awaiting payment' : null">
          @can('billing')<a class="btn btn-sm wo-btn-make" href="{{ route('tax-invoices.create', ['contract' => $i->gem_contract_id, 'month' => $i->month->format('Y-m')]) }}"><i class="bi bi-file-earmark-ruled"></i> Make tax invoice</a>@endcan
        </x-client-block>
      @endif
      @if($contractBlock === false || $contractBlock !== $i->gem_contract_id)
        @php($contractBlock = $i->gem_contract_id)
        @php($kt = $contractTotals[$i->gem_contract_id] ?? null)
        {{-- One group per GeM contract, its sub-bills in serial order (owner, 22 Nov 2026). --}}
        <tr class="wo-group contract-group"><td colspan="{{ $cols }}"><i class="bi bi-file-earmark-text me-1"></i>Work order <a class="mono fw-semibold text-decoration-none" href="{{ route('contracts.show', $i->contract) }}">{{ $i->contract->contract_no }}</a>
          @if($kt)<span class="wo-meta ms-2">{{ $kt->bills }} {{ \Illuminate\Support\Str::plural('sub-bill', $kt->bills) }} · {{ inr($kt->billed) }}</span>@endif
          @can('billing')<a class="btn btn-sm wo-btn-make ms-2 py-0" href="{{ route('tax-invoices.create', ['contract' => $i->gem_contract_id, 'month' => $i->month->format('Y-m')]) }}"><i class="bi bi-file-earmark-ruled me-1"></i>Make tax invoice</a>
            @if(request('month'))<a class="btn btn-sm wo-btn-zip ms-1 py-0" href="{{ route('month-documents.zip', ['agency' => $i->agency_id, 'month' => substr((string) request('month'), 0, 7), 'contract' => $i->gem_contract_id]) }}" title="This work order's sub-bills, covering letters, attendance sheets and tax invoice"><i class="bi bi-file-zip me-1"></i>Download PDFs (ZIP)</a>@endif
            <a class="btn btn-sm wo-btn-report ms-1 py-0" href="{{ route('post-summary.show', ['contract' => $i->gem_contract_id, 'month' => $i->month->format('Y-m')]) }}" title="Wages, EPF, ESIC, service charge and GST per post, for GeM returns (Excel and PDF)"><i class="bi bi-diagram-3 me-1"></i>Post-wise summary</a> @endcan</td></tr>
      @endif
      @php($openGroup = $i)
      <tr><td class="text-nowrap"><a class="mono" href="{{ route('invoices.show', $i) }}">{{ $i->invoice_no }}</a></td>
        <td class="text-nowrap" title="{{ $i->project->name }}"><span class="wo-code">{{ $i->project->code ?: \Illuminate\Support\Str::limit($i->project->name, 18) }}</span>@if($i->project->pi_name) <div class="small text-secondary">PI: {{ \Illuminate\Support\Str::limit($i->project->pi_name, 22) }}</div> @endif</td>
        <td class="text-nowrap">{{ $i->month->format('M Y') }}</td>
        {{-- How many employees the bill is worked out for; click to see them (owner, 22 Nov 2026). --}}
        <td class="text-center"><x-names-pop class="n-full" :title="'Staff on '.$i->invoice_no"
          :items="$i->lines->map(fn ($l) => ['text' => $l->employee_name, 'sub' => $l->designation.' · '.rtrim(rtrim(number_format((float) $l->paid_days, 1, '.', ''), '0'), '.').' days'])">{{ $i->lines_count }}</x-names-pop></td>
        <td class="num">{{ $money($i->wages) }}</td><td class="num">{{ $money($i->epf) }}</td><td class="num">{{ $money($i->esic) }}</td>
        <td class="num">{{ $money($i->service_charge) }}</td><td class="num">{{ $money($i->taxable) }}</td>
        <td class="num">{{ $money($i->cgst) }}</td><td class="num">{{ $money($i->sgst) }}</td>@if($igst)<td class="num">{{ $money($i->igst) }}</td>@endif
        <td class="num fw-semibold">{{ $money($i->rounded_total) }}</td>
        <td class="text-nowrap"><x-status :value="$i->status" />@if($i->tax_invoice_id) <div class="small"><a href="{{ route('tax-invoices.show', $i->tax_invoice_id) }}">In tax invoice</a></div>@endif</td>@if($apOn)<td><x-approval-badge type="sub_bill" :subject="$i" /></td>@endif</tr>
    @empty
      <tr><td colspan="{{ $cols }}" class="text-center text-secondary py-4">No bills match. Bills appear here after you click <b>Make bill</b> on a locked month.</td></tr>
    @endforelse
    @if($openGroup)
      @include('invoices._group-total', ['bill' => $openGroup, 't' => $contractTotals[$openGroup->gem_contract_id] ?? null])
    @endif
    </tbody>
    @if($grandTotal && $grandTotal->bills)
    <tfoot><tr class="bills-grand">
      <td colspan="3">Total of all {{ $grandTotal->bills }} {{ \Illuminate\Support\Str::plural('sub-bill', $grandTotal->bills) }} listed{{ request('month') ? ' for '.\Carbon\CarbonImmutable::parse(request('month').'-01')->format('F Y') : '' }}</td>
      <td class="text-center">{{ (int) $grandTotal->staff }}</td><td class="num">{{ $money($grandTotal->wages) }}</td><td class="num">{{ $money($grandTotal->epf) }}</td><td class="num">{{ $money($grandTotal->esic) }}</td>
      <td class="num">{{ $money($grandTotal->service_charge) }}</td><td class="num">{{ $money($grandTotal->taxable) }}</td>
      <td class="num">{{ $money($grandTotal->cgst) }}</td><td class="num">{{ $money($grandTotal->sgst) }}</td>@if($igst)<td class="num">{{ $money($grandTotal->igst) }}</td>@endif
      <td class="num">{{ $money($grandTotal->billed) }}</td><td></td>@if($apOn)<td></td>@endif</tr></tfoot>
    @endif
  </table></div></div>
  {{-- Month bill: all the month's tax invoices of an agency in one sheet (owner, 22 Nov 2026). --}}
  @can('billing')
  @if($invoices->isNotEmpty())
    @php($mbMonth = request('month') ? substr((string) request('month'), 0, 7) : $invoices->max(fn ($x) => $x->month->format('Y-m')))
    @php($mbAgencies = $agencyId ? $agencies->where('id', $agencyId) : $agencies->whereIn('id', $invoices->pluck('agency_id')->unique()))
    <div class="d-flex flex-wrap gap-2 align-items-center mt-3 month-bill-buttons">
      @foreach($mbAgencies as $a)
        <a class="btn wo-btn-report" href="{{ route('month-bill.show', ['agency' => $a->id, 'month' => $mbMonth]) }}"><i class="bi bi-journal-text me-1"></i>Show {{ \Carbon\CarbonImmutable::parse($mbMonth.'-01')->format('F Y') }} month bill{{ $mbAgencies->count() > 1 ? ' – '.$a->name : '' }}</a>
        <a class="btn wo-btn-pdf" href="{{ route('month-bill.sub-bills', ['agency' => $a->id, 'month' => $mbMonth]) }}" target="_blank"><i class="bi bi-table me-1"></i>Sub-bills statement (PDF){{ $mbAgencies->count() > 1 ? ' – '.$a->code : '' }}</a> <x-word-button :href="route('month-bill.sub-bills', ['agency' => $a->id, 'month' => $mbMonth])" label="Sub-bills statement (Word){{ $mbAgencies->count() > 1 ? ' – '.$a->code : '' }}" />
      @endforeach
      <a class="btn wo-btn-report" href="{{ route('post-summary.show', array_filter(['month' => $mbMonth, 'contract' => request()->integer('contract') ?: null])) }}"><i class="bi bi-diagram-3 me-1"></i>Post-wise summary for GeM (Excel / PDF)</a>
      <span class="small text-secondary">All tax invoices of the month in one sheet, one row per work order, with PDF. Post-wise summary: work order → sub-bill → post.</span>
    </div>
  @endif
  @endcan
  <div class="mt-3">{{ $invoices->links() }}</div>
  </div>
  <script>
    (function () {
      // Agency narrows clients; agency and client narrow contracts; contract narrows projects.
      const agency = document.getElementById('f-agency'), client = document.getElementById('f-client'),
            contract = document.getElementById('f-contract'), project = document.getElementById('f-project');
      function narrow(select, test) {
        [...select.options].forEach(o => { if (o.value) { o.hidden = o.disabled = !test(o); } });
        if (select.selectedOptions[0] && select.selectedOptions[0].disabled) select.value = '';
      }
      function update() {
        narrow(client, o => !agency.value || o.dataset.agency === agency.value);
        const fits = o => (!agency.value || o.dataset.agency === agency.value) && (!client.value || o.dataset.client === client.value);
        narrow(contract, fits);
        narrow(project, o => fits(o) && (!contract.value || o.dataset.contract === contract.value));
      }
      [agency, client, contract].forEach(el => el.addEventListener('change', update)); update();
    })();
  </script>
</x-layouts.app>
