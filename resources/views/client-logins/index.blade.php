<x-layouts.app title="Client logins" crumb="Setup / <span class='text-danger'>Client logins</span>" :quiet-title="true">
  <div class="wo">
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-person-badge"></i></div>
    <div class="me-auto"><h1>Client logins</h1>
      <p>View-only logins for clients' officers (for example the ICMR Administrative Officer). Each one sees a single client of your company and cannot change anything.</p></div>
    <div class="wo-actions"><a class="btn wo-btn-make" href="{{ route('client-logins.create') }}"><i class="bi bi-plus-lg me-1"></i>Add client login</a></div>
  </div>
  <div class="wo-kpis">
    <div class="wo-kpi k-blue"><i class="bi bi-person-badge"></i><div><div class="l">Client logins</div><div class="v">{{ $logins->count() }}</div></div></div>
    <div class="wo-kpi k-green"><i class="bi bi-check-circle"></i><div><div class="l">Active</div><div class="v">{{ $logins->where('active', true)->count() }}</div></div></div>
    <div class="wo-kpi k-violet"><i class="bi bi-building"></i><div><div class="l">Clients with a login</div><div class="v">{{ collect($links)->flatten(1)->pluck('name')->unique()->count() }}</div></div></div>
    <div class="wo-kpi k-amber"><i class="bi bi-key"></i><div><div class="l">Must change password</div><div class="v">{{ $logins->where('must_change_password', true)->count() }}</div></div></div>
    <div class="wo-kpi k-red"><i class="bi bi-slash-circle"></i><div><div class="l">Switched off</div><div class="v">{{ $logins->where('active', false)->count() }}</div></div></div>
  </div>
  <div class="wo-card"><div class="table-responsive"><table class="table align-middle wo-table m-0">
    <thead><tr><th>Name</th><th>E-mail</th><th>Mobile</th><th colspan="2">Clients · company</th><th>Status</th><th>Last sign-in</th><th></th></tr></thead>
    <tbody>
    @forelse($logins as $u)
      <tr><td class="fw-semibold">{{ $u->name }}</td><td>{{ $u->email }}</td><td>{{ $u->phone ?: '—' }}</td><td colspan="2">@foreach($links[$u->id] ?? [] as $l)<div>{{ $l->name }} <span class="small text-secondary">· {{ $l->agency }}</span></div>@endforeach</td>
        <td>@if($u->active)<span class="badge text-bg-success">Active</span>@else<span class="badge text-bg-secondary">Switched off</span>@endif @if($u->must_change_password)<span class="badge text-bg-warning">Temporary password</span>@endif</td>
        <td class="small">{{ $u->last_login_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') ?? 'Never' }}</td>
        <td class="text-end"><a class="btn btn-sm wo-btn-blue" href="{{ route('client-logins.edit', $u->id) }}">Edit / reset password</a></td></tr>
    @empty
      <tr><td colspan="8" class="text-center text-secondary py-4">No client logins yet. Use <b>Add client login</b> to give an officer view-only access to one client.</td></tr>
    @endforelse
    </tbody>
  </table></div></div>
  @if($lastSignIns->isNotEmpty())
    <div class="wo-card mt-3"><div class="p-3 pb-0"><b>Recent sign-ins</b></div><div class="table-responsive"><table class="table table-sm wo-table m-0">
      <thead><tr><th>When</th><th>Login</th><th>Result</th></tr></thead>
      <tbody>@foreach($lastSignIns as $e)<tr><td class="small">{{ $e->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A') }}</td><td>{{ $e->user?->name }}</td><td class="small">{{ $e->success ? 'Signed in' : 'Wrong password' }}</td></tr>@endforeach</tbody>
    </table></div></div>
  @endif
  </div>
</x-layouts.app>
