<x-layouts.app title="Bills and payments" :quiet-title="true">
  @php($word = ['paid' => ['Received in full', 'success'], 'part' => ['Part received', 'warning'], 'due' => ['Not received', 'danger'], 'waiting' => ['Not received', 'danger']])
  <div class="wo">
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-receipt"></i></div>
    <div class="me-auto"><h1>Bills and payments</h1>
      <p>{{ $client->name }}: tax invoices and sub-bills sent by <b>{{ $client->agency?->name }}</b>, with the payments received against each and what is still due. View only.</p></div>
  </div>
  <div class="wo-kpis wo-kpis-4" style="grid-template-columns:repeat(4,minmax(0,1fr))">
    <div class="wo-kpi k-blue"><i class="bi bi-receipt"></i><div><div class="l">Bills sent</div><div class="v">{{ $kpis['count'] }}</div></div></div>
    <div class="wo-kpi k-amber"><i class="bi bi-currency-rupee"></i><div><div class="l">Billed</div><div class="v" style="font-size:1.2rem">{{ inr($kpis['billed'], true) }}</div></div></div>
    <div class="wo-kpi k-green"><i class="bi bi-check2-circle"></i><div><div class="l">Received (with TDS)</div><div class="v" style="font-size:1.2rem">{{ inr($kpis['received'], true) }}</div></div></div>
    <div class="wo-kpi k-red"><i class="bi bi-hourglass-split"></i><div><div class="l">Still due</div><div class="v" style="font-size:1.2rem">{{ inr($kpis['due'], true) }}</div></div></div>
  </div>
  @forelse($months as $m)
    <h2 class="h6 fw-bold mt-3 mb-2">{{ \Carbon\CarbonImmutable::parse($m.'-01')->format('F Y') }}</h2>
    @foreach($taxes->filter(fn ($t) => $t->month->format('Y-m') === $m) as $t)
      @php($s = $status[$t->id])
      <div class="wo-card mb-3">
        <div class="p-3 pb-2 d-flex flex-wrap gap-2 align-items-center">
          <div class="me-auto"><b>Tax invoice {{ $t->number }}</b> <span class="small text-secondary">dated {{ $t->invoice_date->format('d M Y') }} · {{ ($t->contract?->contract_type === 'offline') ? 'Work order' : 'GeM contract' }} {{ $t->contract?->contract_no }}</span><br>
            <span class="small">Amount <b>{{ inr($t->rounded_total, true) }}</b> · received {{ inr($s['got'] + $s['deducted'], true) }} · <span @class(['fw-semibold', 'text-danger' => $s['due'] > 0, 'text-success' => $s['due'] <= 0])>{{ $s['due'] > 0 ? 'due '.inr($s['due'], true) : 'paid in full' }}</span></span></div>
          <a class="btn btn-sm wo-btn-pdf" href="{{ route('client.tax-pdf', $t->id) }}" target="_blank"><i class="bi bi-file-earmark-pdf me-1"></i>Tax invoice</a>
          <a class="btn btn-sm wo-btn-pdf" href="{{ route('client.payment-status', $t->id) }}" target="_blank"><i class="bi bi-cash-coin me-1"></i>Payment status</a>
        </div>
        <div class="table-responsive"><table class="table table-sm align-middle wo-table m-0 tax-subbills">
          <thead><tr><th>Sub-bill</th><th>Project</th><th class="num">Amount</th><th>Payment received</th><th class="num">Still due</th><th></th></tr></thead>
          <tbody>@foreach($s['rows'] as $r)
            @php($state = $r['state'] === 'waiting' ? 'due' : $r['state'])
            <tr class="pay-row-{{ $state }}"><td class="mono text-nowrap">{{ $r['bill']->invoice_no }}</td><td>{{ $r['bill']->project?->title ?: $r['bill']->project?->name }}</td>
              <td class="num">{{ inr($r['bill']->rounded_total, true) }}</td>
              <td class="pay-cell">@foreach($r['lines'] as $l)<div class="pay-one"><span class="mono">{{ \App\Services\Payments\TaxPaymentStatus::reference($l->receipt) }}</span> · {{ $l->receipt->credit_date->format('d M Y') }} · <b>{{ inr($l->received, true) }}</b>@if((float) $l->deducted() > 0)<span class="text-secondary"> + {{ inr($l->deducted(), true) }} TDS</span>@endif</div>@endforeach
                <div class="pay-word text-{{ $word[$state][1] }}">{{ $word[$state][0] }}</div></td>
              <td class="num fw-semibold">{{ $r['due'] > 0 ? inr($r['due'], true) : 'Nil' }}</td>
              <td class="text-end"><a class="btn btn-sm wo-btn-pdf" href="{{ route('client.bill-pdf', $r['bill']->id) }}" target="_blank"><i class="bi bi-file-earmark-pdf"></i> Sub-bill</a></td></tr>
          @endforeach</tbody>
        </table></div>
      </div>
    @endforeach
    @php($dm = $direct->filter(fn ($b) => $b->month->format('Y-m') === $m))
    @if($dm->isNotEmpty())
      <div class="wo-card mb-3"><div class="p-3 pb-2"><b>Bills</b></div>
        <div class="table-responsive"><table class="table table-sm align-middle wo-table m-0 tax-subbills">
          <thead><tr><th>Bill no.</th><th>Project</th><th>Date</th><th class="num">Amount</th><th class="num">Received</th><th class="num">Still due</th><th></th></tr></thead>
          <tbody>@foreach($dm as $b)
            @php($d = $directDue[$b->id])
            <tr class="pay-row-{{ $d['due'] <= 0 ? 'paid' : ($d['got'] > 0 ? 'part' : 'due') }}"><td class="mono">{{ $b->invoice_no }}</td><td>{{ $b->project?->title ?: $b->project?->name }}</td><td>{{ $b->invoice_date?->format('d M Y') }}</td>
              <td class="num">{{ inr($b->rounded_total, true) }}</td><td class="num">{{ inr($d['got'], true) }}</td><td class="num fw-semibold">{{ $d['due'] > 0 ? inr($d['due'], true) : 'Nil' }}</td>
              <td class="text-end"><a class="btn btn-sm wo-btn-pdf" href="{{ route('client.bill-pdf', $b->id) }}" target="_blank"><i class="bi bi-file-earmark-pdf"></i> Bill</a></td></tr>
          @endforeach</tbody>
        </table></div></div>
    @endif
  @empty
    <div class="wo-empty"><i class="bi bi-inbox fs-3 d-block mb-2"></i>No bills sent yet.</div>
  @endforelse
  <p class="small text-secondary">Green = received in full, amber = part received, red = not received. Received includes TDS and GST TDS deducted by you. Payments are shown once the agency has checked them against its bank statement.</p>
  </div>
</x-layouts.app>
