<x-layouts.app title="Staff on post" :quiet-title="true">
  @php($st = ['active' => ['Active', 'success'], 'notice' => ['On notice', 'warning'], 'inactive' => ['Left', 'secondary']])
  <div class="wo">
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-people"></i></div>
    <div class="me-auto"><h1>Staff on post</h1>
      <p>{{ $client->name }} · staff supplied by <b>{{ $client->agency?->name }}</b>. Sanctioned places, filled and vacant, per post. View only.</p></div>
  </div>
  <div class="wo-kpis wo-kpis-6">
    <div class="wo-kpi k-blue"><i class="bi bi-diagram-3"></i><div><div class="l">Posts</div><div class="v">{{ $kpis['posts'] }}</div></div></div>
    <div class="wo-kpi k-violet"><i class="bi bi-grid-3x3"></i><div><div class="l">Sanctioned places</div><div class="v">{{ $kpis['places'] }}</div></div></div>
    <div class="wo-kpi k-green"><i class="bi bi-person-check"></i><div><div class="l">On post</div><div class="v">{{ $kpis['on_post'] }}</div></div></div>
    <div class="wo-kpi k-red"><i class="bi bi-person-dash"></i><div><div class="l">Vacant</div><div class="v">{{ $kpis['vacant'] }}</div></div></div>
    <div class="wo-kpi k-amber"><i class="bi bi-arrow-repeat"></i><div><div class="l">Relievers (R)</div><div class="v">{{ $kpis['relievers'] }}</div></div></div>
    <div class="wo-kpi k-blue"><i class="bi bi-box-arrow-right"></i><div><div class="l">Left</div><div class="v">{{ $kpis['left'] }}</div></div></div>
  </div>
  <div class="wo-bar"><nav class="wo-tabs" aria-label="Staff">
    <a href="{{ route('client.staff') }}" @class(['t-all', 'on' => $tab === 'on_post'])>On post ({{ $kpis['on_post'] + $kpis['relievers'] }})</a>
    <a href="{{ route('client.staff', ['show' => 'left']) }}" @class(['t-paid', 'on' => $tab === 'left'])>Left ({{ $kpis['left'] }})</a>
  </nav></div>
  @foreach($contracts as $c)
    @foreach($c->projects as $p)
      <div class="wo-card mb-3">
        <div class="p-3 pb-2"><b>{{ $p->title ?: $p->name }}</b> <span class="mono small text-secondary">{{ $p->code }}</span>
          <span class="small text-secondary ms-2">{{ ($c->contract_type === 'offline') ? 'Work order' : 'GeM contract' }} {{ $c->contract_no }}</span></div>
        <div class="table-responsive"><table class="table table-sm align-middle wo-table m-0 cv-staff">
          <thead><tr><th>Post</th><th class="text-center">Sanctioned</th><th class="text-center">Filled</th><th class="text-center">Vacant</th><th>Emp ID</th><th>Name</th><th>Joined</th><th>{{ $tab === 'left' ? 'Last working day' : 'Status' }}</th><th>UAN</th><th>ESIC IP</th></tr></thead>
          <tbody>
          @forelse($p->posts as $post)
            @php($filled = $post->employees->filter($onPost)->reject(fn ($e) => $e->is_reliever)->count())
            @php($people = $post->employees->filter($show)->sortBy(fn ($e) => ($e->is_reliever ? '1' : '0').$e->name)->values())
            @php($vacant = max(0, $post->capacity() - $filled))
            @if($people->isEmpty())
              <tr><td class="fw-semibold">{{ $post->designation }}</td><td class="text-center">{{ $post->capacity() }}</td><td class="text-center">{{ $filled }}</td>
                <td @class(['text-center', 'text-danger fw-semibold' => $vacant > 0])>{{ $vacant }}</td><td colspan="6" class="text-secondary small">{{ $tab === 'left' ? 'Nobody has left this post.' : 'Nobody on this post.' }}</td></tr>
            @endif
            @foreach($people as $i => $e)
              <tr>
                @if($i === 0)<td class="fw-semibold" rowspan="{{ $people->count() }}">{{ $post->designation }}</td><td class="text-center" rowspan="{{ $people->count() }}">{{ $post->capacity() }}</td>
                  <td class="text-center" rowspan="{{ $people->count() }}">{{ $filled }}</td><td @class(['text-center', 'text-danger fw-semibold' => $vacant > 0]) rowspan="{{ $people->count() }}">{{ $vacant }}</td>@endif
                <td class="mono">{{ $e->emp_code }}</td>
                <td>{{ $e->displayName() }}@if($e->is_reliever) <span class="badge text-bg-warning" title="Works the others' off days on this post; not billed">Reliever</span>@endif</td>
                <td class="small">{{ $e->joining_date?->format('d M Y') ?? '—' }}</td>
                <td class="small">@if($tab === 'left'){{ $e->exit_date?->format('d M Y') }}@else<span class="badge text-bg-{{ $st[$e->status][1] ?? 'secondary' }}">{{ $st[$e->status][0] ?? ucfirst($e->status) }}</span>@if($e->exit_date) <span class="text-secondary">last day {{ $e->exit_date->format('d M Y') }}</span>@endif @endif</td>
                <td class="mono small">{{ $e->uan ?: '—' }}</td><td class="mono small">{{ $e->esic_ip ?: '—' }}</td>
              </tr>
            @endforeach
          @empty
            <tr><td colspan="10" class="text-secondary small">No posts in this project.</td></tr>
          @endforelse
          </tbody>
        </table></div>
      </div>
    @endforeach
  @endforeach
  <p class="small text-secondary">Sanctioned places count shifts (e.g. 1 post × 3 shifts = 3). A reliever (R) works the others' off days on the same post and does not fill a place.</p>
  </div>
</x-layouts.app>
