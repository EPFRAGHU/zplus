<x-layouts.app title="Pay rules" crumb="Work orders / <span class='text-danger'>Pay rules</span>" :quiet-title="true">
  @php($v = fn ($k, $d = null) => old($k, $rule?->{$k} ?? $d))
  <div class="wo">
    <div class="wo-head">
      <div class="wo-head-icon"><i class="bi bi-sliders"></i></div>
      <div class="me-auto"><h1>Pay rules – {{ $contract->contract_no }}</h1>
        <p>{{ $contract->client?->name }} · how this work order's staff are paid: man-day working, no work no pay, everything pro rata. Used by the salary payout sheet, bank letter and register of wages. The bill is not changed by these rules.
          @unless($canEdit) Only the owner (Super Admin) can change them.@endunless</p></div>
      <a class="btn wo-btn-blue" href="{{ route('contracts.show', $contract) }}"><i class="bi bi-arrow-left me-1"></i>Work order</a>
    </div>
    @if(! $rule)<div class="alert alert-info py-2">No pay rules yet: this work order is paid as before (rate × days, no day limit). Choose a ready setting below and save to start.</div>@endif
    @if($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif

    <form method="post" action="{{ route('contracts.pay-rule.update', $contract) }}" id="payRuleForm">@csrf @method('put')
      <fieldset @disabled(! $canEdit)>
      @if($canEdit)
      <div class="wo-card p-3 mb-3"><h2 class="wo-sec"><span>1</span>Ready settings</h2><p class="wo-sec-note">From your own wage sheets. A click fills the form; nothing is saved until you press Save.</p>
        <div class="d-flex flex-wrap gap-2">@foreach(\App\Http\Controllers\WageRuleController::PRESETS as $k => $p)<button type="button" class="btn btn-sm wo-btn-blue" data-preset='@json($p)'>{{ $p['label'] }}</button>@endforeach</div>
      </div>
      @endif
      <div class="wo-card p-3 mb-3"><h2 class="wo-sec"><span>{{ $canEdit ? 2 : 1 }}</span>Days and EPF</h2><div class="row g-3">
        <div class="col-md-6"><div class="form-check form-switch mt-2"><input type="hidden" name="day_cap" value="0"><input class="form-check-input" type="checkbox" role="switch" name="day_cap" value="1" id="day_cap" @checked($v('day_cap', true))>
          <label class="form-check-label" for="day_cap"><b>Pay at most 26 days in a 30-day month, 27 in a 31-day month</b> (24 / 25 in February). Off for double duty (OCC) or fixed monthly pay.</label></div></div>
        <div class="col-md-3"><label class="form-label">Employee EPF 12% on</label>
          <select name="epf_base" id="epf_base" class="form-select"><option value="wages" @selected($v('epf_base', 'wages') === 'wages')>Wages earned (up to the EPF ceiling)</option><option value="per_day" @selected($v('epf_base') === 'per_day')>Days × ₹ a day (CRPF)</option></select></div>
        <div class="col-md-3"><label class="form-label">₹ a day for EPF</label><input name="epf_per_day" id="epf_per_day" class="form-control" inputmode="decimal" value="{{ $v('epf_per_day') }}" placeholder="500"></div>
      </div></div>
      <div class="wo-card p-3 mb-3"><h2 class="wo-sec"><span>{{ $canEdit ? 3 : 2 }}</span>Extra hours and bonus</h2><p class="wo-sec-note">Leave empty when not used. Extra hours are entered each month on the project's "Extras &amp; recovery" page.</p><div class="row g-3">
        <div class="col-md-3"><label class="form-label">Extra hours: ₹ an hour</label><input name="extra_hour_rate" id="extra_hour_rate" class="form-control" inputmode="decimal" value="{{ $v('extra_hour_rate') }}" placeholder="114.75"></div>
        <div class="col-md-3"><label class="form-label">Most hours paid a month</label><input name="extra_hours_max" id="extra_hours_max" class="form-control" inputmode="numeric" value="{{ $v('extra_hours_max') }}" placeholder="50"></div>
        <div class="col-md-3"><label class="form-label">Bonus: ₹ a day worked</label><input name="bonus_per_day" id="bonus_per_day" class="form-control" inputmode="decimal" value="{{ $v('bonus_per_day') }}" placeholder="57.72"></div>
        <div class="col-md-3"><label class="form-label">Note</label><input name="note" class="form-control" maxlength="255" value="{{ $v('note') }}"></div>
      </div></div>
      <div class="wo-card p-3 mb-3"><h2 class="wo-sec"><span>{{ $canEdit ? 4 : 3 }}</span>Monthly bonus and allowance per post</h2><p class="wo-sec-note">For 26 days; paid pro rata (days ÷ 26, at most 26) on top of the net wages, as at OCC. Leave empty when not used.</p>
        <div class="table-responsive"><table class="table table-sm align-middle wo-table mb-0"><thead><tr><th>Post</th><th class="num">Rate (₹)</th><th style="width:180px">Bonus a month (₹)</th><th style="width:180px">Allowance a month (₹)</th></tr></thead><tbody>
          @foreach($posts as $p)<tr><td>{{ $p->designation }} <span class="wo-meta">{{ $p->project?->code }}</span></td><td class="num">{{ number_format((float) $p->rate, 2) }}{{ $p->man_day_rate ? ' / day' : '' }}</td>
            <td><input name="posts[{{ $p->id }}][bonus_monthly]" class="form-control form-control-sm" inputmode="decimal" value="{{ old("posts.{$p->id}.bonus_monthly", $postRules->get($p->id)?->bonus_monthly) }}"></td>
            <td><input name="posts[{{ $p->id }}][allowance_monthly]" class="form-control form-control-sm" inputmode="decimal" value="{{ old("posts.{$p->id}.allowance_monthly", $postRules->get($p->id)?->allowance_monthly) }}"></td></tr>@endforeach
        </tbody></table></div>
      </div>
      </fieldset>
      @if($canEdit)<div class="wo-savebar"><a class="btn wo-btn-line" href="{{ route('contracts.show', $contract) }}">Cancel</a><button class="btn btn-primary">Save pay rules</button></div>@endif
    </form>
    @if($canEdit && $rule)
      <form method="post" action="{{ route('contracts.pay-rule.destroy', $contract) }}" class="mt-2" onsubmit="return confirm('Remove the pay rules? This work order is then paid as before (rate × days, no day limit, no bonus / allowance / recovery).')">@csrf @method('delete')
        <button class="btn btn-sm btn-outline-danger">Remove pay rules</button></form>
    @endif
  </div>
  <script>
    document.querySelectorAll('[data-preset]').forEach(b => b.addEventListener('click', () => {
      const p = JSON.parse(b.dataset.preset), f = document.getElementById('payRuleForm');
      f.querySelector('#day_cap').checked = !!p.day_cap;
      f.querySelector('#epf_base').value = p.epf_base || 'wages';
      ['epf_per_day', 'extra_hour_rate', 'extra_hours_max', 'bonus_per_day'].forEach(k => f.querySelector('#' + k).value = p[k] ?? '');
    }));
  </script>
</x-layouts.app>
