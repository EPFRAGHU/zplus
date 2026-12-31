<!doctype html>
<html lang="en-IN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title ?? 'Dashboard' }} · GuardSeva</title>
<meta name="description" content="Manpower records, attendance, GeM billing and payroll.">
@include('partials.favicon')
<link href="{{ asset('vendor/bootstrap/bootstrap.min.css') }}" rel="stylesheet">
<link href="{{ asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">
<link href="{{ asset('vendor/flatpickr/flatpickr.min.css') }}" rel="stylesheet">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link href="{{ asset('css/app.css') }}?v={{ \App\Support\Release::version() }}" rel="stylesheet">
{{ $head ?? '' }}
</head>
{{-- Working in one company: the Agency filter is hidden on every page (owner, 21 Dec 2026); "Both companies" keeps it. --}}
<body @if(\App\Support\Agency\AgencyContext::id()) data-one-company="{{ \App\Support\Agency\AgencyContext::id() }}" @endif>
<div class="z-app">
  <aside class="z-rail" id="rail">
    <a class="z-brand" href="{{ route(auth()->user()->homeRoute()) }}"><span class="z-mark"><i class="bi bi-shield-check"></i></span><span><b>GuardSeva</b><small>{{ auth()->user()->isPi() ? 'PI portal' : (auth()->user()->isClientViewer() ? 'Client view' : 'Admin console') }}</small></span></a>
    @php($is = fn (...$p) => request()->routeIs(...$p) ? 'active' : '')
    @if(auth()->user()->isPi())
    <nav class="z-nav">
      <div class="z-label">My projects</div>
      <a class="{{ $is('pi.home', 'pi.sheet') }}" href="{{ route('pi.home') }}"><i class="bi bi-calendar-check"></i>Attendance</a>
      <a class="{{ $is('pi.bills') }}" href="{{ route('pi.bills') }}"><i class="bi bi-receipt"></i>Sub-bills</a>
    </nav>
    @elseif(auth()->user()->isClientViewer())
    <nav class="z-nav">
      @php($cvLinks = \App\Http\Controllers\ClientPortalController::linkedClients(auth()->user()))
      @if($cvLinks->count() > 1)
        <form method="post" action="{{ route('client.switch') }}" class="px-2 mb-2">@csrf
          <label class="z-label d-block mb-1" for="cv-switch">Showing</label>
          <select id="cv-switch" name="client" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Switch client record">
            @foreach($cvLinks->sortBy(fn ($c) => $c->agency?->name.'|'.$c->name) as $cl)<option value="{{ $cl->id }}" @selected((int) auth()->user()->client_id === $cl->id) title="{{ $cl->name }}">{{ $cl->agency?->code ? $cl->agency->code.' · ' : '' }}{{ $cl->agency?->name }} – {{ $cl->name }}</option>@endforeach
          </select>
        </form>
      @endif
      <div class="z-label">View only</div>
      <a class="{{ $is('client.home') }}" href="{{ route('client.home') }}"><i class="bi bi-building"></i>Work orders</a>
      <a class="{{ $is('client.staff') }}" href="{{ route('client.staff') }}"><i class="bi bi-people"></i>Staff on post</a>
      <a class="{{ $is('client.replacements') }}" href="{{ route('client.replacements') }}"><i class="bi bi-arrow-left-right"></i>Replacements</a>
      <a class="{{ $is('client.attendance', 'client.sheet') }}" href="{{ route('client.attendance') }}"><i class="bi bi-calendar-check"></i>Approved attendance</a>
      <a class="{{ $is('client.bills') }}" href="{{ route('client.bills') }}"><i class="bi bi-receipt"></i>Bills and payments</a>
      <a class="{{ $is('client.papers') }}" href="{{ route('client.papers') }}"><i class="bi bi-folder2-open"></i>Challans and papers</a>
    </nav>
    @else
    <nav class="z-nav">
      <div class="z-label">Overview</div>
      <a class="{{ $is('dashboard') }}" href="{{ route('dashboard') }}"><i class="bi bi-grid"></i>Dashboard</a>
      <a class="{{ $is('month-tracker.*') }}" href="{{ route('month-tracker.index') }}"><i class="bi bi-diagram-3"></i>Month Tracker</a>
      @can('billing')<a class="{{ $is('month-check.*') }}" href="{{ route('month-check.index') }}"><i class="bi bi-clipboard-check"></i>Month Check</a>@endcan
      @can('billing')<a class="{{ $is('client-desk.*') }}" href="{{ route('client-desk.show') }}"><i class="bi bi-person-workspace"></i>Client desk</a>@endcan
      @php($apCount = \App\Services\Approvals\Approvals::canApprove(auth()->user())
          ? \App\Models\Approval::query()->where('status', 'pending')->whereIn('type', \App\Services\Approvals\Approvals::activeTypes())->where('submitted_by', '<>', auth()->id())->count()
          : \App\Models\Approval::openReturnsFor(auth()->user())->count())   {{-- the same items as "Returned to you" --}}
      @php($apWaiting = \App\Services\Approvals\Approvals::canApprove(auth()->user()) ? 0 : \App\Models\Approval::query()->where('status', 'pending')->whereIn('type', \App\Services\Approvals\Approvals::activeTypes())->count())
      <a class="{{ $is('approvals.*') }}" href="{{ route('approvals.index') }}"><i class="bi bi-person-check"></i>Approvals @if($apWaiting || $apCount)<span class="ms-auto d-inline-flex gap-1">@if($apWaiting)<span class="badge rounded-pill text-bg-secondary" title="Sent, waiting for Super Admin approval">{{ $apWaiting }}</span>@endif @if($apCount)<span class="badge rounded-pill text-bg-danger" title="{{ \App\Services\Approvals\Approvals::canApprove(auth()->user()) ? 'Waiting for your approval' : 'Returned to you' }}">{{ $apCount }}</span>@endif</span>@endif</a>
      <div class="z-label">Masters</div>
      <a class="{{ $is('agencies.*') }}" href="{{ route('agencies.index') }}"><i class="bi bi-building"></i>Agencies</a>
      <a class="{{ $is('clients.*') }}" href="{{ route('clients.index') }}"><i class="bi bi-bank"></i>Clients</a>
      <a class="{{ $is('contracts.*') }}" href="{{ route('contracts.index') }}"><i class="bi bi-file-earmark-text"></i>Work Orders</a>
      <a class="{{ $is('incharges.*') }}" href="{{ route('incharges.index') }}"><i class="bi bi-person-badge"></i>Project In-charge</a>
      <a class="{{ $is('posts.*') }}" href="{{ route('posts.index') }}"><i class="bi bi-diagram-3"></i>Posts</a>
      <a class="{{ $is('employees.*') }}" href="{{ route('employees.index') }}"><i class="bi bi-people"></i>Employees</a>
      <a class="{{ $is('replacements.*') }}" href="{{ route('replacements.index') }}"><i class="bi bi-arrow-left-right"></i>Replacements</a>
      <a class="{{ $is('staff.*') }}" href="{{ route('staff.index') }}"><i class="bi bi-person-lines-fill"></i>Employee Management</a>
      <div class="z-label">Operations</div>
      <a class="{{ $is('attendance.*') }}" href="{{ route('attendance.index') }}"><i class="bi bi-calendar-check"></i>Attendance</a>
      <a class="{{ $is('invoices.*') }}" href="{{ route('invoices.index') }}"><i class="bi bi-receipt"></i>Sub-bills</a>
      <a class="{{ $is('tax-invoices.*') }}" href="{{ route('tax-invoices.index') }}"><i class="bi bi-file-earmark-ruled"></i>Tax Invoices</a>
      @can('billing')<a class="{{ $is('payments.*') }}" href="{{ route('payments.index', ['last' => 1]) }}"><i class="bi bi-cash-coin"></i>Payments received</a>@endcan
      @can('billing')<a class="{{ $is('statutory.*') }}" href="{{ route('statutory.show') }}"><i class="bi bi-shield-check"></i>Statutory deductions</a>@endcan
      @can('billing')<a class="{{ $is('wage-register.*') }}" href="{{ route('wage-register.show') }}"><i class="bi bi-journal-text"></i>Register of wages</a>@endcan
      @can('view-bank-details')<a class="{{ $is('bank-letters.*') }}" href="{{ route('bank-letters.index') }}"><i class="bi bi-bank"></i>Bank Letter</a>@endcan
      @can('import')
      <div class="z-label">Setup</div>
      <a class="{{ $is('master-import.*') }}" href="{{ route('master-import.index') }}"><i class="bi bi-file-earmark-spreadsheet"></i>Data Upload</a>
      @endcan
      @can('gem-import')
      <a class="{{ $is('import.*') }}" href="{{ route('import.create') }}"><i class="bi bi-file-earmark-arrow-up"></i>GeM Workbook Import</a>
      @endcan
      @can('manage-client-logins')
      <div class="z-label">Client access</div>
      <a class="{{ $is('client-logins.*') }}" href="{{ route('client-logins.index') }}"><i class="bi bi-person-badge"></i>Client logins</a>
      @endcan
      @can('manage-users')
      <a class="{{ $is('users.*') }}" href="{{ route('users.index') }}"><i class="bi bi-person-gear"></i>Users</a>
      @endcan
      @can('view-activity')
      <a class="{{ $is('activity.*') }}" href="{{ route('activity.index') }}"><i class="bi bi-journal-text"></i>Activity log</a>
      <a class="{{ $is('backups.*') }}" href="{{ route('backups.index') }}"><i class="bi bi-database-check"></i>Backups <span class="z-dot ms-auto" style="width:9px;height:9px;border-radius:50%;display:inline-block;background:{{ ['green' => '#16a34a', 'amber' => '#d97706', 'red' => '#dc2626'][\App\Models\BackupRun::health('primary')] }}" title="Last database backup"></span></a>
      @endcan
    </nav>
    @endif
    @php($rel = \App\Support\Release::current())
    <a class="z-ver" href="{{ route('releases') }}" title="Release notes">
      <span class="v">Version <span class="badge">v{{ $rel['version'] }}</span></span>
      <span class="d d-block" title="Indian Standard Time">Updated {{ $rel['date']->format('d M Y · h:i A') }}</span>
      <span class="d d-block">Since {{ \App\Support\Release::started()->format('d M Y') }} · <span class="text-decoration-underline">What's new</span></span>
    </a>
    <div class="z-user">
      <div class="text-white fw-semibold">{{ auth()->user()->name }}</div>
      @php($workAgency = \App\Support\Agency\AgencyContext::agency())
      <div>{{ \App\Models\User::ROLES[auth()->user()->role] ?? (auth()->user()->isClientViewer() ? 'Client viewer (read only)' : auth()->user()->role) }}@unless(auth()->user()->isPortal()) · {{ $workAgency?->code ?? 'Both agencies' }}@endunless</div>
      @if(\App\Support\Agency\AgencyContext::canSwitch(auth()->user()))
        <a class="d-block small text-decoration-none mt-1" style="color:var(--z-rail-fg)" href="{{ route('agency.choose') }}"><i class="bi bi-arrow-left-right me-1"></i>Change company</a>
      @endif
      <a class="d-block small text-decoration-none mt-1" style="color:var(--z-rail-fg)" href="{{ route('account.password') }}"><i class="bi bi-key me-1"></i>Change password</a>
      @can('delete-masters')
      <form method="post" action="{{ route('delete-mode') }}" class="mt-2">@csrf
        <div class="form-check form-switch small mb-0" style="color:var(--z-rail-fg)" title="Show the Delete buttons on lists and pages (only unused records can be deleted)">
          <input class="form-check-input" type="checkbox" role="switch" id="delete-mode" onchange="this.form.submit()" @checked(\App\Support\DeleteMode::on())>
          <label class="form-check-label" for="delete-mode">Show delete options</label></div></form>
      @endcan
      <form method="post" action="{{ route('logout') }}" class="mt-2">@csrf<button class="btn btn-sm btn-outline-light w-100">Sign out</button></form>
    </div>
  </aside>
  <main class="z-main">
    <div class="d-flex align-items-start gap-3 flex-wrap mb-3">
      <button class="btn btn-outline-secondary menu-btn" type="button" onclick="document.getElementById('rail').classList.toggle('open')" aria-label="Menu"><i class="bi bi-list"></i></button>
      <div>
        <{{ ($quietTitle ?? false) ? 'div' : 'h1' }} @class(['h4 fw-bold mb-0', 'visually-hidden' => $quietTitle ?? false])>{{ $title ?? 'Dashboard' }}</{{ ($quietTitle ?? false) ? 'div' : 'h1' }}>
        @isset($crumb)<div class="crumb">Dashboard / {!! $crumb !!}</div>@endisset
      </div>
      @unless(auth()->user()->isPortal())
        <span class="badge rounded-pill text-bg-light border align-self-center fw-semibold" title="Agency you are working for">
          <i class="bi bi-building me-1"></i>{{ $workAgency?->name ?? 'Both agencies' }}</span>
        @if(\App\Support\Agency\AgencyContext::canSwitch(auth()->user()))<a class="small align-self-center" href="{{ route('agency.choose') }}">Change</a>@endif
      @endunless
      <div class="ms-auto d-flex gap-2 flex-wrap">{{ $actions ?? '' }}</div>
    </div>
    @unless(auth()->user()->isPortal())<x-month-bar />@endunless
    @if (session('status'))<div class="alert alert-success py-2">{{ session('status') }}</div>@endif
    @if ($errors->any())
      <div class="alert alert-danger py-2"><ul class="mb-0 ps-3">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        @if(session('delete_fix'))<div class="mt-1 small">To delete it: @foreach(session('delete_fix') as $fixLabel => $fixUrl)<a class="btn btn-sm btn-outline-danger py-0 me-1 mb-1" href="{{ $fixUrl }}">{{ $fixLabel }}</a>@endforeach</div>@endif</div>
    @endif
    {{ $slot }}
  </main>
