<x-layouts.app title="Pay rules" crumb="Work orders / <span class='text-danger'>Pay rules</span>" :quiet-title="true">
  @php($v = fn ($k, $d = null) => old($k, $rule?->{$k} ?? $d))
  @php($pc = fn ($x) => is_numeric($x) && str_contains((string) $x, '.') ? rtrim(rtrim((string) $x, '0'), '.') : (string) $x)
  <div class="wo">
    <div class="wo-head">
      <div class="wo-head-icon"><i class="bi bi-sliders"></i></div>
      <div class="me-auto"><h1>Pay rules – {{ $contract->contract_no }}</h1>
        <p>{{ $contract->client?->name }} · how this work order's staff are paid (man-day working, no work no pay, everything pro rata) and how its bill is made. Used by the salary payout sheet, bank letter, register of wages and the bill. With pay rules, each month's bill is the tax invoice itself (no sub-bills).
          @if(! $canEdit) Only Super Admins and Accounts can change them.@elseif(! $canSaveNow) Your changes go to a Super Admin for approval; the rules in force stay until approved.@endif</p></div>
      <a class="btn wo-btn-blue" href="{{ route('contracts.show', $contract) }}"><i class="bi bi-arrow-left me-1"></i>Work order</a>
    </div>
    @if(! $rule)<div class="alert alert-info py-2">No pay rules yet: this work order is paid as before (rate × days, no day limit). Choose a ready setting below and save to start.</div>@endif
    @if($errors->any())<div class="alert alert-danger py-2">{{ $errors->first() }}</div>@endif
    @foreach($pending as $pa)
      <div class="alert alert-warning py-2"><b>Waiting for Super Admin approval:</b> {{ count($pa->changes) }} {{ \Illuminate\Support\Str::plural('change', count($pa->changes)) }} sent by {{ $pa->submitter?->name ?? '—' }} on {{ $pa->submitted_at?->format('d.m.Y H:i') }}
        ({{ collect($pa->changes)->keys()->take(4)->implode(', ') }}{{ count($pa->changes) > 4 ? ' …' : '' }}). The form below shows the rules in force; sending again replaces this request.
        <a href="{{ route('approvals.index') }}">Open Approvals</a></div>
    @endforeach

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
          <select name="epf_base" id="epf_base" class="form-select"><option value="wages" @selected($v('epf_base', 'wages') === 'wages')>Wages earned (up to the EPF ceiling)</option><option value="per_day" @selected($v('epf_base') === 'per_day')>Days × ₹ a day (CRPF)</option><option value="fixed" @selected($v('epf_base') === 'fixed')>Fixed wage for 26 days, pro rata (CPWD)</option></select></div>
        <div class="col-md-3"><label class="form-label">₹ a day for EPF</label><input name="epf_per_day" id="epf_per_day" class="form-control" inputmode="decimal" value="{{ $v('epf_per_day') }}" placeholder="500"></div>
        <div class="col-md-3"><label class="form-label">Fixed EPF wage (26 days)</label><input name="epf_fixed" id="epf_fixed" class="form-control" inputmode="decimal" value="{{ $v('epf_fixed') }}" placeholder="15000"></div>
        <div class="col-md-3"><div class="form-check form-switch mt-4"><input type="hidden" name="pay_paise" value="0"><input class="form-check-input" type="checkbox" role="switch" name="pay_paise" value="1" id="pay_paise" @checked($v('pay_paise', true))><label class="form-check-label" for="pay_paise">Pay to the paisa (as in your wage sheets)</label></div></div>
        <div class="col-md-3"><div class="form-check form-switch mt-4"><input type="hidden" name="tds" value="0"><input class="form-check-input" type="checkbox" role="switch" name="tds" value="1" id="tds" @checked($v('tds', false))><label class="form-check-label" for="tds">Deduct TDS 2% from salary</label></div></div>
      </div></div>
      <div class="wo-card p-3 mb-3"><h2 class="wo-sec"><span>{{ $canEdit ? 3 : 2 }}</span>Extra hours and bonus</h2><p class="wo-sec-note">Leave empty when not used. Extra hours are entered under each day in the attendance (OT boxes) or on the project's "Extras &amp; recovery" page.</p><div class="row g-3">
        <div class="col-md-3"><label class="form-label">Extra hours paid</label><select name="extra_hour_mode" id="extra_hour_mode" class="form-select"><option value="fixed" @selected($v('extra_hour_mode', 'fixed') === 'fixed')>At a fixed ₹ an hour</option><option value="double" @selected($v('extra_hour_mode') === 'double')>Double rate: day rate ÷ 4 an hour (ASI)</option></select></div>
        <div class="col-md-3"><label class="form-label">Extra hours: ₹ an hour</label><input name="extra_hour_rate" id="extra_hour_rate" class="form-control" inputmode="decimal" value="{{ $v('extra_hour_rate') }}" placeholder="114.75"></div>
        <div class="col-md-3"><label class="form-label">Most hours paid a month</label><input name="extra_hours_max" id="extra_hours_max" class="form-control" inputmode="numeric" value="{{ $v('extra_hours_max') }}" placeholder="50"></div>
        <div class="col-md-3"><label class="form-label">Bonus: ₹ a day worked</label><input name="bonus_per_day" id="bonus_per_day" class="form-control" inputmode="decimal" value="{{ $v('bonus_per_day') }}" placeholder="57.72"></div>
        <div class="col-md-6"><label class="form-label">Note</label><input name="note" class="form-control" maxlength="255" value="{{ $v('note') }}"></div>
      </div></div>
      <div class="wo-card p-3 mb-3"><h2 class="wo-sec"><span>{{ $canEdit ? 4 : 3 }}</span>Monthly bonus and allowance per post</h2><p class="wo-sec-note">For 26 days; paid pro rata (days ÷ 26, at most 26) on top of the net wages, as at OCC. Leave empty when not used.</p>
        <div class="table-responsive"><table class="table table-sm align-middle wo-table mb-0"><thead><tr><th>Post</th><th class="num">Rate (₹)</th><th style="width:180px">Bonus a month (₹)</th><th style="width:180px">Allowance a month (₹)</th></tr></thead><tbody>
          @foreach($posts as $p)<tr><td>{{ $p->designation }} <span class="wo-meta">{{ $p->project?->code }}</span></td><td class="num">{{ number_format((float) $p->rate, 2) }}{{ $p->man_day_rate ? ' / day' : '' }}</td>
            <td><input name="posts[{{ $p->id }}][bonus_monthly]" class="form-control form-control-sm" inputmode="decimal" value="{{ old("posts.{$p->id}.bonus_monthly", $postRules->get($p->id)?->bonus_monthly) }}"></td>
            <td><input name="posts[{{ $p->id }}][allowance_monthly]" class="form-control form-control-sm" inputmode="decimal" value="{{ old("posts.{$p->id}.allowance_monthly", $postRules->get($p->id)?->allowance_monthly) }}"></td></tr>@endforeach
        </tbody></table></div>
      </div>
      <div class="wo-card p-3 mb-3"><h2 class="wo-sec"><span>{{ $canEdit ? 5 : 4 }}</span>The bill (tax invoice)</h2><p class="wo-sec-note">One bill a month = the tax invoice. Wages per post (persons × days × rate), then EPF / ESI, bonus, allowance and extra hours from the pay above, service charge, GST 18%; only the grand total is rounded. Lines can be added by hand on each bill.</p><div class="row g-3">
        <div class="col-md-3"><label class="form-label">Employer EPF on the bill</label><select name="bill_epf" id="bill_epf" class="form-select">
          @foreach(['split' => 'EPF 12% + EDLI 0.5% + admin 0.5%', 'p12' => 'EPF 12% only', 'p13' => 'EPF 13% (one line)', 'none' => 'No EPF on the bill'] as $k => $l)<option value="{{ $k }}" @selected($v('bill_epf', 'split') === $k)>{{ $l }}</option>@endforeach</select>
          <div class="form-text">Worked out on the same EPF wage as the pay (wages, days × ₹ a day, or fixed).</div></div>
        <div class="col-md-3"><label class="form-label">Employer ESI on the bill</label><select name="bill_esi" id="bill_esi" class="form-select">
          @foreach(['percent' => 'ESI 3.25% of wages', 'fixed' => 'Fixed amount a month', 'none' => 'No ESI on the bill'] as $k => $l)<option value="{{ $k }}" @selected($v('bill_esi', 'percent') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="col-md-2"><label class="form-label">Fixed ESI (₹)</label><input name="bill_esi_fixed" id="bill_esi_fixed" class="form-control" inputmode="decimal" value="{{ $v('bill_esi_fixed') }}" placeholder="1200"></div>
        <div class="col-md-2"><label class="form-label">Service charge %</label><input name="bill_sc_percent" id="bill_sc_percent" class="form-control" inputmode="decimal" value="{{ $pc($v('bill_sc_percent', '3.85')) }}"></div>
        <div class="col-md-2"><label class="form-label">CPOH % (CPWD)</label><input name="bill_cpoh_percent" id="bill_cpoh_percent" class="form-control" inputmode="decimal" value="{{ $pc($v('bill_cpoh_percent')) }}" placeholder="7.5"></div>
        @php($scSw = $rule ? $rule->scSwitches() : [true, true, true])
        <div class="col-md-6"><label class="form-label d-block">Service charge worked out on</label><input type="hidden" name="sc_switches" value="1"><input type="hidden" name="bill_sc_base" id="bill_sc_base" value="{{ $v('bill_sc_base', 'subtotal') }}">
          <span class="badge text-bg-light border me-2">Wages: always</span>
          @foreach(['sc_on_epf' => ['EPF', 0], 'sc_on_esi' => ['ESI', 1], 'sc_on_bonus' => ['Bonus / allowance', 2]] as $name => [$label, $i])
            <div class="form-check form-switch form-check-inline"><input type="hidden" name="{{ $name }}" value="0"><input class="form-check-input sc-sw" type="checkbox" role="switch" name="{{ $name }}" value="1" id="{{ $name }}" @checked(old($name, $scSw[$i]))><label class="form-check-label" for="{{ $name }}">{{ $label }}</label></div>
          @endforeach
          <div class="form-text">On = included in the amount the service charge % is taken on; off = left out. Wages only: OCC, Khurda, BJB, TBPM Labour · wages + EPF + ESI: TBPM Security / Sweeper · all on: ASI, CPWD, CRPF.</div></div>
        <div class="col-md-4"><div class="form-check form-switch mt-4"><input type="hidden" name="bill_sc_incl_gst" value="0"><input class="form-check-input" type="checkbox" role="switch" name="bill_sc_incl_gst" value="1" id="bill_sc_incl_gst" @checked($v('bill_sc_incl_gst', true))><label class="form-check-label" for="bill_sc_incl_gst">The % includes GST: ÷ 1.18 (3.85% → 3.26%)</label></div></div>
        <div class="col-md-4"><div class="form-check form-switch mt-4"><input type="hidden" name="bill_extras_after_sc" value="0"><input class="form-check-input" type="checkbox" role="switch" name="bill_extras_after_sc" value="1" id="bill_extras_after_sc" @checked($v('bill_extras_after_sc', false))><label class="form-check-label" for="bill_extras_after_sc">Bonus and allowance added after the service charge (OCC)</label></div></div>
        <div class="col-md-4"><div class="form-check form-switch mt-2"><input type="hidden" name="bill_calendar_days" value="0"><input class="form-check-input" type="checkbox" role="switch" name="bill_calendar_days" value="1" id="bill_calendar_days" @checked($v('bill_calendar_days', false))><label class="form-check-label" for="bill_calendar_days">Bill every day of the month for the sanctioned posts (TBPM)</label></div></div>
        <div class="col-md-4"><label class="form-label">Bill period starts on day</label><input name="bill_period_start" id="bill_period_start" class="form-control" inputmode="numeric" value="{{ $v('bill_period_start') }}" placeholder="empty = 1st to last day; CRPF 28"><div class="form-text">28 = from the 28th of last month to the 27th. Each bill's dates can still be changed.</div></div>
        <div class="col-md-6"><label class="form-label">Bill layout (how the paper looks)</label><select name="bill_layout" id="bill_layout" class="form-select">
          @foreach(\App\Models\WageRule::LAYOUTS as $k => $l)<option value="{{ $k }}" @selected($v('bill_layout', 'standard') === $k)>{{ $l }}</option>@endforeach</select>
          <div class="form-text">Only the printed paper (PDF / Word) changes; the figures are the same. Khurda: give each hostel post its "Place / hostel" on the work order page.</div></div>
        <div class="col-md-6"><label class="form-label">Line under the signature</label><input name="bill_sign_note" id="bill_sign_note" class="form-control" maxlength="200" value="{{ $v('bill_sign_note') }}" placeholder="Mob: 9337185573 / 94370-71819"></div>
        <div class="col-12"><label class="form-label">Description paragraph above the rows (TBPM)</label><textarea name="bill_intro" id="bill_intro" rows="3" class="form-control" maxlength="2000" placeholder="Professional Charges for security Personnel deployed at TBP&amp;M, Bhubaneswar for the month of {period} vide your office work order No- 4754/TBPM dated 31/05/2023 &amp; 5892/TBPM dated 21.08.2025 &amp; 8894/TBPM dated 01.09.2026 under your kind control.">{{ $v('bill_intro') }}</textarea>
          <div class="form-text">{period} is replaced by the bill's dates, e.g. "1st Nov 2026 To 30th Nov 2026". Leave empty for none.</div></div>
        <div class="col-md-4"><label class="form-label">Reference no.</label><input name="bill_ref" id="bill_ref" class="form-control mono" maxlength="60" value="{{ $v('bill_ref') }}" placeholder="ZP/OCC/{n}"><div class="form-text">{n} = the bill's serial (ZP/26-27/<b>120</b> → ZP/OCC/120). Empty = no reference.</div></div>
      </div></div>
      </fieldset>
      @if($canEdit)<div class="wo-savebar"><a class="btn wo-btn-line" href="{{ route('contracts.show', $contract) }}">Cancel</a><button class="btn btn-primary">{{ $canSaveNow ? 'Save pay and bill rules' : 'Send for approval' }}</button></div>@endif
    </form>
    @if($canSaveNow && $rule)
      <form method="post" action="{{ route('contracts.pay-rule.destroy', $contract) }}" class="mt-2" onsubmit="return confirm('Remove the pay rules? This work order is then paid as before (rate × days, no day limit, no bonus / allowance / recovery).')">@csrf @method('delete')
        <button class="btn btn-sm btn-outline-danger">Remove pay rules</button></form>
    @endif
  </div>
  <script>
    document.querySelectorAll('[data-preset]').forEach(b => b.addEventListener('click', () => {
      const p = JSON.parse(b.dataset.preset), f = document.getElementById('payRuleForm');
      f.querySelector('#day_cap').checked = !!p.day_cap;
      f.querySelector('#epf_base').value = p.epf_base || 'wages';
      f.querySelector('#extra_hour_mode').value = p.extra_hour_mode || 'fixed';
      f.querySelector('#bill_epf').value = p.bill_epf || 'split';
      f.querySelector('#bill_esi').value = p.bill_esi || 'percent';
      f.querySelector('#bill_sc_base').value = p.bill_sc_base || 'subtotal';
      f.querySelector('#bill_layout').value = p.bill_layout || 'standard';
      const sw = {wages: [0, 0, 0], statutory: [1, 1, 0], subtotal: [1, 1, 1]}[p.bill_sc_base || 'subtotal'] || [1, 1, 1];
      ['sc_on_epf', 'sc_on_esi', 'sc_on_bonus'].forEach((id, i) => { f.querySelector('#' + id).checked = !!sw[i]; });
      ['bill_sc_incl_gst', 'bill_extras_after_sc', 'bill_calendar_days'].forEach(k => f.querySelector('#' + k).checked = !!p[k]);
      @json(\App\Http\Controllers\WageRuleController::FIELDS).forEach(k => f.querySelector('#' + k).value = p[k] ?? '');
    }));
  </script>
</x-layouts.app>
