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

  <div class="mc-wrap">
    <aside class="mc-nav">
      <div class="mc-nav-h">{{ $month->format('F Y') }}</div>
      @foreach($data['states'] as $key => $st)
        <a href="#mc-{{ $key }}" class="mc-nav-a"><span class="mc-n mc-{{ $st }}">@if($st === 'ok')<i class="bi bi-check-lg"></i>@else{{ $num[$key] }}@endif</span><span>{{ $title[$key] }}<small>{{ collect($data['sections'][$key])->where(0, 'bad')->count() }} problem(s) · {{ collect($data['sections'][$key])->where(0, 'warn')->count() }} waiting</small></span></a>
      @endforeach
      <div class="mc-sum {{ $data['problems'] ? 'mc-sum-bad' : ($data['waiting'] ? 'mc-sum-warn' : 'mc-sum-ok') }}">
        @if($data['problems'])<b>{{ $data['problems'] }} {{ \Illuminate\Support\Str::plural('problem', $data['problems']) }} to fix</b><br>Red lines: the button opens the page where it is fixed.
        @elseif($data['waiting'])<b>No problems.</b> {{ $data['waiting'] }} step(s) still to do (amber).
        @else<b>All complete and matching ✓</b>@endif
      </div>
    </aside>

    <div class="mc-main">
      <div class="wo-kpis">
        <div class="wo-kpi k-{{ ['ok' => 'green', 'warn' => 'amber', 'bad' => 'red'][$data['states']['attendance']] }}"><i class="bi bi-calendar-check"></i><div><div class="l">1 Attendance → sub-bill</div><div class="v">{{ $f['staffOk'] }} / {{ $f['staff'] }} <small class="fs-6 fw-normal">staff match</small></div></div></div>
        <div class="wo-kpi k-{{ ['ok' => 'green', 'warn' => 'amber', 'bad' => 'red'][$data['states']['sub']] }}"><i class="bi bi-receipt"></i><div><div class="l">2 Sub-bills</div><div class="v">{{ $f['billed'] }} / {{ $f['projects'] }} <small class="fs-6 fw-normal">projects</small></div></div></div>
        <div class="wo-kpi k-{{ ['ok' => 'green', 'warn' => 'amber', 'bad' => 'red'][$data['states']['tax']] }}"><i class="bi bi-file-earmark-text"></i><div><div class="l">3 In the tax invoice</div><div class="v">{{ $f['inTax'] }} / {{ $f['billed'] }} <small class="fs-6 fw-normal">sub-bills</small></div></div></div>
        <div class="wo-kpi k-{{ ['ok' => 'green', 'warn' => 'amber', 'bad' => 'red'][$data['states']['pay']] }}"><i class="bi bi-cash-coin"></i><div><div class="l">4 Settled (approved)</div><div class="v" style="font-size:1.05rem">{{ inr($f['settled']) }} <small class="fw-normal">of {{ inr($f['billTotal']) }}</small></div></div></div>
      </div>

      @foreach($data['sections'] as $key => $checks)
        <section class="wo-card mb-3 mc-sec" id="mc-{{ $key }}">
          <div class="mc-sec-h"><span class="mc-n mc-{{ $data['states'][$key] }}">{{ $num[$key] }}</span><h2>{{ $title[$key] }}</h2>
            <span class="small text-secondary">{{ ['attendance' => 'staff on posts this month compared with the attendance sheets', 'sub' => 'every employee in the approved attendance must be a line in the sub-bill, with the same days', 'tax' => 'one tax invoice holding a sub-bill for every project, total = its sub-bills', 'pay' => 'every sub-bill should have its UTR and be fully settled'][$key] }}</span></div>
          <ul class="mc-checks">
            @forelse($checks as [$lvl, $text, $sub, $link, $linkText])
              <li class="mc-{{ $lvl }}-row" data-lvl="{{ $lvl }}"><span class="mc-ic mc-{{ $lvl }}"><i class="bi {{ $icon[$lvl] }}"></i></span>
                <span class="flex-grow-1">{{ $text }}@if($sub)<small>{{ $sub }}</small>@endif</span>
                @if($link)<a class="btn btn-sm {{ $lvl === 'ok' || $lvl === 'info' ? 'wo-btn-line' : 'wo-btn-blue' }} text-nowrap" href="{{ $link }}">{{ $linkText }}</a>@endif</li>
            @empty
              <li class="text-secondary small" data-lvl="none">Nothing to check yet.</li>
            @endforelse
          </ul>

          @if($key === 'sub')
            @php($any = collect($data['people'])->contains(fn ($p) => $p['rows']))
            @if($any)
            <details class="mc-box" @if($data['states']['sub'] === 'bad' || $data['states']['attendance'] === 'bad') open @endif><summary>Employee check – attendance days vs billed days ({{ $f['staff'] }} staff)</summary>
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
          @endif

          @if($key === 'tax' && collect($data['taxRows'])->isNotEmpty())
            <div class="table-responsive mc-box-t"><table class="table table-sm align-middle wo-table m-0">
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
            </table></div>
          @endif

          @if($key === 'pay' && collect($data['payRows'])->isNotEmpty())
            <div class="table-responsive mc-box-t"><table class="table table-sm align-middle wo-table m-0">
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
            </table></div>
          @endif
        </section>
      @endforeach

      <div class="small text-secondary mb-4"><span class="mc-tag mc-ok">✓ OK</span> <span class="mc-tag mc-warn">! waiting / a step to do</span> <span class="mc-tag mc-bad">✗ missing or not matching</span> <span class="mc-tag mc-info">i worth knowing</span> · "Problems only" hides the green lines. Nothing on this page changes any record.</div>
    </div>
  </div>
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
