{{-- "Fill vacancy" pop-up (owner, 3 Dec 2026): a new person on a post with a free place, basic details only. Opened by any
     button with data-fill='{"action": url, "post": id, "title": text, "counts": text, "rate": text}'. --}}
@php($fb = $errors->getBag('fill'))
@php($o = fn ($k) => $fb->any() ? old($k) : null)
@php($again = $fb->any() ? old('fill_post') : session('fill_again'))
<div class="modal fade" id="fillModal" tabindex="-1" aria-labelledby="fillTitle" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
    <form method="POST" id="fillForm" action="#">
      @csrf
      <input type="hidden" name="fill_post" id="fpPost">
      <div class="modal-header"><div><h5 class="modal-title" id="fillTitle"><i class="bi bi-person-plus me-2"></i>Fill vacancy</h5>
        <div class="small text-secondary" id="fpTitle"></div></div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
      <div class="modal-body">
        @if($fb->any())<div class="alert alert-danger py-2 small mb-3">@foreach($fb->all() as $m)<div>{{ $m }}</div>@endforeach</div>@endif
        <div class="alert alert-light border py-2 small mb-3"><span id="fpCounts"></span> · Rate <b id="fpRate"></b></div>
        <div class="border rounded-3 p-3">
          <div class="row g-2">
            <div class="col-md-6"><label class="form-label small mb-1">Name</label><input name="name" class="form-control" required maxlength="255" value="{{ $o('name') }}"></div>
            <div class="col-md-3"><label class="form-label small mb-1">Mobile</label><input name="mobile" class="form-control" inputmode="numeric" maxlength="10" value="{{ $o('mobile') }}"></div>
            <div class="col-md-3"><label class="form-label small mb-1">Joining date</label><input type="date" name="joining_date" class="form-control" value="{{ $o('joining_date') }}"></div>
            <div class="col-md-4"><label class="form-label small mb-1">Bank</label><input name="bank_name" class="form-control" placeholder="e.g. State Bank of India" value="{{ $o('bank_name') }}"></div>
            <div class="col-md-4"><label class="form-label small mb-1">Account number</label><input name="account_number" class="form-control" inputmode="numeric" autocomplete="off" value="{{ $fb->has('same_account') ? old('account_number') : '' }}"></div>
            @if($fb->has('same_account'))<div class="col-12"><div class="form-check alert alert-warning py-2 mb-0"><input class="form-check-input ms-0 me-2" type="checkbox" name="confirm_same_account" value="1" id="fb-same"><label class="form-check-label fw-semibold" for="fb-same">Yes, same person: add for this project too (same bank account, another Employee ID)</label></div></div>@endif
            <div class="col-md-4"><label class="form-label small mb-1">IFSC <span class="text-secondary">(not needed for SBI)</span></label><input name="ifsc" class="form-control text-uppercase" maxlength="11" value="{{ $o('ifsc') }}"></div>
            <div class="col-12 d-flex gap-4 flex-wrap small">
              <label class="form-check"><input class="form-check-input" type="checkbox" name="pf_applicable" value="1" @checked($o('pf_applicable'))> EPF</label>
              <label class="form-check"><input class="form-check-input" type="checkbox" name="esic_applicable" value="1" @checked($o('esic_applicable'))> ESIC</label>
              <label class="form-check"><input class="form-check-input" type="checkbox" name="tds_applicable" value="1" @checked($o('tds_applicable'))> TDS 2%</label>
            </div>
          </div>
        </div>
        <div class="small text-secondary mt-2">Employee ID is given automatically (next free number of the agency){{ \App\Services\Approvals\StaffChanges::applies() ? '. Sent to the owner for approval; until then the person is not on attendance or bills' : '' }}. Other details (father's name, PAN, Aadhaar, UAN, documents) can be completed later on the employee page.</div>
      </div>
      <div class="modal-footer"><button type="button" class="btn wo-btn-line" data-bs-dismiss="modal">Cancel</button>
        <button class="btn wo-btn-primary"><i class="bi bi-check2 me-1"></i>Save new staff</button></div>
    </form>
  </div></div>
</div>
<script>
  (function () {
    const modal = document.getElementById('fillModal'), form = document.getElementById('fillForm');
    const fill = (d) => { form.action = d.action; document.getElementById('fpPost').value = d.post; document.getElementById('fpTitle').textContent = d.title;
      document.getElementById('fpCounts').textContent = d.counts; document.getElementById('fpRate').textContent = d.rate; };
    document.querySelectorAll('[data-fill]').forEach(b => b.addEventListener('click', () => { form.reset(); fill(JSON.parse(b.dataset.fill)); bootstrap.Modal.getOrCreateInstance(modal).show(); }));
    @if($again)
      document.addEventListener('DOMContentLoaded', () => {
        const b = document.querySelector('[data-fill][data-post="{{ (int) $again }}"]');
        if (b) { fill(JSON.parse(b.dataset.fill)); bootstrap.Modal.getOrCreateInstance(modal).show(); }
      });
    @endif
  })();
</script>
