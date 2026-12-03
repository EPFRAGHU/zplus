{{-- Replacements (owner, 3 Dec 2026): who left which post, on which day, and who took the place. --}}
<x-layouts.app title="Replacements" crumb="Masters / <span class='text-danger'>Replacements</span>" :quiet-title="true">
  <div class="wo">
    <div class="wo-head">
      <div class="wo-head-icon"><i class="bi bi-arrow-left-right"></i></div>
      <div class="me-auto"><h1>Replacements – {{ $workingAgency?->name ?? 'Both agencies' }}</h1><p>Staff who left a post and the person who took the place. Use <b>Replace</b> on the Posts page to enter one.</p></div>
      <div class="wo-actions d-flex gap-2 flex-wrap">
        <a class="btn wo-btn-excel" href="{{ route('replacements.index', array_filter(['month' => $month?->format('Y-m'), 'format' => 'excel'])) }}"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
        <a class="btn wo-btn-blue" href="{{ route('posts.index') }}"><i class="bi bi-diagram-3 me-1"></i>Posts</a>
      </div>
    </div>
    <form class="wo-bar" method="GET">
      <label class="d-flex align-items-center gap-2 small">Month of the last working day <input type="month" name="month" class="form-control form-control-sm w-auto" value="{{ $month?->format('Y-m') }}"></label>
      <button class="btn btn-sm wo-btn-blue">Show</button>@if($month)<a class="btn btn-sm wo-btn-line" href="{{ route('replacements.index') }}">All months</a>@endif
    </form>
    <div class="wo-card"><div class="wo-body"><div class="table-responsive"><table class="table table-sm align-middle wo-table mb-0">
      <thead><tr><th>Agency / work order</th><th>Post</th><th>Left</th><th>Last working day</th><th>Reason</th><th>Replaced by</th><th>Joined</th><th>Entered</th></tr></thead>
      <tbody>
      @forelse($rows as $x)
        <tr><td class="small">{{ $x->post?->project->contract->agency->code }} · {{ $x->post?->project->contract->contract_no }}</td>
          <td><a href="{{ route('posts.history', $x->post) }}" class="fw-semibold text-decoration-none">{{ $x->post?->designation }}</a> <span class="badge text-bg-light border">{{ $x->post?->project->code }}</span></td>
          <td>@if($x->oldEmployee)<a href="{{ route('employees.show', $x->oldEmployee) }}">{{ $x->oldEmployee->name }}</a> <span class="small text-secondary">{{ $x->oldEmployee->emp_code }}</span>@endif</td>
          <td>{{ $x->last_working_day->format('d.m.Y') }}</td>
          <td>{{ $x->reasonLabel() }}@if($x->note)<div class="small text-secondary">{{ $x->note }}</div>@endif</td>
          <td>@if($x->newEmployee)<a href="{{ route('employees.show', $x->newEmployee) }}">{{ $x->newEmployee->name }}</a> <span class="small text-secondary">{{ $x->newEmployee->emp_code }}</span>@if($x->newEmployee->status === 'inactive' && ! $x->newEmployee->exit_date)<span class="badge text-bg-warning ms-1">waiting for approval</span>@endif @endif</td>
          <td>{{ $x->joining_date->format('d.m.Y') }}</td>
          <td class="small text-secondary">{{ $x->creator?->name }}<br>{{ $x->created_at->format('d.m.Y') }}</td></tr>
      @empty
        <tr><td colspan="8" class="text-secondary py-3">No replacements{{ $month ? ' with a last working day in '.$month->format('F Y') : '' }} yet.</td></tr>
      @endforelse
      </tbody></table></div></div></div>
  </div>
</x-layouts.app>
