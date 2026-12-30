<x-layouts.app title="Challans and papers" :quiet-title="true">
  @php($icon = ['epf_challan' => 'bi-bank2', 'esi_challan' => 'bi-hospital', 'logbook' => 'bi-journal-text', 'feedback' => 'bi-chat-square-text'])
  <div class="wo">
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-folder2-open"></i></div>
    <div class="me-auto"><h1>Challans and papers</h1>
      <p>{{ $client->name }}: EPF challans (ECR), ESIC challans, logbooks and service feedback uploaded by <b>{{ $client->agency?->name }}</b> for each month. View only.</p></div>
  </div>
  @forelse($months as $key => $list)
    <div class="wo-card mb-3"><div class="p-3 pb-2"><b>{{ \Carbon\CarbonImmutable::parse($key.'-01')->format('F Y') }}</b> <span class="small text-secondary">{{ $list->count() }} {{ \Illuminate\Support\Str::plural('paper', $list->count()) }}</span></div>
      <div class="table-responsive"><table class="table table-sm align-middle wo-table m-0">
        <thead><tr><th>Paper</th><th>Work order</th><th>File</th><th>Uploaded</th><th></th></tr></thead>
        <tbody>@foreach($list as $p)
          <tr><td><i class="bi {{ $icon[$p->kind] ?? 'bi-file-earmark' }} me-1 text-secondary"></i>{{ $p->label() }}</td>
            <td class="mono small">{{ $p->contract?->contract_no }}</td><td class="small">{{ $p->original_name }}</td>
            <td class="small">{{ $p->created_at?->timezone('Asia/Kolkata')->format('d M Y') }}</td>
            <td class="text-end"><a class="btn btn-sm wo-btn-pdf" href="{{ route('client.paper', $p->id) }}" target="_blank"><i class="bi bi-download me-1"></i>Open</a></td></tr>
        @endforeach</tbody>
      </table></div></div>
  @empty
    <div class="wo-empty"><i class="bi bi-inbox fs-3 d-block mb-2"></i>No challans or papers uploaded yet.</div>
  @endforelse
  </div>
</x-layouts.app>
