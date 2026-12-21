<x-layouts.app title="Bank Letter" crumb="Operations / <span class='text-danger'>Bank Letter</span>" :quiet-title="true">
  {{-- Work Orders style (owner, 26 Nov 2026): heading, figure boxes and a filter bar; the letter table below is unchanged. --}}
  <div class="wo">
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-bank"></i></div>
    <div class="me-auto"><h1>Bank Letter</h1>
      <p>One salary transfer letter for all the agency's employees of the month, on its own letterhead, plus the NEFT file for the bank's bulk upload (other-bank accounts only; SBI accounts are in the letter's SBI list). Net pay as on the salary payout sheet.</p></div>
  </div>

  @if($letter && $all->isNotEmpty())
    @php($rsK = fn (int $paise) => inr($paise / 100, true))
    <div class="wo-kpis">
      <button type="button" class="wo-kpi k-blue bl-filter active" data-bl-show="all" title="Show all employees"><i class="bi bi-people"></i><div><div class="l">Employees in the letter</div><div class="v">{{ $letter['sbi']->count() + $letter['neft']->count() }}</div></div></button>
      <button type="button" class="wo-kpi k-violet bl-filter" data-bl-show="sbi" title="Show the SBI list only"><i class="bi bi-bank2"></i><div><div class="l">SBI accounts ({{ $letter['sbi']->count() }})</div><div class="v" style="font-size:1.2rem">{{ $rsK((int) $letter['sbi']->sum('net')) }}</div></div></button>
      <button type="button" class="wo-kpi k-green bl-filter" data-bl-show="neft" title="Show the NEFT list only"><i class="bi bi-arrow-left-right"></i><div><div class="l">Other banks, NEFT ({{ $letter['neft']->count() }})</div><div class="v" style="font-size:1.2rem">{{ $rsK((int) $letter['neft']->sum('net')) }}</div></div></button>
      <button type="button" class="wo-kpi k-amber bl-filter" data-bl-show="all" title="Show the total list (SBI + NEFT)"><i class="bi bi-currency-rupee"></i><div><div class="l">Total to be debited</div><div class="v" style="font-size:1.2rem">{{ $rsK($letter['total']) }}</div></div></button>
      @if($letter['missing']->isNotEmpty())
        <button type="button" class="wo-kpi k-red bl-filter" data-bl-show="missing" title="Show the staff whose bank details are missing"><i class="bi bi-exclamation-triangle"></i><div><div class="l">Bank details missing</div><div class="v">{{ $letter['missing']->count() }}</div></div></button>
      @else
        <div class="wo-kpi k-red"><i class="bi bi-exclamation-triangle"></i><div><div class="l">Bank details missing</div><div class="v">0</div></div></div>
      @endif
    </div>
  @endif

  <form method="get" class="wo-bar" action="{{ route('bank-letters.index') }}">
    <div class="wo-pick"><span>Month</span><x-month-picker :value="$month->format('Y-m')" required /></div>
    <label class="wo-pick" for="f-agency"><span>Agency</span>
      <select id="f-agency" name="agency" class="form-select" required><option value="">Choose agency</option>@foreach($agencies as $a)<option value="{{ $a->id }}" @selected($agency?->id === $a->id)>{{ $a->name }}</option>@endforeach</select></label>
    <label class="wo-pick" for="f-client"><span>Client</span>
      <select id="f-client" name="client" class="form-select"><option value="">All clients</option>@foreach($clients as $c)<option value="{{ $c->id }}" data-agency="{{ $c->agency_id }}" @selected($filters['client'] === $c->id)>{{ $c->name }}</option>@endforeach</select></label>
    <label class="wo-pick" for="f-contract"><span>Work order</span>
      <select id="f-contract" name="contract" class="form-select"><option value="">All work orders</option>@foreach($contracts as $k)<option value="{{ $k->id }}" data-agency="{{ $k->agency_id }}" data-client="{{ $k->client_id }}" @selected($filters['contract'] === $k->id)>{{ $k->pickLabel() }}</option>@endforeach</select></label>
    <label class="wo-pick" for="f-project"><span>Project</span>
      <select id="f-project" name="project" class="form-select"><option value="">All projects</option>@foreach($projects as $pp)<option value="{{ $pp->id }}" data-agency="{{ $pp->contract->agency_id }}" data-client="{{ $pp->contract->client_id }}" data-contract="{{ $pp->gem_contract_id }}" @selected($filters['project'] === $pp->id)>{{ $pp->label() }}</option>@endforeach</select></label>
    <x-extra-filters :show="['pi']" />
    @if($agency)
      {{-- Salary batch (owner, 21 Dec 2026): one SBI DCR / NEFT batch marked paid below, or the projects not yet paid. --}}
      <label class="wo-pick filter-batch" for="f-batch"><span>Salary batch</span>
        <select id="f-batch" name="batch" class="form-select"><option value="">All</option>
          <option value="none" @selected($filters['batch'] === 'none')>Not yet paid</option>
          {{-- By the bank's batch number (owner, 21 Dec 2026): one SBI DCR / NEFT batch may cover several entries below. --}}
          @foreach($batchRefs ?? [] as $g)
            <option value="ref:{{ $g['ref'] }}" @selected(\App\Services\Payroll\SalaryLock::normRef(substr((string) $filters['batch'], 4)) === \App\Services\Payroll\SalaryLock::normRef($g['ref']) && str_starts_with((string) $filters['batch'], 'ref:'))>{{ implode(' / ', $g['kinds']) }} batch {{ $g['ref'] }} · {{ $g['payments']->count() }} {{ $g['payments']->count() === 1 ? 'entry' : 'entries' }} · {{ $g['projects'] }} projects · {{ $g['employees'] }} staff · {{ inr($g['total_paise'] / 100, true) }}</option>
          @endforeach
          @if(ctype_digit((string) $filters['batch']))<option value="{{ $filters['batch'] }}" selected>Entry #{{ $filters['batch'] }}</option>@endif</select></label>
    @endif
    <button class="btn wo-btn-primary">Show employees</button>
    @if(array_filter($filters))<a class="btn btn-link px-1" href="{{ route('bank-letters.index', ['agency' => $agency?->id, 'month' => $month->format('Y-m')]) }}">Clear</a>@endif
  </form>
  @if($agency && array_filter($filters))
    <div class="small text-secondary mb-2"><i class="bi bi-funnel me-1"></i>Only the projects of the chosen
      {{ collect(['client' => 'client', 'contract' => 'work order', 'project' => 'project', 'pi' => 'Project In-charge', 'batch' => 'salary batch'])->filter(fn ($l, $k) => $filters[$k])->implode(' / ') }}
      are in the letter and the files below.</div>
  @endif
  <script>
    (function () {
      // Agency narrows clients; agency and client narrow work orders; work order narrows projects (as on the Sub-bills page).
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

  @if($agency && $all->isNotEmpty())
  @include('partials.approval-box', ['type' => 'payout', 'subject' => ['agency' => $agency, 'month' => $month], 'sendAction' => route('approvals.send.payout'),
    'sendFields' => ['agency' => $agency->id, 'month' => $month->format('Y-m')], 'canSend' => auth()->user()->can('view-bank-details')])
  @endif
  @if($agency && $all->isNotEmpty() && isset($salaryBatches))
    {{-- Salary paid project-wise / work order-wise (owner, 14 Dec 2026): mark the projects chosen above paid after the
         transfer; they lock and their wage slips open. Each batch can be reopened by a Super Admin. --}}
    @php($slipQ = array_filter(['agency' => $agency->id, 'month' => $month->format('Y-m'), 'contract' => $filters['contract'], 'project' => $filters['project']]))
    @php($chosenPaid = collect($chosen)->filter(fn ($id) => in_array((int) $id, $salaryPaidIds, true))->count())
    <div class="wo-card mb-3 sp-card {{ $salaryToMark->isEmpty() && $chosenPaid ? 'sp-paid' : '' }}">
      <div class="d-flex align-items-center flex-wrap gap-2 px-3 pt-3 pb-2">
        <h2 class="h6 fw-bold m-0"><i class="bi bi-cash-stack me-1"></i>Salary payment · {{ $month->format('F Y') }}</h2>
        <span class="badge {{ $salaryToMark->isEmpty() && $chosenPaid ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $chosenPaid }} of {{ count($chosen) }} projects in the letter paid</span>
        {{-- Wage slips as soon as the bank letter data is ready, before and after the salary is locked (owner, 14 Dec 2026). --}}
          <span class="ms-auto d-flex gap-2">
            <a class="btn btn-sm wo-btn-pdf" href="{{ route('wage-register.slips', $slipQ) }}" target="_blank"><i class="bi bi-file-earmark-pdf me-1"></i>Wage slips (PDF)</a>
            <x-word-button :href="route('wage-register.slips', $slipQ)" label="Wage slips (Word)" :small="true" />
            <a class="btn btn-sm wo-btn-blue" href="{{ route('wage-register.show', $slipQ) }}"><i class="bi bi-journal-text me-1"></i>Register of wages</a>
          </span>
      </div>
      <div class="px-3 pb-3">
        @foreach($salaryBatches as $sp)
          <div @class(['sp-batch small py-2', 'sp-reopened' => ! $sp->isPaid()])>
            <div class="d-flex flex-wrap align-items-start gap-2">
              <div class="me-auto">
                @if($sp->isPaid())<span class="badge text-bg-success me-1">Paid · locked</span>@else<span class="badge text-bg-warning me-1">Reopened</span>@endif
                <b>{{ $sp->instrument() }}</b> · {{ $sp->employees }} {{ $sp->employees === 1 ? 'employee' : 'employees' }} · {{ inr($sp->total_paise / 100, true) }}
                @if($sp->isPaid() && ($sp->sbi_reference || $sp->neft_reference))<a class="ms-1 small" href="{{ route('bank-letters.index', ['agency' => $agency->id, 'month' => $month->format('Y-m'), 'batch' => 'ref:'.($sp->sbi_reference ?: $sp->neft_reference), 'client' => '', 'contract' => '']) }}"><i class="bi bi-funnel"></i> Show this batch</a>@endif
                <div class="text-secondary">{{ $sp->scope }}@if($sp->remarks) · {{ $sp->remarks }}@endif · marked by {{ $sp->markedBy?->name ?? '—' }}
                  @if($sp->proof_path) · <a href="{{ route('salary-payments.proof', $sp) }}"><i class="bi bi-paperclip"></i>{{ $sp->proof_name ?: 'proof' }}</a>@endif
                  @if(! $sp->isPaid()) · reopened {{ $sp->reopened_at?->timezone('Asia/Kolkata')->format('d.m.Y H:i') }}: {{ $sp->reopen_reason }}@endif</div>
              </div>
              @if($sp->isPaid() && \App\Services\Approvals\Approvals::canApprove(auth()->user()))
                <form method="post" action="{{ route('salary-payments.reopen', $sp) }}" class="d-flex gap-2" onsubmit="return confirm('Reopen this salary payment? Its projects\' attendance and bills of {{ $month->format('F Y') }} can then be changed again.')">@csrf
                  <input name="reason" class="form-control form-control-sm" style="min-width:220px" placeholder="Reason (at least 5 letters)" required minlength="5">
                  <button class="btn btn-sm btn-outline-danger text-nowrap">Reopen</button>
                </form>
              @endif
            </div>
          </div>
        @endforeach

        @if($salaryToMark->isNotEmpty())
          @can('maker-change')
          <form method="post" action="{{ route('salary-payments.store') }}" enctype="multipart/form-data" class="row g-2 align-items-end mt-1"
            onsubmit="return confirm('Mark the salary for {{ $month->format('F Y') }} paid for {{ $salaryToMark->count() }} project(s)? Their attendance and bills will be locked for changes.')">@csrf
            <input type="hidden" name="agency" value="{{ $agency->id }}"><input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
            @foreach($salaryToMark as $s)<input type="hidden" name="projects[]" value="{{ $s->project_id }}">@endforeach
            {{-- Two even rows (owner, 14 Dec 2026): payment details, then proof, remarks and the button. --}}
            <div class="col-12">
              <div class="sp-summary small">
                <span><b>To mark paid now:</b> {{ $salaryToMark->count() }} {{ $salaryToMark->count() === 1 ? 'project' : 'projects' }}</span>
                <span class="sp-sep">·</span><span>{{ $salaryToMarkLetter['sbi']->count() + $salaryToMarkLetter['neft']->count() }} employees</span>
                <span class="sp-sep">·</span><span class="fw-semibold">{{ inr($salaryToMarkLetter['total'] / 100, true) }}</span>
                <details class="sp-projects"><summary>show projects</summary>
                  <div class="d-flex flex-wrap gap-1 mt-1">@foreach($salaryToMark as $s)<span class="wo-code">{{ $s->project->code }}</span>@endforeach</div>
                  <div class="text-secondary mt-1">To pay one work order or project, choose it in the filters above (Work order / Project / Choose projects).</div>
                </details>
              </div>
            </div>
            {{-- All on one line (owner, 21 Dec 2026): date, mode, SBI and NEFT references, proof, remarks, button. --}}
            <div class="col-12"><div class="sp-line">
            <div class="sp-cell"><label class="form-label sp-label">Paid on <span class="text-success fw-normal" id="sp-paid-said"></span></label>
              <input type="date" name="paid_on" id="sp-paid-on" class="form-control form-control-sm" data-no-said value="{{ old('paid_on', now()->timezone('Asia/Kolkata')->toDateString()) }}" max="{{ now()->timezone('Asia/Kolkata')->toDateString() }}" required></div>
            <div class="sp-cell"><label class="form-label sp-label">Paid by</label>
              <select name="mode" class="form-select form-select-sm">@foreach(\App\Models\SalaryPayment::MODES as $k => $l)<option value="{{ $k }}" @selected(old('mode', 'mixed') === $k)>{{ $l }}</option>@endforeach</select></div>
            <div class="sp-cell"><label class="form-label sp-label">SBI reference <span class="text-secondary fw-normal">({{ $salaryToMarkLetter['sbi']->count() }} staff)</span></label>
              <input name="sbi_reference" class="form-control form-control-sm" value="{{ old('sbi_reference') }}" maxlength="80" placeholder="DCR batch no." list="sbiRefs" autocomplete="off" title="The same SBI batch number can be entered again for other projects, work orders or clients paid in that batch; pick it from the list.">
              <datalist id="sbiRefs">@foreach($recentRefs['sbi'] ?? [] as $r)<option value="{{ $r }}">@endforeach</datalist></div>
            <div class="sp-cell"><label class="form-label sp-label">NEFT reference <span class="text-secondary fw-normal">({{ $salaryToMarkLetter['neft']->count() }} staff)</span></label>
              <input name="neft_reference" class="form-control form-control-sm" value="{{ old('neft_reference') }}" maxlength="80" placeholder="UTR / batch no." list="neftRefs" autocomplete="off">
              <datalist id="neftRefs">@foreach($recentRefs['neft'] ?? [] as $r)<option value="{{ $r }}">@endforeach</datalist></div>
            <div class="sp-cell"><label class="form-label sp-label">Proof <span class="text-secondary fw-normal">(optional)</span></label>
              <input type="file" name="proof" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png"></div>
            <div class="sp-cell sp-wide"><label class="form-label sp-label">Remarks <span class="text-secondary fw-normal">(optional)</span></label>
              <input name="remarks" class="form-control form-control-sm" value="{{ old('remarks') }}" maxlength="500"></div>
            <div class="sp-cell sp-go"><button class="btn wo-btn-primary btn-sm w-100 sp-submit"><i class="bi bi-check2-circle me-1"></i>Mark salary paid and lock</button></div>
            </div></div>
            <script>
              (function () { // the date in words beside the label, so 12/01 cannot be read as 1 December by mistake
                const i = document.getElementById('sp-paid-on'), o = document.getElementById('sp-paid-said');
                const say = () => { const d = i.value ? new Date(i.value + 'T00:00:00') : null;
                  o.textContent = d && !isNaN(d) ? '= ' + d.toLocaleDateString('en-IN', {weekday: 'short', day: '2-digit', month: 'short', year: 'numeric'}) : ''; };
                i.addEventListener('input', say); say();
              })();
            </script>
            <div class="col-12 small text-secondary">Wage slips can be printed now (buttons above); after marking paid they also show the date paid and the references. The chosen projects' attendance and bills are then locked.</div>
          </form>
          @else
            <div class="small text-secondary">The Accounts login or a Super Admin marks the salary paid after the bank transfer.</div>
          @endcan
        @elseif($salaryBatches === [])
          <div class="small text-secondary">No projects to mark.</div>
        @else
          <div class="small text-success"><i class="bi bi-check-circle me-1"></i>Every project in the letter above is marked paid.</div>
        @endif
        @if($pending->isNotEmpty())
          <div class="small text-secondary mt-1"><i class="bi bi-info-circle me-1"></i>Attendance not approved yet (mark later, on its own): {{ $pending->map(fn ($s) => $s->project->code)->implode(', ') }}.</div>
        @endif
      </div>
    </div>
  @endif
  @if($letter)
    @php($rs = fn (int $paise) => inr($paise / 100, true))
    @if($pending->isNotEmpty())
      <div class="alert alert-warning small"><b>Not included – attendance not locked yet:</b> {{ $pending->map(fn ($s) => $s->project->name.' ('.$s->project->code.')')->implode(', ') }}. Lock those months on the Attendance page to include their staff.</div>
    @endif
    @if($all->isEmpty())
      <div class="wo-empty">No locked attendance for {{ $agency->name }} in {{ $month->format('F Y') }}@if(array_filter($filters)) for the chosen filter @endif.</div>
    @else
    <form method="get" action="{{ route('bank-letters.pdf') }}" target="_blank" class="wo-card mb-3">
      <input type="hidden" name="agency" value="{{ $agency->id }}"><input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
      <div class="d-flex align-items-center flex-wrap gap-2 px-3 pt-3 pb-2"><h2 class="h5 fw-bold m-0">{{ $agency->name }} · {{ $month->format('F Y') }}</h2>
        <span class="small text-secondary">{{ $letter['sbi']->count() + $letter['neft']->count() }} employees · total <b>{{ $rs($letter['total']) }}</b></span></div>
      {{-- All file buttons in one row under the heading (owner, 4 Dec 2026); on a narrow screen the row scrolls sideways. --}}
      <div class="d-flex flex-nowrap align-items-center gap-2 px-3 pb-2 overflow-auto bl-actions">
        @php($payoutOk = \App\Services\Approvals\Approvals::canApprove(auth()->user()) || $all->every(fn ($s) => app(\App\Services\Approvals\Approvals::class)->payoutClearedFor($s)))
        <button class="btn wo-btn-pdf" @disabled(! $payoutOk) title="{{ $payoutOk ? '' : 'The owner must approve this month\'s salary payout first' }}"><i class="bi bi-file-earmark-pdf me-1"></i>Bank letter PDF</button>
        @canany(['billing', 'manage-masters'])<button class="btn wo-btn-word" name="format" value="word" formtarget="_self" @disabled(! $payoutOk)><i class="bi bi-file-earmark-word me-1"></i>Bank letter (Word)</button>@endcanany
        <button class="btn wo-btn-excel" formaction="{{ route('bank-letters.excel') }}" formtarget="_self" @disabled(! $payoutOk)><i class="bi bi-file-earmark-excel me-1"></i>Excel</button>
        {{-- NEFT intimation file in the bank's bulk upload layout (owner, 26 Nov 2026). --}}
        {{-- DCR file: SBI accounts for the bank's bulk upload, in the owner's sheet layout (owner, 4 Dec 2026). --}}
        <button class="btn wo-btn-excel" formaction="{{ route('bank-letters.dcr-excel') }}" formtarget="_self" @disabled(! $payoutOk || $letter['sbi']->isEmpty()) title="Bulk upload sheet for SBI accounts ({{ $letter['sbi']->count() }}): sn, corp acct no, product code (DCR), benf name, benf acct no, Amount, remarks"><i class="bi bi-file-earmark-excel me-1"></i>DCR file (Excel)</button>
        <button class="btn wo-btn-excel" formaction="{{ route('bank-letters.neft-excel') }}" formtarget="_self" @disabled(! $payoutOk || $letter['neft']->isEmpty()) title="Bulk upload sheet for the bank, other-bank (NEFT) accounts only ({{ $letter['neft']->count() }}); SBI accounts are paid through the bank letter"><i class="bi bi-file-earmark-excel me-1"></i>NEFT file (Excel)</button>
        <button class="btn wo-btn-pdf" formaction="{{ route('bank-letters.neft-pdf') }}" formtarget="_blank" @disabled(! $payoutOk || $letter['neft']->isEmpty())><i class="bi bi-file-earmark-pdf me-1"></i>NEFT file (PDF)</button>
        @canany(['billing', 'manage-masters'])<button class="btn wo-btn-word" formaction="{{ route('bank-letters.neft-pdf') }}" name="format" value="word" formtarget="_self" @disabled(! $payoutOk || $letter['neft']->isEmpty())><i class="bi bi-file-earmark-word me-1"></i>NEFT file (Word)</button>@endcanany</div>
      {{-- Project choice kept in a pop-up so the long names don't fill the page (owner, 4 Dec 2026). --}}
      @php($inLetter = $all->filter(fn ($s) => in_array($s->project_id, $chosen)))
      @php($leftOut = $all->reject(fn ($s) => in_array($s->project_id, $chosen)))
      <div class="px-3 pt-1 pb-2 small d-flex align-items-center flex-wrap gap-2 bl-projects"><b>Projects in the letter:</b>
        @if($leftOut->isEmpty())
          <span>all {{ $all->count() }} included</span>
        @else
          <span class="badge text-bg-warning">{{ $inLetter->count() }} of {{ $all->count() }} projects included</span>
          <span class="text-secondary">left out: {{ $leftOut->map(fn ($s) => $s->project->code)->implode(', ') }}</span>
        @endif
        <button type="button" class="btn btn-sm wo-btn-blue" data-bs-toggle="modal" data-bs-target="#projectsModal"><i class="bi bi-list-check me-1"></i>Choose projects</button>
        @foreach($all as $s)
          <input type="hidden" name="projects[]" value="{{ $s->project_id }}" @disabled(! in_array($s->project_id, $chosen))>
        @endforeach
      </div>
      {{-- Clicking a figure box above shows only that list (owner, 4 Dec 2026); display only, the letter and files keep everyone. --}}
      <div class="px-3 pb-2 small bl-showing" hidden><i class="bi bi-funnel me-1"></i>Showing <b class="bl-showing-what"></b> only (the letter and files still have everyone). <a href="#" class="bl-show-all">Show all</a></div>
      <div class="table-responsive bl-table"><table class="table align-middle wo-table mb-0">
        <thead><tr><th>Emp ID</th><th>Employee (name as per bank)</th><th>Project</th><th>Bank</th><th>Account no.</th><th>IFSC</th><th class="num" title="₹ a month taken from the net salary (Employee → EPF, ESIC and TDS). Change it here and press ✓">Admin charges</th><th class="num">Net salary</th><th>Paid by</th><th class="text-center">Wage slip</th></tr></thead>
        <tbody>
        {{-- SBI accounts first, then other banks by NEFT, as in the letter (owner, 4 Dec 2026). --}}
        @php($adminWait = \App\Services\Approvals\StaffChanges::pendingField($letter['sbi']->concat($letter['neft'])->map(fn ($l) => $l['employee']->id), 'admin_charges'))
        @php($bankWait = \App\Services\Approvals\StaffChanges::pendingBank($letter['sbi']->concat($letter['neft'])->concat($letter['missing'])->map(fn ($l) => $l['employee']->id)))
        @foreach(['sbi' => 'A. SBI accounts', 'neft' => 'B. Other banks by NEFT'] as $part => $heading)
          @continue($letter[$part]->isEmpty())
          <tr class="table-light" data-part="{{ $part }}"><td colspan="10" class="fw-semibold">{{ $heading }} ({{ $letter[$part]->count() }})</td></tr>
          @foreach($letter[$part] as $l)
            @php($e = $l['employee'])
            @php($isSbi = $part === 'sbi')
            @php($w = $bankWait[$e->id] ?? [])
            @php($hl = fn (array $fields) => array_intersect_key($w, array_flip($fields)) ? 'bank-pending' : '')
            <tr data-part="{{ $part }}"><td class="mono">{{ $e->emp_code }}</td><td class="{{ $hl(['account_holder']) }}">{{ $e->account_holder ?: $e->name }}</td><td class="mono small">{{ $l['project']->code }}</td>
              <td class="small {{ $hl(['bank_name']) }}">{{ $e->bank_name }}</td><td class="mono {{ $hl(['account_number']) }}">{{ $e->account_number }}</td><td class="mono {{ $hl(['ifsc', 'pay_by_neft']) }}">{{ $isSbi ? ($e->ifsc ?: '—') : $e->ifsc }}</td>
              {{-- Admin charges right here (owner, 21 Dec 2026): seen and changed at once; a change waits for owner approval like other pay changes. --}}
              @php($admWait = $adminWait[$e->id] ?? null)
              <td class="num text-nowrap {{ $admWait !== null ? 'bank-pending' : '' }}">@can('manage-masters')<span class="d-inline-flex align-items-center gap-1">
                  <input type="number" step="0.01" min="0" form="adm-{{ $e->id }}" name="admin_charges" value="{{ (float) $e->admin_charges ? rtrim(rtrim((string) $e->admin_charges, '0'), '.') : 0 }}" class="form-control form-control-sm text-end bl-adm" style="width:5.5rem" aria-label="Admin charges of {{ $e->name }}">
                  <button type="submit" form="adm-{{ $e->id }}" class="btn btn-sm wo-btn-blue py-0 px-2" title="Save admin charges of {{ $e->name }}">✓</button></span>
                @else{{ (float) $e->admin_charges ? $rs((int) round((float) $e->admin_charges * 100)) : '–' }}@endcan
                @if(($l['admin'] ?? 0) > 0)<div class="small text-secondary">deducted {{ $rs($l['admin']) }}</div>@endif
                @if($admWait !== null)<div class="small">waiting: ₹{{ rtrim(rtrim((string) $admWait, '0'), '.') }}</div>@endif</td>
              <td class="num">{{ $rs($l['net']) }}</td>
              <td class="text-nowrap"><span class="badge {{ $isSbi ? 'text-bg-primary' : 'text-bg-secondary' }}">{{ $isSbi ? 'SBI' : 'NEFT' }}</span>
                @if(! $isSbi && \App\Services\Payroll\BankLetter::isSbiSponsored($e->ifsc))<span class="small text-secondary ms-1" title="IFSC starting SBIN0RR: a Grameen (regional rural) bank sponsored by SBI">Grameen</span>@endif
                {{-- IFSC starts with SBIN but the account is with another bank: move it to the NEFT file (or back). --}}
                @can('manage-masters')@if(\App\Services\Payroll\BankLetter::hasSbinIfsc($e) && ! \App\Services\Payroll\BankLetter::isSbiSponsored($e->ifsc))
                  <button type="submit" form="neft-{{ $e->id }}" class="btn btn-sm py-0 px-2 ms-1 {{ $isSbi ? 'wo-btn-blue' : 'btn-outline-secondary' }}"
                    title="{{ $isSbi ? 'IFSC starts with SBIN but the account is with another bank: pay by NEFT' : 'Back to the SBI list' }}" onclick="return confirm('{{ $isSbi ? 'Pay '.$e->emp_code.' by NEFT (account with another bank)?' : 'Pay '.$e->emp_code.' through SBI again?' }}')">{{ $isSbi ? 'Pay by NEFT' : 'SBI' }}</button>
                @endif
                <button type="submit" form="hand-{{ $e->id }}" class="btn btn-sm btn-outline-warning py-0 px-2 ms-1" title="Pay {{ $e->name }} by hand (cash) instead of the bank" onclick="return confirm('Pay {{ $e->emp_code }} by hand (cash)? They leave the SBI / NEFT list and files.')">By hand</button>
                @endcan</td>
              {{-- This employee's wage slip of the month, to open and print (owner, 14 Dec 2026). --}}
              <td class="text-center text-nowrap">@can('billing')<a class="btn btn-sm wo-btn-pdf py-0 px-2" href="{{ route('wage-register.slips', ['agency' => $agency->id, 'month' => $month->format('Y-m'), 'employee' => $e->id]) }}" target="_blank" title="Wage slip of {{ $e->name }}, {{ $month->format('M Y') }} (PDF, to print)"><i class="bi bi-file-earmark-pdf me-1"></i>Slip</a>@endcan</td></tr>
            @if($w)<tr class="bank-pending-row" data-part="{{ $part }}"><td></td><td colspan="9" class="pt-0 border-top-0"><x-bank-pending :changes="$w" class="mt-0" /></td></tr>@endif
          @endforeach
        @endforeach
        </tbody>
        <tfoot>
          <tr data-part="sbi"><td colspan="7">SBI ({{ $letter['sbi']->count() }})</td><td class="num">{{ $rs((int) $letter['sbi']->sum('net')) }}</td><td></td><td></td></tr>
          <tr data-part="neft"><td colspan="7">Other banks by NEFT ({{ $letter['neft']->count() }})</td><td class="num">{{ $rs((int) $letter['neft']->sum('net')) }}</td><td></td><td></td></tr>
          <tr class="fw-bold" data-part="total"><td colspan="7">Total to be debited</td><td class="num">{{ $rs($letter['total']) }}</td><td></td><td></td></tr>
        </tfoot>
      </table></div>
      @if(($letter['hand'] ?? collect())->isNotEmpty())
        <div class="alert alert-secondary small m-3 bl-hand"><b>C. Paid by hand (cash)</b> – {{ $letter['hand']->count() }} {{ \Illuminate\Support\Str::plural('employee', $letter['hand']->count()) }}, total <b>{{ inr($letter['handTotal'] / 100, true) }}</b>; not in the SBI / NEFT lists, files or the letter total:
          {{ $letter['hand']->map(fn ($l) => $l['employee']->emp_code.' '.$l['employee']->name.' ('.inr($l['net'] / 100, true).')')->implode('; ') }}
          <div class="mt-1">@foreach($letter['hand'] as $l)<span class="d-inline-flex gap-1 me-2 mb-1"><a class="btn btn-sm wo-btn-pdf py-0" target="_blank" href="{{ route('wage-register.slips', ['agency' => $agency->id, 'month' => $month->format('Y-m'), 'employee' => $l['employee']->id]) }}">Slip {{ $l['employee']->emp_code }}</a>@can('manage-masters')<button type="submit" form="hand-{{ $l['employee']->id }}" class="btn btn-sm wo-btn-blue py-0" title="Pay {{ $l['employee']->name }} through the bank again (SBI or NEFT from the bank details)" onclick="return confirm('Pay {{ $l['employee']->emp_code }} through the bank again?')">Bank</button>@endcan</span>@endforeach</div></div>
      @endif
      @if($letter['missing']->isNotEmpty())
        <div class="alert alert-danger small m-3 bl-missing"><b>Bank details missing</b> – not in the letter until added on the employee: {{ $letter['missing']->map(fn ($l) => $l['employee']->emp_code.' '.$l['employee']->name.' ('.inr($l['net'] / 100, true).')'.(isset($bankWait[$l['employee']->id]) ? ' – bank details waiting for approval' : ''))->implode('; ') }}</div>
      @endif
      @unless($agency->bank_corp_id && $agency->bank_corp_name && $agency->bank_account_no && $agency->bank_address_code)
        <div class="alert alert-warning small m-3">The NEFT file needs the agency's <b>corporate ID, corporate name, account number and address code</b> (as given by the bank); missing ones stay blank in the file. Add them under <a href="{{ route('agencies.edit', $agency) }}">Agencies → Edit → Bank salary upload</a>.</div>
      @endunless
      @unless($agency->bank_account_no && $agency->bank_name)
        <div class="alert alert-warning small m-3">The agency's own bank (name, branch, account no.) is not filled in, so the letter shows blanks. Add it under <a href="{{ route('agencies.edit', $agency) }}">Agencies → Edit</a>.</div>
      @endunless
    </form>
    @include('partials.signed-copy', ['signed' => \App\Models\SignedDocument::latestFor('bank_letter', agencyId: $agency->id, month: $month->toDateString()),
      'action' => route('bank-letters.signed'), 'hidden' => ['agency' => $agency->id, 'month' => $month->format('Y-m')]])
    <div class="mt-2"><a class="btn wo-btn-zip" href="{{ route('month-documents.zip', ['agency' => $agency->id, 'month' => $month->format('Y-m')]) }}"><i class="bi bi-file-zip me-1"></i>Download all {{ $month->format('M Y') }} PDFs (ZIP)</a>
      <span class="small text-secondary ms-2">Sub-bills, covering letters, tax invoices and this bank letter – sign them together with the DSC token.</span></div>
    @can('manage-masters')
      @foreach($letter['sbi']->concat($letter['neft'])->unique(fn ($l) => $l['employee']->id) as $l)
        <form id="adm-{{ $l['employee']->id }}" method="post" action="{{ route('employees.admin-charges', $l['employee']) }}" class="d-none">@csrf @method('PATCH')</form>
      @endforeach
      @foreach($letter['sbi']->concat($letter['neft'])->concat($letter['hand'] ?? collect())->unique(fn ($l) => $l['employee']->id) as $l)
        <form id="hand-{{ $l['employee']->id }}" method="post" action="{{ route('employees.pay-by-hand', $l['employee']) }}" class="d-none">@csrf @method('PATCH')
          <input type="hidden" name="pay_by_hand" value="{{ $l['employee']->pay_by_hand ? 0 : 1 }}"></form>
      @endforeach
      @foreach($letter['sbi']->concat($letter['neft'])->unique(fn ($l) => $l['employee']->id) as $l)
        @if(\App\Services\Payroll\BankLetter::hasSbinIfsc($l['employee']))
          <form id="neft-{{ $l['employee']->id }}" method="post" action="{{ route('employees.pay-by-neft', $l['employee']) }}" class="d-none">@csrf @method('PATCH')
            <input type="hidden" name="pay_by_neft" value="{{ $l['employee']->pay_by_neft ? 0 : 1 }}"></form>
        @endif
      @endforeach
    @endcan
    <script>
      (() => {
        const names = {sbi: 'the SBI list', neft: 'the NEFT list', missing: 'staff with bank details missing'};
        const show = (what) => {
          document.querySelectorAll('.bl-filter').forEach(b => b.classList.toggle('active', b.dataset.blShow === what));
          document.querySelectorAll('.bl-table tr[data-part]').forEach(r => {
            r.hidden = what !== 'all' && r.dataset.part !== what;
          });
          const tbl = document.querySelector('.bl-table'); if (tbl) tbl.hidden = what === 'missing';
          const note = document.querySelector('.bl-showing');
          if (note) { note.hidden = what === 'all'; note.querySelector('.bl-showing-what').textContent = names[what] || ''; }
          const miss = document.querySelector('.bl-missing');
          if (miss) { miss.classList.toggle('bl-flash', what === 'missing'); if (what === 'missing') miss.scrollIntoView({behavior: 'smooth', block: 'center'}); }
        };
        document.querySelectorAll('.bl-filter').forEach(b => b.addEventListener('click', () => show(b.dataset.blShow)));
        document.querySelector('.bl-show-all')?.addEventListener('click', e => { e.preventDefault(); show('all'); });
      })();
    </script>
    <div class="modal fade" id="projectsModal" tabindex="-1" aria-labelledby="projectsTitle" aria-hidden="true">
      <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><div><h5 class="modal-title" id="projectsTitle"><i class="bi bi-list-check me-2"></i>Projects in the letter</h5>
          <div class="small text-secondary">Untick a project to leave it out of the bank letter and files, then click <b>Update</b>. Point at a code to see the full name.</div></div>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body">
          <div class="d-flex gap-2 mb-2"><button type="button" class="btn btn-sm wo-btn-blue" data-bl-tick="1">Tick all</button><button type="button" class="btn btn-sm wo-btn-blue" data-bl-tick="0">Untick all</button></div>
          <div class="bl-proj-grid">
            @foreach($all as $s)
              <label class="form-check bl-proj" title="{{ $s->project->name }}"><input type="checkbox" class="form-check-input" name="projects[]" value="{{ $s->project_id }}" form="pick" @checked(in_array($s->project_id, $chosen))>
                <span class="mono fw-semibold">{{ $s->project->code }}</span> <span class="text-secondary bl-proj-name">{{ $s->project->name }}</span></label>
            @endforeach
          </div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" form="pick"><i class="bi bi-arrow-repeat me-1"></i>Update</button></div>
      </div></div>
    </div>
    <script>document.querySelectorAll('[data-bl-tick]').forEach(b => b.addEventListener('click', () => document.querySelectorAll('#projectsModal input[type=checkbox]').forEach(c => c.checked = b.dataset.blTick === '1')));</script>
    <form id="pick" method="get" action="{{ route('bank-letters.index') }}"><input type="hidden" name="agency" value="{{ $agency->id }}"><input type="hidden" name="month" value="{{ $month->format('Y-m') }}">@foreach(array_filter($filters) as $fk => $fv)<input type="hidden" name="{{ $fk }}" value="{{ $fv }}">@endforeach</form>
    @endif
  @elseif($agencies->count() > 1)
    <div class="wo-empty">Choose the agency and month, then click <b>Show employees</b>.</div>
  @endif
  </div>
</x-layouts.app>
