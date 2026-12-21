<x-layouts.app title="Employee Management" crumb="Masters / <span class='text-danger'>Employee Management</span>" :quiet-title="true">
  <div class="wo">
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-person-lines-fill"></i></div>
    <div class="me-auto"><h1>Employee Management – {{ \App\Support\Agency\AgencyContext::agency()?->name ?? 'Both agencies' }}</h1><p>Choose an employee to see everything about them: post, KYC, bank, statutory switches and month-wise attendance and pay.</p></div>
    <a class="btn wo-btn-blue align-self-start" href="{{ route('staff.payments') }}"><i class="bi bi-calendar3 me-1"></i>Month-wise payments</a>
  </div>
  <div class="wo-kpis">
    <div class="wo-kpi k-blue"><i class="bi bi-people"></i><div><div class="l">Total employees</div><div class="v">{{ $employees->count() }}</div></div></div>
    <div class="wo-kpi k-green"><i class="bi bi-person-check"></i><div><div class="l">Active</div><div class="v">{{ $employees->where('status', 'active')->count() }}</div></div></div>
    <div class="wo-kpi k-violet"><i class="bi bi-shield-check"></i><div><div class="l">EPF on</div><div class="v">{{ $employees->where('pf_applicable', true)->count() }}</div></div></div>
    <div class="wo-kpi k-amber"><i class="bi bi-heart-pulse"></i><div><div class="l">ESIC on</div><div class="v">{{ $employees->where('esic_applicable', true)->count() }}</div></div></div>
    <div class="wo-kpi k-red"><i class="bi bi-bank"></i><div><div class="l">Bank details missing</div><div class="v">{{ $employees->filter(fn ($e) => ! $e->bankComplete())->count() }}</div></div></div>
  </div>
  <x-employee-filters :action="route('staff.index')" :counts="$statusCounts" :leave-counts="$leaveCounts" :keep="['month' => request('month'), 'sort' => request('sort'), 'dir' => request('dir')]" />
  <form method="get" class="wo-bar">
    <div class="wo-search position-relative" style="min-width:280px"><i class="bi bi-search" style="z-index:2"></i><label class="visually-hidden" for="emp-search">Employee</label>
      {{-- Type part of the name, Emp ID, post or project: matching employees drop down; click one (or Enter) to open their details.
           The plain list below stays as the fallback when JavaScript is off. --}}
      <input id="emp-search" type="search" class="form-control d-none" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="emp-results" aria-autocomplete="list"
             placeholder="Type the employee's name or Emp ID…" value="{{ $employee ? $employee->emp_code.' · '.$employee->name : '' }}">
      <ul id="emp-results" class="list-group position-absolute w-100 shadow d-none" role="listbox" style="z-index:1050;max-height:360px;overflow-y:auto;top:100%"></ul>
      <select id="emp" name="employee" class="form-select" onchange="this.form.submit()" aria-label="Employee">
        <option value="">Choose an employee to see all their details</option>
        @foreach($employees->groupBy(fn ($e) => $e->agency?->name ?? 'No agency') as $agencyName => $list)
          <optgroup label="{{ $agencyName }}">@foreach($list as $e)<option value="{{ $e->id }}" data-agency="{{ $agencyName }}" @selected($employee?->id === $e->id)>{{ $e->emp_code }} · {{ $e->name }}{{ $e->post ? ' · '.$e->post->designation.' ('.$e->post->project->code.')' : '' }}</option>@endforeach</optgroup>
        @endforeach
      </select></div>
    <style>#emp-results .list-group-item.active .text-secondary{color:rgba(255,255,255,.85)!important}</style>
    <script>
    (() => {
      const select = document.getElementById('emp'), input = document.getElementById('emp-search'), list = document.getElementById('emp-results');
      const people = [...select.options].filter(o => o.value).map(o => ({ id: o.value, text: o.text, agency: o.dataset.agency || '', key: (o.text + ' ' + (o.dataset.agency || '')).toLowerCase() }));
      select.classList.add('d-none'); input.classList.remove('d-none');
      let shown = [], active = -1;
      const close = () => { list.classList.add('d-none'); input.setAttribute('aria-expanded', 'false'); active = -1; };
      const choose = (p) => { input.value = p.text; close(); select.value = p.id; select.form.submit(); };
      const paint = () => [...list.children].forEach((li, i) => { li.classList.toggle('active', i === active); if (i === active) li.scrollIntoView({ block: 'nearest' }); });
      const render = () => {
        const words = input.value.toLowerCase().split(/\s+/).filter(Boolean);
        const hits = people.filter(p => words.every(w => p.key.includes(w)));
        shown = hits.slice(0, 50); active = shown.length ? 0 : -1; list.innerHTML = '';
        if (!shown.length) {
          const li = document.createElement('li'); li.className = 'list-group-item small text-secondary'; li.textContent = 'No employee matches "' + input.value + '"'; list.appendChild(li);
        }
        shown.forEach((p, i) => {
          const li = document.createElement('li'); li.className = 'list-group-item list-group-item-action'; li.setAttribute('role', 'option'); li.style.cursor = 'pointer';
          li.textContent = p.text; const tag = document.createElement('span'); tag.className = 'small text-secondary ms-2'; tag.textContent = p.agency; li.appendChild(tag);
          li.addEventListener('mousedown', e => { e.preventDefault(); choose(p); }); li.addEventListener('mouseenter', () => { active = i; paint(); });
          list.appendChild(li);
        });
        if (hits.length > 50) { const li = document.createElement('li'); li.className = 'list-group-item small text-secondary'; li.textContent = (hits.length - 50) + ' more – keep typing to narrow down'; list.appendChild(li); }
        list.classList.remove('d-none'); input.setAttribute('aria-expanded', 'true'); paint();
      };
      input.addEventListener('input', render);
      input.addEventListener('focus', () => { input.select(); render(); });
      input.addEventListener('blur', () => setTimeout(close, 150));
      input.addEventListener('keydown', e => {
        if (e.key === 'ArrowDown' && shown.length) { e.preventDefault(); active = Math.min(active + 1, shown.length - 1); paint(); }
        else if (e.key === 'ArrowUp' && shown.length) { e.preventDefault(); active = Math.max(active - 1, 0); paint(); }
        else if (e.key === 'Enter') { e.preventDefault(); if (active >= 0 && shown[active]) choose(shown[active]); }
        else if (e.key === 'Escape') { close(); }
      });
    })();
    </script>
    <button class="btn wo-btn-primary">Show</button>
    @if($employee)<a class="btn btn-link px-1" href="{{ route('staff.index') }}">Clear</a>@endif
  </form>

  @if($employee)
    <div class="row g-3 mb-3">
      <div class="col-lg-6"><div class="wo-card p-3 h-100 mb-0">
        <div class="d-flex align-items-start justify-content-between">
          <div class="d-flex align-items-center gap-3"><div class="wo-head-icon"><i class="bi bi-person"></i></div><div><div class="wo-no fs-5">{{ $employee->name }}</div><div class="mono text-secondary">{{ $employee->emp_code }}</div></div></div>
          <div class="d-flex gap-2 align-items-center"><x-status :value="$employee->status" /><a class="btn btn-sm wo-btn-blue" href="{{ route('employees.show', $employee) }}"><i class="bi bi-box-arrow-up-right me-1"></i>Open record</a></div>
        </div>
        <dl class="row small mb-0 mt-2">
          <dt class="col-sm-4 text-secondary fw-normal">Agency</dt><dd class="col-sm-8">{{ $employee->agency?->name ?? '—' }}</dd>
          <dt class="col-sm-4 text-secondary fw-normal">Client</dt><dd class="col-sm-8">{{ $employee->client?->name ?? '—' }}</dd>
          <dt class="col-sm-4 text-secondary fw-normal">Post</dt><dd class="col-sm-8">{{ $employee->post?->designation ?? '—' }}</dd>
          <dt class="col-sm-4 text-secondary fw-normal">Project</dt><dd class="col-sm-8">@if($employee->post)<span class="wo-code">{{ $employee->post->project->code }}</span> {{ $employee->post->project->name }}@else—@endif</dd>
          <dt class="col-sm-4 text-secondary fw-normal">Work order</dt><dd class="col-sm-8 mono">{{ $employee->post?->project->contract->contract_no ?? '—' }}</dd>
          <dt class="col-sm-4 text-secondary fw-normal">Monthly rate</dt><dd class="col-sm-8">{{ inr($employee->rate()) }}</dd>
          <dt class="col-sm-4 text-secondary fw-normal">Joined · left</dt><dd class="col-sm-8">{{ $employee->joining_date?->format('d M Y') ?? '—' }} · {{ $employee->exit_date?->format('d M Y') ?? '—' }}</dd>
          <dt class="col-sm-4 text-secondary fw-normal">Mobile · e-mail</dt><dd class="col-sm-8">{{ $employee->mobile ?? '—' }} · {{ $employee->email ?? '—' }}</dd>
          <dt class="col-sm-4 text-secondary fw-normal">Father's name</dt><dd class="col-sm-8">{{ $employee->father_name ?? '—' }}</dd>
          <dt class="col-sm-4 text-secondary fw-normal">Address</dt><dd class="col-sm-8">{{ $employee->address ?? '—' }}</dd>
        </dl>
      </div></div>
      <div class="col-lg-6"><div class="wo-card p-3 h-100 mb-0">
        <h2 class="h6 fw-bold"><i class="bi bi-shield-lock me-1 text-primary"></i>KYC, bank and statutory</h2>
        <dl class="row small mb-2">
          <dt class="col-sm-4 text-secondary fw-normal">Bank</dt><dd class="col-sm-8">{{ $employee->bank_name ?? '—' }} · <span class="mono">{{ $showBank ? ($employee->account_number ?? '—') : ($employee->maskedAccount() ?? '—') }}</span> · <span class="mono">{{ $employee->ifsc ?? '—' }}</span>
            @if(! $employee->bankComplete())<span class="badge text-bg-danger">Incomplete</span>@endif</dd>
          <dt class="col-sm-4 text-secondary fw-normal">Name as per bank</dt><dd class="col-sm-8">{{ $employee->account_holder ?? '—' }}</dd>
          <dt class="col-sm-4 text-secondary fw-normal">PAN</dt><dd class="col-sm-8 mono">{{ (auth()->user()->can('view-bank-details') ? $employee->pan : $employee->maskedPan()) ?? '—' }}</dd>
          <dt class="col-sm-4 text-secondary fw-normal">Aadhaar</dt><dd class="col-sm-8 mono">{{ $employee->aadhaar_last4 ? 'XXXX XXXX '.$employee->aadhaar_last4 : '—' }}</dd>
          <dt class="col-sm-4 text-secondary fw-normal">UAN · ESIC IP</dt><dd class="col-sm-8 mono">{{ $employee->uan ?? '—' }} · {{ $employee->esic_ip ?? '—' }}</dd>
          <dt class="col-sm-4 text-secondary fw-normal">EPF · ESIC · TDS</dt><dd class="col-sm-8">{{ $employee->pf_applicable ? 'EPF on' : 'EPF off' }} · {{ $employee->esic_applicable ? 'ESIC on' : 'ESIC off' }} · {{ $employee->tds_applicable ? 'TDS on' : 'TDS off' }}</dd>
        </dl>
        <div class="small"><b>Documents:</b>
          @forelse($employee->documents as $d)<span class="badge text-bg-light border me-1">{{ \App\Models\Employee::DOCUMENT_TYPES[$d->type] ?? $d->type }}</span>@empty<span class="text-secondary">none uploaded</span>@endforelse</div>
        <div class="small mt-1"><b>Letters:</b> @forelse($letters as $l)<span class="mono me-2">{{ $l->number }}</span>@empty<span class="text-secondary">none</span>@endforelse</div>
      </div></div>
    </div>

    <div class="wo-card mb-3">
      <div class="wo-row border-bottom"><b><i class="bi bi-calendar3 me-1 text-primary"></i>Month-wise attendance and payments</b><span class="small text-secondary">Net pay = earned − employee EPF 12% − ESIC 0.75% (when switched on) − TDS 2%, as on the salary payout sheet and bank letter</span></div>
      <div class="table-responsive"><table class="table align-middle wo-table m-0">
        <thead><tr><th>Month</th><th>Project</th><th>Attendance</th><th class="num">Paid days</th><th class="num">Earned</th><th class="num">EPF</th><th class="num">ESIC</th><th class="num">TDS 2%</th><th class="num">Net paid to bank</th><th>Paid to</th><th>Sub-bill</th><th>Wage slip</th></tr></thead>
        <tbody>
        @forelse($months as $m)
          @php($p = $m['pay'])
          <tr>
            <td class="text-nowrap fw-semibold">{{ $m['sheet']->month->format('M Y') }}</td>
            <td><span class="mono">{{ $m['sheet']->project->code }}</span></td>
            <td class="small">@foreach($m['codes'] as $code => $n)<span class="badge text-bg-light border me-1">{{ $code }} {{ $n }}</span>@endforeach <x-status :value="$m['sheet']->status" /></td>
            <td class="num">{{ rtrim(rtrim((string) $m['entry']->paid_days, '0'), '.') }}</td>
            <td class="num">{{ $p ? inr($p['earned'] / 100, true) : '' }}</td>
            <td class="num">{{ $p ? inr($p['epf'] / 100, true) : '' }}</td>
            <td class="num">{{ $p ? inr($p['esic'] / 100, true) : '' }}</td>
            <td class="num">{{ $p ? inr($p['tds'] / 100, true) : '' }}</td>
            <td class="num fw-semibold">{{ $p ? inr($p['net'] / 100, true) : '' }}</td>
            <td class="small">@if($p)<x-paid-by :employee="$employee" /> @unless($employee->pay_by_hand){{ $employee->bank_name ?? '—' }} <span class="mono">{{ $employee->maskedAccount() }}</span>@endunless @if($showBank && $m['sheet']->isLocked()) · <a href="{{ route('attendance.bank-letter', $m['sheet']) }}" target="_blank">bank letter</a>@endif @else<span class="text-secondary">Month not locked</span>@endif</td>
            <td class="small">@if($m['bill'])<a class="mono" href="{{ route('invoices.show', $m['bill']->invoice_id) }}">{{ $m['bill']->invoice->invoice_no }}</a> · {{ inr($m['bill']->amount) }}@else — @endif</td>
            {{-- This employee's wage slip of the month (owner, 14 Dec 2026), once the month's attendance is approved. --}}
            @php($slipQ = ['agency' => $employee->agency_id, 'month' => $m['sheet']->month->format('Y-m'), 'employee' => $employee->id])
            <td class="text-nowrap">@if($m['sheet']->isLocked())@can('billing')<a class="btn btn-sm wo-btn-pdf py-0 px-2" href="{{ route('wage-register.slips', $slipQ) }}" target="_blank" title="Wage slip {{ $m['sheet']->month->format('M Y') }} (PDF)"><i class="bi bi-file-earmark-pdf"></i> PDF</a>
              <a class="btn btn-sm wo-btn-word py-0 px-2" href="{{ route('wage-register.slips', $slipQ + ['format' => 'word']) }}" title="Wage slip (Word)"><i class="bi bi-file-earmark-word"></i></a>@endcan @else<span class="small text-secondary">—</span>@endif</td>
          </tr>
        @empty
          <tr><td colspan="12" class="text-center text-secondary py-4">No attendance for this employee yet.</td></tr>
        @endforelse
        </tbody>
        @if($months->isNotEmpty())
        <tfoot><tr class="fw-semibold"><td colspan="4">Total (locked months)</td>
          <td class="num">{{ inr($months->sum(fn ($m) => $m['pay']['earned'] ?? 0) / 100, true) }}</td><td class="num">{{ inr($months->sum(fn ($m) => $m['pay']['epf'] ?? 0) / 100, true) }}</td>
          <td class="num">{{ inr($months->sum(fn ($m) => $m['pay']['esic'] ?? 0) / 100, true) }}</td><td class="num">{{ inr($months->sum(fn ($m) => $m['pay']['tds'] ?? 0) / 100, true) }}</td><td class="num">{{ inr($months->sum(fn ($m) => $m['pay']['net'] ?? 0) / 100, true) }}</td><td colspan="3"></td></tr></tfoot>
        @endif
      </table></div>
    </div>
  @endif

  <div class="wo-card">
    {{-- All employees with the chosen month's attendance and pay (owner, 7 Dec 2026): post / project / PI stacked and the
         mobile under the name, so the month's figures fit beside them. Same figures as the payout sheet and bank letter. --}}
    @php($sl = fn (string $col, string $label) => '<a class="text-reset text-decoration-none text-nowrap" href="'.e($sortLinks[$col]['url']).'" title="'.e($sortLinks[$col]['title']).'">'.e($label).' <i class="bi '.$sortLinks[$col]['icon'].'"></i></a>')
    @php($mrows = $monthPay->flatten(1))
    @php($mt = \App\Services\Payroll\MonthPayments::totals($mrows))
    @php($rs = fn ($paise) => inr($paise / 100, true))
    <form method="get" class="wo-row border-bottom flex-wrap gap-2 align-items-center">
      <b><i class="bi bi-people me-1 text-primary"></i>All employees</b><span class="wo-meta">{{ $employees->count() }} in total · click a name to see their details</span>
      @if($employee)<input type="hidden" name="employee" value="{{ $employee->id }}">@endif
      @if($sort)<input type="hidden" name="sort" value="{{ $sort }}"><input type="hidden" name="dir" value="{{ $dir }}">@endif
      @foreach(['status', 'leave', 'agency', 'client', 'contract', 'project', 'bank', 'use', 'q'] as $fk)@if(filled(request($fk)))<input type="hidden" name="{{ $fk }}" value="{{ request($fk) }}">@endif @endforeach
      <div class="ms-auto d-flex align-items-center gap-2"><span class="small text-secondary">Pay for</span><x-month-picker :value="$payMonth->format('Y-m')" /></div>
    </form>
    <div class="table-responsive"><table class="table table-hover align-middle wo-table m-0 wo-staff em-table">
      <thead>
        <tr class="em-group"><th colspan="6"></th><th colspan="8" class="text-center em-month">{{ $payMonth->format('F Y') }} · attendance and pay</th></tr>
        <tr><th>{!! $sl('emp_code', 'Emp ID') !!}</th><th>{!! $sl('name', 'Name') !!}<div class="em-sub">Mobile</div></th>
          <th>{!! $sl('post', 'Post') !!}<div class="em-sub">{!! $sl('project', 'Project') !!} · {!! $sl('pi', 'In-charge') !!}</div></th>
          <th>Bank<div class="em-sub">EPF / ESIC / TDS</div></th><th>Status</th>
          <th class="em-m">Attendance</th><th class="num em-m">Days</th><th class="num em-m">Earned</th><th class="num em-m">EPF</th><th class="num em-m">ESIC</th><th class="num em-m">TDS</th><th class="num em-m" title="Admin charges taken from the net this month">Admin</th><th class="num em-m">Net paid</th><th class="em-m">Sub-bill</th></tr>
      </thead>
      <tbody>
      @foreach($employees as $e)
        @php($link = route('staff.index', array_filter(['employee' => $e->id, 'month' => request('month'), 'sort' => $sort, 'dir' => $sort ? $dir : null])))
        @php($mine = $monthPay->get($e->id, collect()))
        <tr @class(['table-active' => $employee?->id === $e->id])>
          <td class="mono"><a href="{{ $link }}">{{ $e->emp_code }}</a></td>
          <td><a class="fw-semibold" href="{{ $link }}">{{ $e->name }}</a><div class="em-sub">@if($e->mobile)<i class="bi bi-telephone me-1"></i>{{ $e->mobile }}@else—@endif</div><x-leave-badge :employee="$e" />@if(isset($sharedAccounts[$e->id]))<span class="badge text-bg-warning" title="Same bank account as {{ $sharedAccounts[$e->id] }}">Same bank as {{ \Illuminate\Support\Str::limit($sharedAccounts[$e->id], 30) }}</span>@endif</td>
          <td class="small"><div class="fw-semibold">{{ $e->post?->designation ?? '—' }}</div>
            <div class="em-sub">@if($e->post)<span class="wo-code" title="{{ $e->post->project->name }}">{{ $e->post->project->code }}</span>@endif {{ \App\Http\Controllers\StaffController::inchargeName($e) ?? '' }}</div></td>
          <td class="small"><x-paid-by :employee="$e" /><div class="text-truncate" title="{{ $e->bank_name }}">@unless($e->pay_by_hand){{ $e->bank_name ?? '—' }} <span class="mono">{{ $e->maskedAccount() }}</span>@endunless</div>
            <div class="text-nowrap mt-1">@foreach(['pf_applicable' => 'EPF', 'esic_applicable' => 'ESIC', 'tds_applicable' => 'TDS'] as $f => $l)<span @class(['wo-sw', 'on' => $e->{$f}]) title="{{ $l }} {{ $e->{$f} ? 'on' : 'off' }}">{{ $l }}</span>@endforeach</div>
            {{-- Admin charges here too (owner, 21 Dec 2026): ₹ a month, changed at once; waits for owner approval like other pay changes. --}}
            @php($admWait = $adminWait[$e->id] ?? null)
            <div class="mt-1 text-nowrap {{ $admWait !== null ? 'bank-pending' : '' }}">@can('manage-masters')<form method="post" action="{{ route('employees.admin-charges', $e) }}" class="d-inline-flex align-items-center gap-1">@csrf @method('PATCH')
                <span class="small text-secondary">Admin ₹</span><input type="number" step="0.01" min="0" name="admin_charges" value="{{ (float) $e->admin_charges ? rtrim(rtrim((string) $e->admin_charges, '0'), '.') : 0 }}" class="form-control form-control-sm text-end py-0" style="width:4.8rem" aria-label="Admin charges of {{ $e->name }}">
                <button class="btn btn-sm wo-btn-blue py-0 px-2" title="Save admin charges of {{ $e->name }}">✓</button></form>
              @else<span class="small text-secondary">Admin {{ (float) $e->admin_charges ? '₹'.rtrim(rtrim((string) $e->admin_charges, '0'), '.') : '–' }}</span>@endcan
              @if($admWait !== null)<div class="small">waiting: ₹{{ rtrim(rtrim((string) $admWait, '0'), '.') }}</div>@endif</div></td>
          <td><x-status :value="$e->status" /></td>
          @if($mine->isEmpty())
            <td colspan="9" class="em-m text-secondary small">No attendance in {{ $payMonth->format('M Y') }}</td>
          @else
            @php($p = ['earned' => $mine->sum(fn ($r) => $r['pay']['earned'] ?? 0), 'epf' => $mine->sum(fn ($r) => $r['pay']['epf'] ?? 0), 'esic' => $mine->sum(fn ($r) => $r['pay']['esic'] ?? 0), 'tds' => $mine->sum(fn ($r) => $r['pay']['tds'] ?? 0), 'admin' => $mine->sum(fn ($r) => $r['pay']['admin'] ?? 0), 'net' => $mine->sum(fn ($r) => $r['pay']['net'] ?? 0)])
            @php($locked = $mine->contains(fn ($r) => $r['pay']))
            <td class="em-m small">@foreach($mine as $r)<div>@foreach($r['codes'] as $code => $n)<span class="em-code">{{ $code }} {{ $n }}</span>@endforeach <x-status :value="$r['sheet']->status" /></div>@endforeach</td>
            <td class="num em-m">{{ $mine->sum(fn ($r) => (float) $r['entry']->paid_days) + 0 }}</td>
            @if($locked)
              <td class="num em-m">{{ $rs($p['earned']) }}</td><td class="num em-m">{{ $rs($p['epf']) }}</td><td class="num em-m">{{ $rs($p['esic']) }}</td><td class="num em-m">{{ $rs($p['tds']) }}</td><td class="num em-m">{{ $p['admin'] ? $rs($p['admin']) : '–' }}</td>
              <td class="num em-m fw-bold">{{ $rs($p['net']) }}@can('billing')<a class="ms-1 text-danger" href="{{ route('wage-register.slips', ['agency' => $e->agency_id, 'month' => $payMonth->format('Y-m'), 'employee' => $e->id]) }}" target="_blank" title="Wage slip {{ $payMonth->format('M Y') }} (PDF)"><i class="bi bi-file-earmark-person"></i></a>@endcan</td>
            @else
              <td colspan="6" class="em-m small text-secondary text-center">Month not locked yet</td>
            @endif
            <td class="em-m small">@foreach($mine as $r)@if($r['bill'])<div><a class="mono" href="{{ route('invoices.show', $r['bill']->invoice_id) }}">{{ $r['bill']->invoice->invoice_no }}</a></div>@endif @endforeach</td>
          @endif
        </tr>
      @endforeach
      </tbody>
      @if($mrows->contains(fn ($r) => $r['pay']))
      <tfoot><tr class="fw-semibold"><td colspan="7">Total paid for {{ $payMonth->format('F Y') }} (locked months)</td>
        <td class="num">{{ $rs($mt['earned']) }}</td><td class="num">{{ $rs($mt['epf']) }}</td><td class="num">{{ $rs($mt['esic']) }}</td><td class="num">{{ $rs($mt['tds']) }}</td><td class="num">{{ $rs($mt['admin'] ?? 0) }}</td><td class="num">{{ $rs($mt['net']) }}</td><td></td></tr></tfoot>
      @endif
    </table></div>
  </div>
  </div>
</x-layouts.app>
