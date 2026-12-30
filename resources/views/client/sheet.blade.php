@php($days = $sheet->month->daysInMonth)
<x-layouts.app :title="'Attendance '.$sheet->month->format('F Y')" :quiet-title="true">
  <div class="wo">
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-calendar-check"></i></div>
    <div class="me-auto"><h1>{{ $sheet->project->title ?: $sheet->project->name }} · {{ $sheet->month->format('F Y') }}</h1>
      <p>{{ $client->name }} · {{ ($sheet->project->contract?->contract_type === 'offline') ? 'Work order' : 'GeM contract' }} {{ $sheet->project->contract?->contract_no }} · approved{{ $sheet->locked_at ? ' on '.$sheet->locked_at->timezone('Asia/Kolkata')->format('d M Y') : '' }}. View only.</p></div>
    <div class="wo-actions d-flex gap-2 flex-wrap"><a class="btn wo-btn-blue" href="{{ route('client.attendance') }}">Back</a>
      <a class="btn wo-btn-pdf" href="{{ route('client.certificate', $sheet->id) }}" target="_blank"><i class="bi bi-file-earmark-pdf me-1"></i>Certificate</a>
      @if($sheet->certificate_path)<a class="btn wo-btn-pdf" href="{{ route('client.signed', $sheet->id) }}" target="_blank"><i class="bi bi-pen me-1"></i>Signed copy</a>@endif</div>
  </div>
  <div class="wo-card"><div class="table-responsive"><table class="table table-sm align-middle wo-table m-0 cv-sheet">
    <thead><tr><th>#</th><th>Name</th>@for($d = 1; $d <= $days; $d++)<th class="text-center">{{ $d }}</th>@endfor<th class="text-end">Days</th></tr></thead>
    <tbody>@foreach($sheet->orderedEntries() as $i => $e)
      <tr><td>{{ $i + 1 }}</td><td class="text-nowrap">{{ $e->employee?->displayName() }} <span class="mono small text-secondary">{{ $e->employee?->emp_code }}</span></td>
        @for($d = 1; $d <= $days; $d++)@php($c = $e->codes[$d] ?? $e->codes[(string) $d] ?? '')<td class="text-center c-{{ $c }}">{{ $c }}</td>@endfor
        <td class="text-end fw-semibold">{{ rtrim(rtrim((string) $e->paid_days, '0'), '.') }}</td></tr>
    @endforeach</tbody>
  </table></div></div>
  <p class="small text-secondary mt-2">P = present, A = absent, CL / EL = leave, HOL = holiday, SAT / SUN = weekly off, HD = half day. (R) = reliever, not billed.</p>
  </div>
</x-layouts.app>
