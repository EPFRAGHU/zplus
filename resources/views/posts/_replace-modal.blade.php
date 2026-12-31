{{-- "Replace" pop-up (owner, 3 Dec 2026): A leaves the post, B takes the place, in one save. Opened by any button with
     data-replace='{"action": url, "post": id, "title": text, "rate": text, "staff": [{id, name, code}]}'. --}}
@php($rb = $errors->getBag('replace'))
<div class="modal fade" id="replaceModal" tabindex="-1" aria-labelledby="replaceTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
    <form method="POST" id="replaceForm" action="{{ old('replace_post') ? route('posts.replace', old('replace_post')) : '#' }}">
      @csrf
      <input type="hidden" name="replace_post" id="rpPost" value="{{ old('replace_post') }}">
      <div class="modal-header"><div><h5 class="modal-title" id="replaceTitle"><i class="bi bi-arrow-left-right me-2"></i>Replace staff</h5>
        <div class="small text-secondary" id="rpTitle">{{ old('replace_title') }}</div><input type="hidden" name="replace_title" id="rpTitleIn" value="{{ old('replace_title') }}"></div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">
        @if($rb->any())<div class="alert alert-danger py-2 small mb-3">@foreach($rb->all() as $m)<div>{{ $m }}</div>@endforeach</div>@endif
        <div class="border rounded-3 p-3 mb-3"><div class="fw-semibold mb-2"><span class="badge text-bg-danger me-2">1</span>Person leaving</div>
          <div class="row g-2">
            <div class="col-md-6"><label class="form-label small mb-1">On this post now</label>
              <select name="old_employee_id" id="rpOld" class="form-select" required data-old="{{ old('old_employee_id') }}"></select></div>
            <div class="col-md-3"><label class="form-label small mb-1">Last working day</label>
              <input type="date" name="last_working_day" id="rpLast" class="form-control" required value="{{ old('last_working_day') }}"></div>
            <div class="col-md-3"><label class="form-label small mb-1">Reason</label>
              <select name="reason" class="form-select" required>@foreach(\App\Models\PostReplacement::REASONS as $k => $v)<option value="{{ $k }}" @selected(old('reason', 'resigned') === $k)>{{ $v }}</option>@endforeach</select></div>
            <div class="col-12"><input name="note" class="form-control form-control-sm" maxlength="255" placeholder="Note (optional), e.g. resignation letter dated …" value="{{ old('note') }}"></div>
          </div>
          <div class="small text-secondary mt-2">Paid up to the last working day. Stays Active until that month's attendance is locked, then becomes Inactive by itself.
            Month already locked? Allowed for last month and for the month before your pinned month, when its attendance pays nothing after the last working day (the bill stays as it is); the new person then joins from an open month.</div>
        </div>
        <div class="border rounded-3 p-3"><div class="fw-semibold mb-2"><span class="badge text-bg-success me-2">2</span>New person (basic details)</div>
          <div class="row g-2">
            <div class="col-md-6"><label class="form-label small mb-1">Name</label><input name="name" class="form-control" required maxlength="255" value="{{ old('name') }}"></div>
            <div class="col-md-3"><label class="form-label small mb-1">Mobile</label><input name="mobile" class="form-control" inputmode="numeric" maxlength="10" value="{{ old('mobile') }}"></div>
            <div class="col-md-3"><label class="form-label small mb-1">Joining date</label><input type="date" name="joining_date" id="rpJoin" class="form-control" required value="{{ old('joining_date') }}"></div>
            <div class="col-md-4"><label class="form-label small mb-1">Bank</label><input name="bank_name" class="form-control" placeholder="e.g. State Bank of India" value="{{ old('bank_name') }}"></div>
            <div class="col-md-4"><label class="form-label small mb-1">Account number</label><input name="account_number" class="form-control" inputmode="numeric" autocomplete="off" value="{{ $rb->has('same_account') ? old('account_number') : '' }}"></div>
            @if($rb->has('same_account'))<div class="col-12"><div class="form-check alert alert-warning py-2 mb-0"><input class="form-check-input ms-0 me-2" type="checkbox" name="confirm_same_account" value="1" id="rb-same"><label class="form-check-label fw-semibold" for="rb-same">Yes, same person: add for this project too (same bank account, another Employee ID)</label></div></div>@endif
            <div class="col-md-4"><label class="form-label small mb-1">IFSC <span class="text-secondary">(not needed for SBI)</span></label><input name="ifsc" class="form-control text-uppercase" maxlength="11" value="{{ old('ifsc') }}"></div>
            <div class="col-12 d-flex gap-4 flex-wrap small">
              <label class="form-check"><input class="form-check-input" type="checkbox" name="pf_applicable" value="1" @checked(old('pf_applicable'))> EPF</label>
              <label class="form-check"><input class="form-check-input" type="checkbox" name="esic_applicable" value="1" @checked(old('esic_applicable'))> ESIC</label>
              <label class="form-check"><input class="form-check-input" type="checkbox" name="tds_applicable" value="1" @checked(old('tds_applicable'))> TDS 2%</label>
              <span class="text-secondary ms-auto">Rate: post rate <b id="rpRate">{{ old('replace_rate') }}</b><input type="hidden" name="replace_rate" id="rpRateIn" value="{{ old('replace_rate') }}"></span>
            </div>
          </div>
          <div class="small text-secondary mt-2">Added on the same post{{ \App\Services\Approvals\StaffChanges::applies() ? ' and sent to the owner for approval as "replacement for …"' : '' }}. Other details (father's name, PAN, Aadhaar, UAN, documents) can be completed later on the employee page.</div>
        </div>
      </div>
      <div class="modal-footer"><button type="button" class="btn wo-btn-line" data-bs-dismiss="modal">Cancel</button>
        <button class="btn wo-btn-primary"><i class="bi bi-check2 me-1"></i>Save replacement</button></div>
    </form>
  </div></div>
</div>
<script>
  (function () {
    const modal = document.getElementById('replaceModal'), form = document.getElementById('replaceForm'), sel = document.getElementById('rpOld');
    const last = document.getElementById('rpLast'), join = document.getElementById('rpJoin');
    const fill = (d) => {
      form.action = d.action; document.getElementById('rpPost').value = d.post;
      document.getElementById('rpTitle').textContent = d.title; document.getElementById('rpTitleIn').value = d.title;
      document.getElementById('rpRate').textContent = d.rate; document.getElementById('rpRateIn').value = d.rate;
      sel.innerHTML = ''; (d.staff || []).forEach(s => sel.add(new Option(s.name + ' (' + s.code + ')', s.id)));
      if (sel.dataset.old) { sel.value = sel.dataset.old; sel.dataset.old = ''; }
    };
    document.querySelectorAll('[data-replace]').forEach(b => b.addEventListener('click', () => { fill(JSON.parse(b.dataset.replace)); bootstrap.Modal.getOrCreateInstance(modal).show(); }));
    // The joining date defaults to the day after the last working day.
    last.addEventListener('change', () => { if (!last.value) return; const d = new Date(last.value + 'T00:00:00'); d.setDate(d.getDate() + 1);
      join.value = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); if (window.zDate) window.zDate(join); });
    @if($rb->any() && old('replace_post'))
      const again = document.querySelector('[data-replace][data-post="{{ (int) old('replace_post') }}"]');
      if (again) { fill(JSON.parse(again.dataset.replace)); }
      document.addEventListener('DOMContentLoaded', () => bootstrap.Modal.getOrCreateInstance(modal).show());
      if (document.readyState !== 'loading') bootstrap.Modal.getOrCreateInstance(modal).show();
    @endif
  })();
</script>
