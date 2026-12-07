<x-layouts.app title="Month Check" crumb="Overview / <span class='text-danger'>Month Check</span>" :quiet-title="true">
  {{-- Month Check (owner, 7 Dec 2026): employee → attendance → sub-bill → tax invoice → payment for one work order and month. Read only. --}}
  @php
    $icon = ['ok' => 'bi-check-lg', 'warn' => 'bi-exclamation-lg', 'bad' => 'bi-x-lg', 'info' => 'bi-info-lg'];
    $num = ['attendance' => 1, 'sub' => 2, 'tax' => 3, 'pay' => 4];
    $title = ['attendance' => 'Attendance', 'sub' => 'Sub-bills', 'tax' => 'Tax invoice', 'pay' => 'Payments received'];
    $resultTag = ['match' => ['ok', 'Match'], 'not_billed' => ['bad', 'Not in sub-bill'], 'not_in_sheet' => ['bad', 'Billed, not in attendance'], 'days_differ' => ['bad', 'Days differ'],
      'missing_att' => ['bad', 'Missing from attendance'], 'waiting' => ['warn', 'Attendance not locked'], 'no_bill' => ['warn', 'No sub-bill yet']];
  @endphp
  <div class="wo">
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-clipboard-check"></i></div>
    <div class="me-auto"><h1>Month Check{{ $contract ? ' – '.$month->format('F Y') : '' }}</h1>
      <p>Checks that every employee is in the attendance, every attendance line is in the sub-bill with the same days, every sub-bill is in the tax invoice, and every sub-bill has its payment (UTR) and is settled. Read only: it changes nothing. Each line has a button to the page where it is fixed.</p></div>
  </div>

  <form method="get" class="wo-bar" action="{{ route('month-check.index') }}">
    <label class="wo-pick"><span>Agency:</span><select name="agency" class="form-select" onchange="this.form.contract.value='';this.form.submit()"><option value="">All</option>@foreach($agencies as $a)<option value="{{ $a->id }}" @selected($agency === $a->id)>{{ $a->name }}</option>@endforeach</select></label>
    <label class="wo-pick"><span>Work order:</span><select name="contract" class="form-select" onchange="this.form.submit()">@foreach($contracts as $c)<option value="{{ $c->id }}" @selected($contract?->id === $c->id)>{{ $c->contract_no }} · {{ $c->agency?->code }} · {{ $c->client?->short_code ?: $c->client?->name }}</option>@endforeach</select></label>
    <div class="wo-pick"><span>Month:</span><x-month-picker :value="$month->format('Y-m')" /></div>
    <label class="wo-pick mc-only-pick"><input type="checkbox" id="mcOnly" class="form-check-input me-1"> <span>Problems only</span></label>
    <button class="btn wo-btn-primary">Show</button>
  </form>

  @if(! $data)
    <div class="wo-card p-4 text-center text-secondary">No work order to check.</div>
  @else
  @php($f = $data['figures'])
  <div class="small text-secondary mb-2">Agency: <b class="text-body">{{ $contract->agency?->name }}</b> · Client: <b class="text-body">{{ $contract->client?->name }}</b> · Work order: <a class="mono" href="{{ route('contracts.show', $contract) }}">{{ $contract->contract_no }}</a> · {{ $f['projects'] }} {{ \Illuminate\Support\Str::plural('project', $f['projects']) }}</div>

  {{-- Four steps side by side, left to right (owner, 8 Dec 2026); each check on one line; the detail tables below. --}}
  <div class="mc-summary mc-sum {{ $data['problems'] ? 'mc-sum-bad' : ($data['waiting'] ? 'mc-sum-warn' : 'mc-sum-ok') }}">
    @if($data['problems'])<b>{{ $data['problems'] }} {{ \Illuminate\Support\Str::plural('problem', $data['problems']) }} to fix</b> · red lines: the button opens the page where it is fixed.
    @elseif($data['waiting'])<b>No problems.</b> {{ $data['waiting'] }} step(s) still to do (amber).
    @else<b>All complete and matching ✓</b>@endif
  </div>
  <div class="wo-kpis">
    <div class="wo-kpi k-{{ ['ok' => 'green', 'warn' => 'amber', 'bad' => 'red'][$data['states']['attendance']] }}"><i class="bi bi-calendar-check"></i><div><div class="l">1 Attendance → sub-bill</div><div class="v">{{ $f['staffOk'] }} / {{ $f['staff'] }} <small class="fs-6 fw-normal">staff match</small></div></div></div>
    <div class="wo-kpi k-{{ ['ok' => 'green', 'warn' => 'amber', 'bad' => 'red'][$data['states']['sub']] }}"><i class="bi bi-receipt"></i><div><div class="l">2 Sub-bills</div><div class="v">{{ $f['billed'] }} / {{ $f['projects'] }} <small class="fs-6 fw-normal">projects</small></div></div></div>
    <div class="wo-kpi k-{{ ['ok' => 'green', 'warn' => 'amber', 'bad' => 'red'][$data['states']['tax']] }}"><i class="bi bi-file-earmark-text"></i><div><div class="l">3 In the tax invoice</div><div class="v">{{ $f['inTax'] }} / {{ $f['billed'] }} <small class="fs-6 fw-normal">sub-bills</small></div></div></div>
    <div class="wo-kpi k-{{ ['ok' => 'green', 'warn' => 'amber', 'bad' => 'red'][$data['states']['pay']] }}"><i class="bi bi-cash-coin"></i><div><div class="l">4 Settled (approved)</div><div class="v" style="font-size:1.05rem">{{ inr($f['settled']) }} <small class="fw-normal">of {{ inr($f['billTotal']) }}</small></div></div></div>
  </div>


  <div class="mc-cols">
    @foreach($data['sections'] as $key => $checks)
      <section class="wo-card mc-sec" id="mc-{{ $key }}">
        <div class="mc-sec-h"><span class="mc-n mc-{{ $data['states'][$key] }}">{{ $num[$key] }}</span><h2>{{ $title[$key] }}</h2>
          <span class="mc-count">{{ collect($checks)->where(0, 'bad')->count() }} problem(s) · {{ collect($checks)->where(0, 'warn')->count() }} waiting</span>
          <p class="mc-sec-d">{{ ['attendance' => 'Staff on posts this month vs the attendance sheets', 'sub' => 'Every employee in the approved attendance billed, same days', 'tax' => 'A sub-bill of every project in the tax invoice, total matching', 'pay' => 'Every sub-bill with its UTR and fully settled'][$key] }}</p></div>
        <ul class="mc-checks">
          @forelse(\App\Services\Reports\MonthCheck::grouped($checks) as $g)
            <li class="mc-{{ $g['lvl'] }}-row" data-lvl="{{ $g['lvl'] }}"><span class="mc-ic mc-{{ $g['lvl'] }}"><i class="bi {{ $icon[$g['lvl']] }}"></i></span>
              <span class="mc-t">@if($g['label'])<b class="mc-p">{{ $g['label'] }}</b> @endif @foreach($g['parts'] as $i => $part)<span class="mc-part mc-part-{{ $part['lvl'] }}">{{ $part['text'] }}@if($part['sub']) <small>· {{ $part['sub'] }}</small>@endif</span>@if(! $loop->last)<span class="mc-sep"> · </span>@endif @endforeach</span>
              @if($g['link'])<a class="btn btn-sm mc-go {{ in_array($g['lvl'], ['ok', 'info'], true) ? 'wo-btn-line' : 'wo-btn-blue' }}" href="{{ $g['link'] }}" title="{{ $g['linkText'] }}" aria-label="{{ $g['linkText'] }}"><i class="bi bi-box-arrow-up-right"></i></a>@endif</li>
          @empty
            <li class="text-secondary small" data-lvl="none">Nothing to check yet.</li>
          @endforelse
        </ul>
        @php($details = ['sub' => collect($data['people'])->contains(fn ($p) => $p['rows']), 'tax' => collect($data['taxRows'])->isNotEmpty(), 'pay' => collect($data['payRows'])->isNotEmpty()])
        @if($details[$key] ?? false)<a class="mc-more" href="#mc-d-{{ $key }}">Details below <i class="bi bi-arrow-down-short"></i></a>@endif
      </section>
    @endforeach
  </div>

  <div class="mc-details">
      @php($any = collect($data['people'])->contains(fn ($p) => $p['rows']))
      @if($any)
      <details class="wo-card mc-detail" id="mc-d-sub" @if($data['states']['sub'] === 'bad' || $data['states']['attendance'] === 'bad') open @endif><summary>Employee check – attendance days vs billed days ({{ $f['staff'] }} staff)</summary>
        <div class="table-responsive"><table class="table table-sm align-middle wo-table m-0 mc-table">
          <thead><tr><th>Emp. ID</th><th>Name</th><th>Post</th><th class="num">Attendance days</th><th class="num">Billed days</th><th class="num">Billed amount</th><th>Result</th></tr></thead>
          <tbody>
          @foreach($data['people'] as $p)
            @continue(! $p['rows'])
            <tr class="mc-grp"><td colspan="7"><span class="wo-code">{{ $p['project']->code }}</span> {{ $p['bill']?->invoice_no ?? 'no sub-bill yet' }}</td></tr>
            @foreach($p['rows'] as $r)
              @php([$lvl, $label] = $resultTag[$r['result']])
              <tr class="mc-{{ $lvl }}-row" data-lvl="{{ $lvl }}"><td class="mono">{{ $r['code'] ?? '—' }}</td><td>{{ $r['name'] }}</td><td class="small">{{ $r['post'] }}</td>
                <td class="num">{{ $r['att'] ?? '—' }}</td><td class="num">{{ $r['billed'] ?? '—' }}</td><td class="num">{{ $r['amount'] !== null ? inr($r['amount']) : '—' }}</td>
                <td><span class="mc-tag mc-{{ $lvl }}">{{ $label }}</span></td></tr>
            @endforeach
          @endforeach
          </tbody>
        </table></div>
      </details>
      @endif
      @if(collect($data['taxRows'])->isNotEmpty())
        <div class="wo-card mc-detail" id="mc-d-tax"><div class="mc-detail-h">Tax invoice – sub-bill of every project</div><div class="table-responsive"><table class="table table-sm align-middle wo-table m-0">
          <thead><tr><th>Project</th><th>Sub-bill</th><th>Sub-bill status</th><th class="num">Sub-bill total</th><th>In tax invoice?</th></tr></thead>
          <tbody>
          @foreach($data['taxRows'] as $r)
            @php($b = $r['bill'])
            @php($lvl = ! $b ? ($r['expected'] ? 'bad' : 'ok') : ($b->tax_invoice_id ? 'ok' : 'bad'))
            <tr class="mc-{{ $lvl }}-row" data-lvl="{{ $lvl }}"><td><span class="wo-code">{{ $r['project']?->code }}</span></td>
              <td>@if($b)<a class="mono" href="{{ route('invoices.show', $b) }}">{{ $b->invoice_no }}</a>@else<span class="text-danger">{{ $r['expected'] ? 'not made' : 'no staff this month' }}</span>@endif</td>
              <td>@if($b)<x-status :value="$b->status" />@else—@endif</td>
              <td class="num">{{ $b ? inr($b->rounded_total) : '—' }}</td>
              <td>@if($b?->taxInvoice)<span class="text-success fw-semibold">✓</span> <a class="mono" href="{{ route('tax-invoices.show', $b->taxInvoice) }}">{{ $b->taxInvoice->number }}</a> <x-status :value="$b->taxInvoice->status" />@elseif($b)<span class="text-danger fw-semibold">✗ Not included</span>@elseif($r['expected'])<span class="text-danger fw-semibold">✗ Missing</span>@else—@endif</td></tr>
          @endforeach
          </tbody>
        </table></div></div>
      @endif
      @if(collect($data['payRows'])->isNotEmpty())
        <div class="wo-card mc-detail" id="mc-d-pay"><div class="mc-detail-h">Payments – UTR of every sub-bill</div><div class="table-responsive"><table class="table table-sm align-middle wo-table m-0">
          <thead><tr><th>Sub-bill</th><th class="num">Bill total</th><th>UTR / cheque</th><th>Credit date</th><th class="num">Received (net)</th><th class="num">TDS + GST TDS</th><th class="num">Settles</th><th>Status</th><th>Note</th></tr></thead>
          <tbody>
          @foreach($data['payRows'] as $r)
            @php($l = $r['line'])
            @php($rc = $r['receipt'])
            @php($lvl = ! $rc ? ($r['bill']->status === 'paid' ? 'ok' : 'warn') : (collect($r['flags'])->intersect(['credit date before the bill month', 'UTR entered twice'])->isNotEmpty() ? 'bad' : ($rc->status === 'approved' ? 'ok' : 'warn')))
            <tr class="mc-{{ $lvl }}-row" data-lvl="{{ $lvl }}"><td><a class="mono" href="{{ route('invoices.show', $r['bill']) }}">{{ $r['bill']->invoice_no }}</a></td>
              <td class="num">{{ inr($r['bill']->rounded_total) }}</td>
              @if($rc)
                <td><a class="mono" href="{{ route('payments.show', $rc) }}">{{ $rc->reference() ?: '—' }}</a> <span class="small text-secondary">{{ strtoupper($rc->mode) }}</span></td>
                <td class="text-nowrap">{{ $rc->credit_date?->format('d M Y') ?? '—' }}</td>
                <td class="num">{{ inr($l->received) }}</td><td class="num">{{ inr($l->deducted()) }}</td><td class="num">{{ inr($l->settled()) }}</td>
                <td>{{ \App\Models\PaymentReceipt::STATUSES[$rc->status] ?? $rc->status }}</td>
                <td class="small">@foreach($r['flags'] as $fl)<span class="mc-tag {{ $fl === 'shared UTR' ? 'mc-info' : 'mc-bad' }}">{{ $fl }}</span> @endforeach</td>
              @else
                <td colspan="6" class="text-secondary small">no payment entered</td><td></td>
              @endif
            </tr>
          @endforeach
          </tbody>
        </table></div></div>
      @endif
  </div>
  <div class="small text-secondary mb-4"><span class="mc-tag mc-ok">✓ OK</span> <span class="mc-tag mc-warn">! waiting / a step to do</span> <span class="mc-tag mc-bad">✗ missing or not matching</span> <span class="mc-tag mc-info">i worth knowing</span> · "Problems only" hides the green lines. Nothing on this page changes any record.</div>
  @endif
  </div>
  <script>
    (function () {
      const box = document.getElementById('mcOnly');
      if (!box) return;
      let on = false; try { on = localStorage.getItem('mcOnly') === '1'; } catch (e) {}
      const apply = () => document.querySelectorAll('[data-lvl="ok"]').forEach(el => el.classList.toggle('d-none', box.checked));
      box.checked = on; apply();
      box.addEventListener('change', () => { try { localStorage.setItem('mcOnly', box.checked ? '1' : '0'); } catch (e) {} apply(); });
    })();
  </script>
</x-layouts.app>
