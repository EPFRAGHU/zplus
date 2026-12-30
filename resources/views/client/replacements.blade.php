<x-layouts.app title="Replacements" :quiet-title="true">
  <div class="wo">
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-arrow-left-right"></i></div>
    <div class="me-auto"><h1>Replacements</h1>
      <p>{{ $client->name }}: who left a post, and who joined in their place. View only.</p></div>
  </div>
  <div class="wo-card"><div class="table-responsive"><table class="table align-middle wo-table m-0">
    <thead><tr><th>Project</th><th>Post</th><th>Left</th><th>Last working day</th><th>Reason</th><th>Joined in place</th><th>Joining date</th></tr></thead>
    <tbody>
    @forelse($rows as $r)
      <tr><td>{{ $r->post?->project?->name }}</td><td>{{ $r->post?->designation }}</td>
        <td>{{ $r->oldEmployee?->name }} <span class="mono small text-secondary">{{ $r->oldEmployee?->emp_code }}</span></td>
        <td>{{ $r->last_working_day?->format('d M Y') }}</td><td class="small">{{ $r->reasonLabel() }}</td>
        <td>@if($r->newEmployee){{ $r->newEmployee->name }} <span class="mono small text-secondary">{{ $r->newEmployee->emp_code }}</span>@else<span class="text-secondary">—</span>@endif</td>
        <td>{{ $r->joining_date?->format('d M Y') ?? '—' }}</td></tr>
    @empty
      <tr><td colspan="7" class="text-center text-secondary py-4">No replacements yet.</td></tr>
    @endforelse
    </tbody>
  </table></div></div>
  </div>
</x-layouts.app>
