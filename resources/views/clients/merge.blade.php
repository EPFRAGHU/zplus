<x-layouts.app title="Merge into one client" crumb="Masters / <a href='{{ route('clients.index') }}'>Clients</a> / <span class='text-danger'>Merge</span>">
  <div class="alert alert-warning small">
    <b>Take a database backup first</b> and check it ends with <span class="mono">-- Dump completed</span>.
    Choose the client to <b>keep</b> and tick the duplicate client(s) to <b>merge</b> into it (the same client entered twice or three times).
    Their work orders, employees, tax invoices and payments move to the client you keep, which takes the name written below; the emptied
    clients are then removed. Clients not ticked (e.g. ASI, CPWD) stay as they are. Bill amounts and bill numbers do not change. Every move is recorded in the Activity log.
  </div>
  @forelse($rows as $r)
    @php($a = $r['agency'])
    <form method="post" action="{{ route('clients.merge.store') }}" class="z-card mb-3">
      @csrf
      <input type="hidden" name="agency_id" value="{{ $a->id }}">
      <div class="z-card-h"><h2>{{ $a->name }}</h2>
        <span class="small text-secondary">{{ $r['clients']->count() }} {{ \Illuminate\Support\Str::plural('client', $r['clients']->count()) }}</span></div>
      <div class="table-responsive"><table class="table table-sm mb-0">
        <thead><tr><th style="width:7%">Keep</th><th style="width:7%">Merge</th><th>Client now</th>@foreach($labels as $label)<th class="num">{{ ucfirst($label) }}</th>@endforeach</tr></thead>
        <tbody>
        @foreach($r['clients'] as $row)
          <tr><td><input class="form-check-input cm-keep" type="radio" name="target_id" value="{{ $row['client']->id }}" id="t-{{ $row['client']->id }}" data-name="{{ $row['client']->name }}" @checked($r['suggested']?->id === $row['client']->id) required></td>
            <td><input class="form-check-input cm-merge" type="checkbox" name="merge[]" value="{{ $row['client']->id }}" id="m-{{ $row['client']->id }}" @checked(in_array($row['client']->id, (array) old('merge', []), false))></td>
            <td><label for="t-{{ $row['client']->id }}">{{ $row['client']->name }}</label>@if($row['client']->short_code)<span class="small text-secondary ms-1">({{ $row['client']->short_code }})</span>@endif</td>
            @foreach($labels as $table => $label)<td class="num">{{ $row['counts'][$table] }}</td>@endforeach</tr>
        @endforeach
        </tbody></table></div>
      <div class="p-3 row g-2 align-items-end">
        <div class="col-md-7"><label class="form-label small text-secondary mb-1" for="n-{{ $a->id }}">Name of the client after the merge</label>
          <input class="form-control cm-name" id="n-{{ $a->id }}" name="name" value="{{ old('name', $r['suggested']?->name) }}" required maxlength="255"></div>
        <div class="col-md-3"><label class="form-label small text-secondary mb-1" for="c-{{ $a->id }}">Type MERGE to confirm</label>
          <input class="form-control mono" id="c-{{ $a->id }}" name="confirm" autocomplete="off" required pattern="MERGE"></div>
        <div class="col-md-2"><button class="btn btn-danger w-100" @disabled($r['clients']->count() === 1)>Merge</button></div>
        @if($r['clients']->count() === 1)<div class="col-12 small text-success"><i class="bi bi-check-circle me-1"></i>Only one client: nothing to merge.</div>@endif
      </div>
    </form>
  @empty
    <div class="z-card p-4 text-center text-secondary">No clients yet.</div>
  @endforelse
  <script>
    // The client kept cannot also be merged; choosing it fills the name box (owner, 15 Dec 2026).
    document.querySelectorAll('form').forEach(function (f) {
      const sync = function (fillName) {
        const keep = f.querySelector('.cm-keep:checked');
        f.querySelectorAll('.cm-merge').forEach(function (m) {
          const kept = keep && m.value === keep.value;
          m.disabled = kept; if (kept) m.checked = false;
        });
        const n = f.querySelector('.cm-name');
        if (fillName && keep && n) n.value = keep.dataset.name;
      };
      f.querySelectorAll('.cm-keep').forEach(function (r) { r.addEventListener('change', function () { sync(true); }); });
      sync(false);
    });
  </script>
</x-layouts.app>
