{{-- The Employees page filter bar, shared (owner, 21 Dec 2026): status tabs, agency, client, work order, project, bank
     details, used in bills and search. $show = which parts; $keep = other query values carried along (month, tab …). --}}
@props(['action', 'show' => ['status', 'agency', 'client', 'contract', 'project', 'pi', 'post', 'bank', 'use', 'q'], 'keep' => [], 'counts' => null, 'leaveCounts' => null])
@php($o = \App\Services\Masters\EmployeeFilters::options())
@php($has = fn ($k) => in_array($k, $show, true))
@php($status = request('status'))
@php($leave = request('leave'))
@php($tabUrl = fn ($s, $l = null) => $action.'?'.http_build_query(array_filter(array_merge($keep, request()->only(['agency', 'client', 'contract', 'project', 'pi', 'post', 'bank', 'use', 'q']), ['status' => $s, 'leave' => $l]), fn ($v) => filled($v))))
<form class="wo-bar ef-bar" method="get" action="{{ $action }}" role="search">
  @foreach($keep as $k => $v)@if(filled($v))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
  @if($has('status'))
    @if($status)<input type="hidden" name="status" value="{{ $status }}">@endif
    @if($leave)<input type="hidden" name="leave" value="{{ $leave }}">@endif
    <nav class="wo-tabs" aria-label="Status">
      <a href="{{ $tabUrl(null) }}" @class(['on' => ! $status && ! $leave])>All{{ $counts ? ' ('.$counts->sum().')' : '' }}</a>
      @foreach(\App\Models\Employee::STATUSES as $k => $v)
        <a href="{{ $tabUrl($k) }}" @class(['on' => $status === $k])><span class="wo-dot" style="background:{{ ['active' => '#16a34a', 'notice' => '#f59e0b', 'inactive' => '#94a3b8'][$k] ?? '#94a3b8' }}"></span>{{ $v }}{{ $counts ? ' ('.($counts[$k] ?? 0).')' : '' }}</a>
      @endforeach
      <a href="{{ $tabUrl(null, 'on_leave') }}" @class(['on' => $leave === 'on_leave'])><span class="wo-dot" style="background:#7c3aed"></span>On leave{{ $leaveCounts ? ' ('.$leaveCounts['on_leave'].')' : '' }}</a>
      <a href="{{ $tabUrl(null, 'rejoined') }}" @class(['on' => $leave === 'rejoined'])><span class="wo-dot" style="background:#0ea5e9"></span>Rejoined{{ $leaveCounts ? ' ('.$leaveCounts['rejoined'].')' : '' }}</a>
    </nav>
  @endif
  @if($has('agency'))<label class="wo-pick"><span>Agency</span>
    <select class="form-select ef-agency" name="agency"><option value="">All</option>@foreach($o['agencies'] as $a)<option value="{{ $a->id }}" @selected(request()->integer('agency') === $a->id)>{{ $a->name }}</option>@endforeach</select></label>@endif
  @if($has('client'))<label class="wo-pick"><span>Client</span>
    <select class="form-select ef-client" name="client"><option value="">All clients</option>@foreach($o['clients'] as $c)<option value="{{ $c->id }}" data-agency="{{ $c->agency_id }}" @selected(request()->integer('client') === $c->id)>{{ $c->name }}</option>@endforeach</select></label>@endif
  @if($has('contract'))<label class="wo-pick"><span>Work order</span>
    <select class="form-select ef-contract" name="contract"><option value="">All contracts</option>@foreach($o['contracts'] as $k)<option value="{{ $k->id }}" data-agency="{{ $k->agency_id }}" data-client="{{ $k->client_id }}" @selected(request()->integer('contract') === $k->id)>{{ $k->pickLabel() }}</option>@endforeach</select></label>@endif
  @if($has('project'))<label class="wo-pick"><span>Project</span>
    <select class="form-select ef-project" name="project"><option value="">All projects</option>@foreach($o['projects'] as $p)<option value="{{ $p->id }}" data-agency="{{ $p->contract?->agency_id }}" data-client="{{ $p->contract?->client_id }}" data-contract="{{ $p->gem_contract_id }}" @selected(request()->integer('project') === $p->id)>{{ $p->label() }}</option>@endforeach</select></label>@endif
  <x-extra-filters :show="array_values(array_intersect(['pi', 'post'], $show))" />
  @if($has('bank'))<label class="wo-pick"><span>Bank details</span>
    <select class="form-select" name="bank"><option value="">Any</option><option value="problem" @selected(request('bank') === 'problem')>Bank details missing</option></select></label>@endif
  @if($has('use'))<label class="wo-pick" title="Used = has attendance in any month or a sub-bill line. Not used = can be deleted."><span>Used in bills</span>
    <select class="form-select" name="use"><option value="">Any</option>
      <option value="used" @selected(request('use') === 'used')>Used (attendance / sub-bill)</option>
      <option value="unused" @selected(request('use') === 'unused')>Not used (can be deleted)</option>
      <option value="duplicate" @selected(request('use') === 'duplicate')>Same name twice</option><option value="same_account" @selected(request('use') === 'same_account')>Same bank account (multiple projects)</option></select></label>@endif
  @if($has('q'))<div class="wo-search"><i class="bi bi-search"></i><input class="form-control" name="q" value="{{ request('q') }}" placeholder="Search by name, Emp ID or mobile" aria-label="Search"></div>@endif
  <button class="btn wo-btn-primary">Show</button>
  @if(collect(['status', 'agency', 'client', 'contract', 'project', 'pi', 'post', 'bank', 'use', 'q'])->contains(fn ($k) => $has($k) && filled(request($k))))<a class="btn btn-link px-1" href="{{ $action.'?'.http_build_query(array_filter($keep, fn ($v) => filled($v))) }}">Clear</a>@endif
</form>
@once
<script>
  // Agency narrows clients, work orders and projects; client narrows work orders and projects; work order narrows projects.
  document.querySelectorAll('.ef-bar').forEach(function (f) {
    const agency = f.querySelector('.ef-agency'), client = f.querySelector('.ef-client'), contract = f.querySelector('.ef-contract'), project = f.querySelector('.ef-project');
    const narrow = (select, test) => { if (!select) return; [...select.options].forEach(o => { if (o.value) { o.hidden = o.disabled = !test(o); } }); if (select.selectedOptions[0] && select.selectedOptions[0].disabled) select.value = ''; };
    const v = el => el ? el.value : '';
    function update() {
      narrow(client, o => !v(agency) || o.dataset.agency === v(agency));
      const fits = o => (!v(agency) || o.dataset.agency === v(agency)) && (!v(client) || o.dataset.client === v(client));
      narrow(contract, fits);
      narrow(project, o => fits(o) && (!v(contract) || o.dataset.contract === v(contract)));
    }
    [agency, client, contract].forEach(el => el && el.addEventListener('change', update)); update();
  });
</script>
@endonce
