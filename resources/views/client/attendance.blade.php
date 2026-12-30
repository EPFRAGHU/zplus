<x-layouts.app title="Approved attendance" :quiet-title="true">
  <div class="wo">
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-calendar-check"></i></div>
    <div class="me-auto"><h1>Approved attendance</h1>
      <p>{{ $client->name }}: attendance months approved (locked) for each project, with the certificate and the copy signed by the Project In-charge. View only.</p></div>
  </div>
  @forelse($months as $key => $list)
    <div class="wo-card mb-3"><div class="p-3 pb-2"><b>{{ \Carbon\CarbonImmutable::parse($key.'-01')->format('F Y') }}</b> <span class="small text-secondary">{{ $list->count() }} {{ \Illuminate\Support\Str::plural('project', $list->count()) }}</span></div>
      <div class="table-responsive"><table class="table table-sm align-middle wo-table m-0">
        <thead><tr><th>Project</th><th>Work order</th><th class="text-center">Staff</th><th class="text-end">Working days</th><th>Approved on</th><th></th></tr></thead>
        <tbody>@foreach($list as $s)
          <tr><td>{{ $s->project->title ?: $s->project->name }} <span class="mono small text-secondary">{{ $s->project->code }}</span></td><td class="mono small">{{ $s->project->contract?->contract_no }}</td>
            <td class="text-center">{{ $s->entries_count }}</td><td class="text-end">{{ rtrim(rtrim(number_format((float) $s->entries_sum_paid_days, 1, '.', ''), '0'), '.') }}</td>
            <td class="small">{{ $s->locked_at?->timezone('Asia/Kolkata')->format('d M Y') ?? '—' }}</td>
            <td class="text-end text-nowrap"><a class="btn btn-sm wo-btn-blue" href="{{ route('client.sheet', $s->id) }}">Open</a>
              <a class="btn btn-sm wo-btn-pdf" href="{{ route('client.certificate', $s->id) }}" target="_blank"><i class="bi bi-file-earmark-pdf me-1"></i>Certificate</a>
              @if($s->certificate_path)<a class="btn btn-sm wo-btn-pdf" href="{{ route('client.signed', $s->id) }}" target="_blank" title="Copy signed by the Project In-charge"><i class="bi bi-pen me-1"></i>Signed copy</a>@endif</td></tr>
        @endforeach</tbody>
      </table></div></div>
  @empty
    <div class="wo-empty"><i class="bi bi-inbox fs-3 d-block mb-2"></i>No approved attendance yet.</div>
  @endforelse
  </div>
</x-layouts.app>
