<x-layouts.app title="{{ $client->name }}" :quiet-title="true">
  <div class="wo">
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-building"></i></div>
    <div class="me-auto"><h1>{{ $client->name }}</h1>
      <p>View only · staff supplied by <b>{{ $client->agency?->name }}</b>. You can see this client's records; nothing can be changed from this login.</p></div>
  </div>
  <div class="wo-kpis">
    <div class="wo-kpi k-blue"><i class="bi bi-file-earmark-text"></i><div><div class="l">Work orders</div><div class="v">{{ $contracts->count() }}</div></div></div>
    <div class="wo-kpi k-green"><i class="bi bi-diagram-3"></i><div><div class="l">Projects</div><div class="v">{{ $contracts->sum(fn ($c) => $c->projects->count()) }}</div></div></div>
  </div>
  @forelse($contracts as $c)
    <div class="wo-card mb-3"><div class="p-3 pb-2"><b>{{ ($c->contract_type === 'offline') ? 'Work order' : 'GeM contract' }} {{ $c->contract_no }}</b>
      @if($c->start_date)<span class="small text-secondary ms-2">{{ $c->start_date->format('d M Y') }}@if($c->end_date) to {{ $c->end_date->format('d M Y') }}@endif</span>@endif</div>
      <div class="table-responsive"><table class="table table-sm align-middle wo-table m-0">
        <thead><tr><th>Project</th><th>Code</th><th>Project In-charge</th></tr></thead>
        <tbody>@forelse($c->projects as $p)<tr><td>{{ $p->title ?: $p->name }}</td><td class="mono">{{ $p->code }}</td><td>{{ $p->incharge?->name ?? $p->pi_name ?? '—' }}</td></tr>
        @empty<tr><td colspan="3" class="text-secondary">No projects yet.</td></tr>@endforelse</tbody>
      </table></div></div>
  @empty
    <div class="wo-empty">No work orders for this client yet.</div>
  @endforelse
  <div class="wo-card p-3 small text-secondary">See also <a href="{{ route('client.staff') }}">Staff on post</a>, <a href="{{ route('client.replacements') }}">Replacements</a>, <a href="{{ route('client.attendance') }}">Approved attendance</a>, <a href="{{ route('client.bills') }}">Bills and payments</a> and <a href="{{ route('client.papers') }}">Challans and papers</a>.</div>
  </div>
</x-layouts.app>