</div>
<script src="{{ asset('vendor/bootstrap/bootstrap.bundle.min.js') }}"></script>
@unless(auth()->user()->isPortal())<script src="{{ asset('js/month-bar.js') }}?v={{ \App\Support\Release::version() }}"></script>@endunless
<script>
  // Click a count (staff on a post, projects of a PI) to see the names; click anywhere else or press Esc to close (owner, 22 Nov 2026).
  (function () {
    const pops = [...document.querySelectorAll('[data-pop]')].map(el => new bootstrap.Popover(el, {
      html: true, trigger: 'click', placement: el.dataset.popPlace || 'bottom', container: 'body', customClass: 'wo-pop'
    }));
    const hideAll = except => pops.forEach(p => { if (p !== except) p.hide(); });
    document.querySelectorAll('[data-pop]').forEach(el => el.addEventListener('show.bs.popover', () => hideAll(bootstrap.Popover.getInstance(el))));
    document.addEventListener('click', e => { if (!e.target.closest('[data-pop]') && !e.target.closest('.popover')) hideAll(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') hideAll(); });
  })();
</script>
@if(! auth()->user()->isPortal() && \App\Support\Agency\AgencyContext::id())
<script>
  // Single-agency login (or a both-agency login that chose one company): every agency dropdown in a form is filled with the user's own agency and locked.
  (function () {
    const mine = '{{ \App\Support\Agency\AgencyContext::id() }}';
    const lock = sel => {
      if (!sel || sel.dataset.agencyLocked) return;
      [...sel.options].forEach(o => { if (o.value !== mine) o.remove(); });
      if (sel.value !== mine) { sel.value = mine; sel.dispatchEvent(new Event('change', { bubbles: true })); }
      sel.dataset.agencyLocked = '1';
      sel.setAttribute('aria-readonly', 'true');
      sel.tabIndex = -1;
      sel.style.pointerEvents = 'none';
      sel.classList.add('bg-light');
      sel.title = 'You work for this agency';
    };
    // Filters (Agency on list pages): show the login's own agency instead of "All agencies"; the lists are that agency's anyway.
    const fill = sel => {
      if (!sel || sel.dataset.agencyLocked || ![...sel.options].some(o => o.value === mine)) return;
      [...sel.options].forEach(o => { if (o.value !== mine) o.remove(); });
      sel.value = mine;
      sel.dataset.agencyLocked = '1'; sel.tabIndex = -1; sel.style.pointerEvents = 'none'; sel.classList.add('bg-light');
      sel.title = 'You work for this agency';
    };
    const run = () => { document.querySelectorAll('form select[name="agency_id"]').forEach(lock); document.querySelectorAll('form select[name="agency"]').forEach(fill); };
    run();
    document.addEventListener('shown.bs.modal', run);
  })();
</script>
@endif
<script>
  // Filters apply at once (owner, 2 Dec 2026): changing any filter on a list page shows the data straight away; the
  // Show button still works. Only search forms (GET), never a form that opens a PDF in a new tab, a field with its own
  // handler, or a group of tick boxes (those keep their Update button). Text search applies on Enter or leaving the box.
  document.addEventListener('change', function (e) {
    const el = e.target, form = el.form;
    if (!form || (form.getAttribute('method') || 'get').toLowerCase() !== 'get' || form.target || form.hasAttribute('data-no-auto')) return;
    if (el.hasAttribute('onchange') || el.hasAttribute('data-ps') || el.getAttribute('role') === 'combobox' || (el.type === 'checkbox' && el.name.endsWith('[]'))) return;
    if (form.dataset.autoSubmitting) return;
    form.dataset.autoSubmitting = '1';
    setTimeout(function () { form.requestSubmit ? form.requestSubmit() : form.submit(); }, 0);   // after the page's own narrowing of lists
  });
</script>
<script>
  // Forms (owner, 26 Nov 2026): after a save with mistakes, go to the first one and mark its section card.
  document.addEventListener('DOMContentLoaded', function () {
    const bad = document.querySelector('form.wo-form .is-invalid');
    if (!bad) return;
    const card = bad.closest('.wo-card'); if (card) card.classList.add('wo-card-error');
    bad.scrollIntoView({ block: 'center' }); try { bad.focus({ preventScroll: true }); } catch (e) {}
  });
</script>
<script>
  // Date boxes follow the browser's own date style (on a US-English browser 01/12/2026 means 12 January).
  // Write the chosen date in words under each date box so a day/month mix-up is seen before saving (owner, 4 Dec 2026).
  (() => {
    const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    const days = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
    document.querySelectorAll('input[type=date]').forEach(inp => {
      if (inp.closest('.wo-bar') || inp.dataset.noSaid !== undefined) return;
      const said = document.createElement('div');
      said.className = 'form-text date-said';
      inp.insertAdjacentElement('afterend', said);
      const show = () => {
        const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(inp.value || '');
        if (!m) { said.textContent = ''; return; }
        const d = new Date(+m[1], +m[2] - 1, +m[3]);
        said.textContent = '= ' + days[d.getDay()] + ', ' + m[3] + ' ' + months[+m[2] - 1] + ' ' + m[1];
      };
      inp.addEventListener('input', show); inp.addEventListener('change', show); show();
    });
  })();
</script>
<script src="{{ asset('vendor/flatpickr/flatpickr.min.js') }}"></script>
<script>
  // Every date box shows and takes dd/mm/yyyy, whatever the browser's language (owner, 31 Dec 2026: an English (US)
  // browser showed 10/01/2026 for 1 October). The box underneath still sends yyyy-mm-dd, so nothing changes on saving.
  (() => {
    if (!window.flatpickr) return;
    window.zDate = el => el && el._flatpickr ? el._flatpickr.setDate(el.value || null, false) : null;   // after a script sets .value
    const dmy = inp => {
      if (inp.dataset.nativeDate !== undefined || inp._flatpickr || inp.closest('template')) return;
      const fp = flatpickr(inp, {
        dateFormat: 'Y-m-d', altInput: true, altFormat: 'd/m/Y', allowInput: true, disableMobile: true,
        minDate: inp.min || null, maxDate: inp.max || null, locale: { firstDayOfWeek: 1 },
        static: !!inp.closest('.modal'),   // in a pop-up the calendar opens inside it
      });
      const alt = fp.altInput;
      alt.placeholder = 'dd/mm/yyyy';
      alt.autocomplete = 'off';
      alt.inputMode = 'numeric';
      ['required', 'disabled', 'readOnly'].forEach(k => { alt[k] = inp[k]; });
      if (inp.id) { document.querySelectorAll('label[for="' + inp.id + '"]').forEach(l => l.setAttribute('for', inp.id + '-dmy')); alt.id = inp.id + '-dmy'; }
      if (inp.getAttribute('aria-label')) alt.setAttribute('aria-label', inp.getAttribute('aria-label'));
      if (inp.classList.contains('is-invalid')) alt.classList.add('is-invalid');
      // Keep the visible box switched on / off with the real one (forms switch rows on and off).
      new MutationObserver(() => { alt.disabled = inp.disabled; alt.readOnly = inp.readOnly; alt.required = inp.required; })
        .observe(inp, { attributes: true, attributeFilter: ['disabled', 'readonly', 'required'] });
    };
    document.querySelectorAll('input[type=date]').forEach(dmy);
    // Date boxes added later by a page (e.g. staff rows in the work order set-up) get the same box.
    new MutationObserver(list => list.forEach(m => m.addedNodes.forEach(n => {
      if (n.nodeType !== 1) return;
      if (n.matches('input[type=date]')) dmy(n);
      n.querySelectorAll && n.querySelectorAll('input[type=date]').forEach(dmy);
    }))).observe(document.body, { childList: true, subtree: true });
  })();
</script>
<script>
  // "Clear" in a filter bar also forgets the remembered client / work order (else they come back), owner 21 Dec 2026.
  document.querySelectorAll('.wo-bar a.btn-link').forEach(a => {
    if (a.textContent.trim() !== 'Clear') return;
    try { const u = new URL(a.href, location.href); ['client', 'contract'].forEach(k => { if (!u.searchParams.has(k)) u.searchParams.set(k, ''); }); a.href = u.toString(); } catch (e) {}
  });
</script>
<script>
  // One company chosen: a hidden Agency filter still sends that company (e.g. a required "Choose agency" box).
  (() => {
    const id = document.body.dataset.oneCompany;
    if (!id) return;
    document.querySelectorAll('.wo-bar select[name=agency]').forEach(sel => {
      if (!sel.value && [...sel.options].some(o => o.value === id)) sel.value = id;
    });
  })();
</script>
</body>
</html>
