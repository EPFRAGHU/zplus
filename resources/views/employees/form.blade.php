<x-layouts.app :title="$employee->exists ? 'Edit '.$employee->name : 'Add employee'" crumb="Masters / Employees" :quiet-title="true">
  {{-- Work Orders style form (owner, 26 Nov 2026): the four tabs became numbered cards, all visible, so no mistake hides on another tab. Fields unchanged. --}}
  <div class="wo">
  <div class="wo-head">
    <div class="wo-head-icon"><i class="bi bi-person{{ $employee->exists ? '' : '-plus' }}"></i></div>
    <div class="me-auto"><h1>{{ $employee->exists ? 'Edit '.$employee->name : 'Add employee' }}@if($employee->exists) <span class="mono small text-secondary">{{ $employee->emp_code }}</span>@endif</h1>
      <p>@if($employee->exists)Agency: <b class="text-body">{{ $employee->agency?->name ?? '—' }}</b> · Client: <b class="text-body">{{ $employee->client?->name ?? 'not assigned' }}</b> · @endif Fields marked <span class="text-danger">*</span> are required.</p></div>
    <div class="wo-actions d-flex gap-2"><a class="btn wo-btn-line" href="{{ $employee->exists ? route('employees.show', $employee) : route('employees.index') }}">Cancel</a><button class="btn wo-btn-primary" form="employee-form">Save employee</button></div>
  </div>
  <form method="post" id="employee-form" action="{{ $employee->exists ? route('employees.update', $employee) : route('employees.store') }}" class="wo-form">
    @csrf @if($employee->exists) @method('put') @endif
    @if(\App\Services\Approvals\StaffChanges::applies())
      <div class="alert alert-info small m-3 mb-0"><i class="bi bi-person-check me-1"></i>{{ $employee->exists
        ? 'Changes to the post, own rate, bank details and EPF / ESIC / TDS wait for the owner\'s approval; the old details stay in use until then. Other details are saved at once.'
        : 'A new employee is sent to the owner for approval and stays Inactive (not on attendance or bills) until approved.' }}</div>
      @error('approval')<div class="alert alert-danger small m-3 mb-0">{{ $message }}</div>@enderror
    @endif
    @php($agencyId = (string) old('agency_id', $employee->agency_id ?? $employee->post?->project->contract->agency_id))
    @php($clientId = (string) old('client_id', $employee->client_id ?? $employee->post?->project->contract->client_id))
    @php($postId = (string) old('post_id', $employee->post_id))
    <div class="wo-card p-3 mb-3">
    <h2 class="wo-sec"><span><i class="bi bi-building"></i></span>Agency and client</h2><p class="wo-sec-note">Choose these first: the post list below shows only their posts.</p>
    <div class="row g-3">
        <div class="col-md-6">
          <label for="f-agency_id" class="form-label small fw-semibold text-secondary mb-1">Agency <span class="text-danger">*</span></label>
          <select id="f-agency_id" name="agency_id" class="form-select @error('agency_id') is-invalid @enderror" required>
            <option value="">Choose agency</option>
            @foreach($agencies as $a)<option value="{{ $a->id }}" data-posts="{{ $a->posts_count }}" @selected($agencyId === (string) $a->id)>{{ $a->name }} ({{ $a->code }}) · {{ $a->posts_count }} {{ \Illuminate\Support\Str::plural('post', $a->posts_count) }}</option>@endforeach
          </select>
          @error('agency_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
        <div class="col-md-6">
          <label for="f-client_id" class="form-label small fw-semibold text-secondary mb-1">Client</label>
          <select id="f-client_id" name="client_id" class="form-select @error('client_id') is-invalid @enderror">
            <option value="">Not assigned to a client yet</option>
            @foreach($clients as $c)<option value="{{ $c->id }}" data-agency="{{ $c->agency_id }}" @selected($clientId === (string) $c->id)>{{ $c->name }}</option>@endforeach
          </select>
          @error('client_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div>
    </div></div>
    <div>
      <div class="wo-card p-3 mb-3" id="t-basic"><h2 class="wo-sec"><span>1</span>Personal</h2><p class="wo-sec-note">Name, family, contact and address.</p><div class="row g-3">
        <x-field name="name" label="Employee name" :value="$employee->name" required />
        <x-field name="father_name" label="Father's name" :value="$employee->father_name" />
        <x-field name="dob" label="Date of birth" type="date" :value="$employee->dob?->toDateString()" col="col-md-3" />
        <x-select name="gender" label="Gender" :options="['male' => 'Male', 'female' => 'Female', 'other' => 'Other']" :value="$employee->gender" placeholder="—" col="col-md-3" />
        <x-field name="mobile" label="Mobile" :value="$employee->mobile" col="col-md-3" />
        <x-field name="whatsapp" label="WhatsApp" :value="$employee->whatsapp" col="col-md-3" hint="Leave blank if same as mobile" />
        <x-field name="email" label="Email" type="email" :value="$employee->email" />
        <x-field name="qualification" label="Qualification" :value="$employee->qualification" />
        <x-textarea name="address" label="Address" :value="$employee->address" />
      </div></div>
      <div class="wo-card p-3 mb-3" id="t-work"><h2 class="wo-sec"><span>2</span>Work</h2><p class="wo-sec-note">Post, employee ID, dates and status. A full post cannot be chosen.</p><div class="row g-3">
        <div class="col-12">
          <div class="d-flex align-items-end justify-content-between gap-2">
            <label for="f-post_id" class="form-label small fw-semibold text-secondary mb-1">GeM post (project · designation · rate)</label>
            @can('manage-masters')<button type="button" class="btn btn-sm btn-outline-primary mb-1" data-bs-toggle="modal" data-bs-target="#addPostModal"><i class="bi bi-plus-lg"></i> Add new post</button>@endcan
          </div>
          <select id="f-post_id" name="post_id" class="form-select @error('post_id') is-invalid @enderror">
            <option value="">Not placed on a post yet</option>
            @foreach($posts as $p)
              @php($k = $p->project->contract)
              {{-- A full post cannot be chosen, except the one this employee is already on (owner, 22 Nov 2026). --}}
              @php($full = $p->active_employees_count >= $p->capacity() && (string) $employee->post_id !== (string) $p->id)
              <option value="{{ $p->id }}" data-agency="{{ $k->agency_id }}" data-client="{{ $k->client_id }}" @if($full) data-full="1" disabled @endif @selected($postId === (string) $p->id)>
                {{ $k->contract_no }} · {{ $p->label() }} ({{ $p->active_employees_count }}/{{ $p->capacity() }} filled){{ $full ? ' — POST FULL' : '' }}</option>
            @endforeach
          </select>
          @error('post_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
          <div class="form-text">Only posts of the selected agency and client are listed. The bill rate comes from the post unless you set a different salary below.</div>
          <div id="post-added" class="alert alert-success small py-2 mt-2 mb-0" hidden>New post added and selected.</div>
          <div id="no-posts" class="alert alert-warning small py-2 mt-2 mb-0" hidden>
            <span id="no-posts-text"></span>
            @can('manage-masters') Click <b>Add new post</b> to enter it now (you can create the work order and project in the same window).@endcan
            @can('import') Or <a href="{{ route('import.create') }}">import your GeM workbook</a>.@endcan
            You can also save the employee now and choose the post later.
          </div>
        </div>
        <x-field name="emp_code" label="Employee ID" :value="$employee->emp_code" :required="$employee->exists" col="col-md-3" class="mono" maxlength="20"
          :hint="$employee->exists ? 'Change only if needed; it must stay unique.' : 'Given automatically (SW-1001, ZP-1001 …); you can change it.'" />
        <x-field name="joining_date" label="Joining date" type="date" :value="$employee->joining_date?->toDateString()" col="col-md-3" />
        <x-field name="exit_date" label="Exit date" type="date" :value="$employee->exit_date?->toDateString()" col="col-md-3" />
        <x-select name="status" label="Status" :options="\App\Models\Employee::STATUSES" :value="$employee->status" required col="col-md-3" />
        <x-field name="rate_override" label="Salary if different from post (₹)" type="number" step="0.01" :value="$employee->rate_override" col="col-md-3" />
      </div></div>
      @php($bankWait = $employee->exists ? (\App\Services\Approvals\StaffChanges::pendingBank([$employee->id])[$employee->id] ?? []) : [])
      @php($hl = fn ($f) => array_key_exists($f, $bankWait) ? 'bank-pending' : '')
      <div @class(['wo-card p-3 mb-3', 'bank-pending-card' => $bankWait]) id="t-bank"><h2 class="wo-sec"><span>3</span>Bank &amp; payout</h2><p class="wo-sec-note">Used for the salary payout sheet, bank letter and NEFT file. Name exactly as on the passbook.</p>
        <x-bank-pending :changes="$bankWait" class="mb-2" /><div class="row g-3">
        <x-field name="bank_name" label="Bank name" :value="$employee->bank_name" :class="$hl('bank_name')" />
        <x-field name="account_holder" label="Account holder name" :value="$employee->account_holder" :class="$hl('account_holder')" hint="As printed on the passbook" />
        @can('view-bank-details')
          <x-field name="account_number" label="Account number" value="" col="col-md-4" :class="'mono '.$hl('account_number')" autocomplete="off"
            :hint="$employee->account_last4 ? 'Saved: '.$employee->maskedAccount().'. Leave blank to keep it.' : 'Digits only'" />
          @if($employee->account_last4)<div class="col-12 mt-0 small"><x-show-account :employee="$employee" /></div>@endif
        @endcan
        <x-field name="ifsc" label="IFSC" :value="$employee->ifsc" col="col-md-4" :class="'mono text-uppercase '.$hl('ifsc')" hint="11 characters, e.g. CNRB0002957" />
        <div class="col-md-8"><div class="form-check mt-md-4"><input type="hidden" name="pay_by_neft" value="0">
          <input class="form-check-input" type="checkbox" name="pay_by_neft" value="1" id="f-pay_by_neft" @checked(old('pay_by_neft', $employee->pay_by_neft))>
          <label class="form-check-label" for="f-pay_by_neft"><b>Pay by NEFT</b> – the IFSC starts with SBIN but the account is with another bank (e.g. a Grameen bank). IFSCs starting SBIN0RR are taken as NEFT automatically.</label></div></div>
        <div class="col-12"><div class="border rounded p-2 px-3 bg-light"><span class="fw-semibold me-3">Salary payment</span><input type="hidden" name="pay_by_hand" value="0">
          <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="pay_by_hand" value="0" id="f-pay-online" @checked(! old('pay_by_hand', $employee->pay_by_hand))>
            <label class="form-check-label" for="f-pay-online"><b>Online</b> – SBI or NEFT, chosen from the bank details</label></div>
          <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="pay_by_hand" value="1" id="f-pay-hand" @checked(old('pay_by_hand', $employee->pay_by_hand))>
            <label class="form-check-label" for="f-pay-hand"><b>By hand</b> (cash) – left out of the SBI / NEFT lists and files; listed apart in the bank letter page</label></div></div></div>
        @if($errors->has('same_account'))
          <div class="col-12"><div class="alert alert-warning mb-0"><div>{{ $errors->first('same_account') }}</div>
            <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="confirm_same_account" value="1" id="f-same-acct">
              <label class="form-check-label fw-semibold" for="f-same-acct">Yes, add for this project too (same person, another Employee ID)</label></div>
            <div class="small text-secondary">The account number you typed is kept; you need not type it again.</div></div></div>
        @endif
        <x-field name="upi_id" label="UPI ID (optional)" :value="$employee->upi_id" col="col-md-4" class="mono" />
        <div class="col-12"><div class="alert alert-light border small mb-0">Bank account verification and Cashfree payouts arrive in the next update. Changing the account number clears any earlier verification.</div></div>
      </div></div>
      <div class="wo-card p-3 mb-3" id="t-kyc"><h2 class="wo-sec"><span>4</span>Statutory &amp; KYC</h2><p class="wo-sec-note">Aadhaar, PAN, UAN, ESIC and the EPF / ESIC / TDS switches.</p><div class="row g-3">
        @can('view-bank-details')
          <x-field name="aadhaar" label="Aadhaar number" value="" col="col-md-4" class="mono" autocomplete="off"
            :hint="$employee->aadhaar_last4 ? 'Saved: XXXX XXXX '.$employee->aadhaar_last4.'. Leave blank to keep it.' : 'Stored encrypted'" />
        @endcan
        <x-field name="pan" label="PAN" :value="$employee->pan" col="col-md-4" class="mono text-uppercase" />
        <x-field name="uan" label="UAN (PF)" :value="$employee->uan" col="col-md-4" class="mono" />
        <x-field name="esic_ip" label="ESIC IP number" :value="$employee->esic_ip" col="col-md-4" class="mono" />
        <div class="col-12"><div class="border rounded p-3 bg-light">
          <div class="fw-semibold mb-2">EPF, ESIC and TDS</div>
          <input type="hidden" name="statutory_form" value="1">
          <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="pf_applicable" value="1" id="pf" @checked(old('pf_applicable', $employee->pf_applicable))>
            <label class="form-check-label" for="pf"><b>EPF</b>: deduct 12% from salary and add the employer's EPF to the bill (worked out on wages up to {{ \App\Support\Statutory::ceilingLabel(\App\Support\Statutory::epfCeiling()) }})</label></div>
          <div class="form-check form-switch mt-1"><input class="form-check-input" type="checkbox" role="switch" name="esic_applicable" value="1" id="esi" @checked(old('esic_applicable', $employee->esic_applicable))>
            <label class="form-check-label" for="esi"><b>ESIC</b>: deduct 0.75% from salary and add the employer's ESIC to the bill (normally for wages up to ₹21,000)</label></div>
          <div class="form-check form-switch mt-1"><input class="form-check-input" type="checkbox" role="switch" name="tds_applicable" value="1" id="tds" @checked(old('tds_applicable', $employee->tds_applicable ?? false))>
            <label class="form-check-label" for="tds"><b>TDS</b>: deduct {{ \App\Support\Statutory::TDS_PERCENT }}% of the earned salary on the salary payout sheet and bank letter (not on the bill)</label></div>
          <div class="mt-2 d-flex align-items-center gap-2 flex-wrap"><label for="f-admin_charges" class="mb-0"><b>Admin charges</b> ₹ a month</label>
            <input type="number" step="0.01" min="0" name="admin_charges" id="f-admin_charges" class="form-control form-control-sm" style="width:8rem" value="{{ old('admin_charges', (float) ($employee->admin_charges ?? 0) ? $employee->admin_charges : '0') }}">
            <span class="small text-secondary">deducted from the salary each month (0 = none); not on the bill</span></div>
          <div class="form-text">Bills and salary sheets made after a change use the new setting; bills already made keep their figures.</div>
          @if($employee->agency?->isZplus() || \App\Support\Agency\AgencyContext::agency()?->isZplus() || (! $employee->exists && \App\Support\Agency\AgencyContext::agency() === null))
          <div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" role="switch" name="is_reliever" value="1" id="f-reliever" @checked(old('is_reliever', $employee->is_reliever))>
            <label class="form-check-label" for="f-reliever"><b>Reliever</b> (Z Plus, guard / housekeeping): works the others' off days; attendance and pay are worked out and shown in the sheet, but <b>not paid and not billed</b>, and the reliever holds no place on the post</label></div>
          @endif
        </div></div>
      </div></div>
    </div>
    <div class="wo-savebar">
      <a class="btn wo-btn-line" href="{{ $employee->exists ? route('employees.show', $employee) : route('employees.index') }}">Cancel</a>
      <button class="btn wo-btn-primary">Save employee</button>
      @if($employee->exists)
        @can('delete-masters')
          {{-- After Save (owner, 23 Nov 2026); submits the separate delete form below. Only someone not yet on attendance or bills. --}}
          @php($blocked = \App\Support\SafeDelete::employee($employee))
          <span class="d-inline-block" tabindex="0" title="{{ $blocked ?: 'Delete this employee (entered by mistake)' }}">
            <button type="submit" form="delete-employee" class="btn btn-outline-danger" @disabled($blocked)><i class="bi bi-trash me-1"></i>Delete</button></span>
        @endcan
      @endif
    </div>
  </form>
  @if($employee->exists)
    @can('delete-masters')
      <form method="post" action="{{ route('employees.destroy', $employee) }}" id="delete-employee" data-confirm="Delete {{ $employee->name }} ({{ $employee->emp_code }})? Use this only for someone entered by mistake. This cannot be undone." onsubmit="return confirm(this.dataset.confirm)">@csrf @method('delete')</form>
    @endcan
  @endif
  @can('manage-masters')@include('posts._add-modal', ['onSaved' => 'select'])@endcan
  <script>
    // Agency narrows the clients; client narrows the posts.
    (function () {
      const agency = document.getElementById('f-agency_id'), client = document.getElementById('f-client_id'), post = document.getElementById('f-post_id');
      function narrow(select, test) {
        [...select.options].forEach(o => { if (o.value) { o.hidden = !test(o); o.disabled = o.hidden || o.dataset.full === '1'; } });   // full posts stay unselectable
        if (select.selectedOptions[0] && select.selectedOptions[0].disabled) select.value = '';
      }
      const warn = document.getElementById('no-posts'), warnText = document.getElementById('no-posts-text');
      function update() {
        narrow(client, o => !agency.value || o.dataset.agency === agency.value);
        narrow(post, o => (!agency.value || o.dataset.agency === agency.value) && (!client.value || o.dataset.client === client.value));
        // Say why the post list is empty instead of showing a blank dropdown.
        const left = [...post.options].filter(o => o.value && !o.hidden).length;
        if (agency.value && left === 0) {
          const a = agency.selectedOptions[0].textContent.split(' (')[0];
          warnText.textContent = client.value
            ? 'The selected client has no GeM posts under ' + a + '.'
            : a + ' has no work orders with posts yet.';
          warn.hidden = false;
        } else { warn.hidden = true; }
      }
      agency.addEventListener('change', update);
      @unless($employee->exists)
      // New employee: the ID follows the agency's series until the user types their own.
      const codes = @json($nextCodes), code = document.getElementById('f-emp_code');
      let typed = !!code.value && !Object.values(codes).includes(code.value);
      code.addEventListener('input', () => { typed = true; });
      agency.addEventListener('change', () => { if (!typed) code.value = codes[agency.value] || ''; });
      if (!code.value && agency.value) code.value = codes[agency.value] || '';
      @endunless
      client.addEventListener('change', update);
      post.addEventListener('change', () => { const o = post.selectedOptions[0]; if (o && o.value) { client.value = o.dataset.client; } });
      update();
      // A required field on a hidden tab: open that tab so the browser can point at it.
      agency.form.addEventListener('invalid', e => {
        const pane = e.target.closest('.tab-pane');
        if (pane && !pane.classList.contains('active')) bootstrap.Tab.getOrCreateInstance(document.querySelector('[data-bs-target="#' + pane.id + '"]')).show();
      }, true);
    })();
  </script>
  @if($errors->any())
  <script>document.addEventListener('DOMContentLoaded',()=>{const bad=document.querySelector('.is-invalid');const pane=bad&&bad.closest('.tab-pane');if(pane){bootstrap.Tab.getOrCreateInstance(document.querySelector('[data-bs-target="#'+pane.id+'"]')).show();}});</script>
  @endif
  </div>
</x-layouts.app>
