{{-- Maker's "Pull back" of one pending approval ($a), with remarks (owner, 7 Dec 2026). Shown only to the sender or the Accounts login. --}}
@if(\App\Services\Approvals\Approvals::canPullBack(auth()->user(), $a))
  <div class="dropdown d-inline-block">
    <button type="button" class="btn btn-sm btn-outline-danger text-nowrap" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"><i class="bi bi-arrow-counterclockwise me-1"></i>Pull back</button>
    <form method="post" action="{{ route('approvals.pull-back', $a) }}" class="dropdown-menu dropdown-menu-end p-2 text-start" style="width:310px">@csrf
      <label class="form-label small mb-1" for="pb-{{ $a->id }}">Remarks: why are you pulling it back?</label>
      <input id="pb-{{ $a->id }}" name="remarks" class="form-control form-control-sm mb-2" required minlength="5" maxlength="1000" placeholder="e.g. Two days wrong for SW-1001, correcting">
      <div class="small text-secondary mb-2">{{ [
          'attendance' => 'The month opens again as Draft. Correct it, lock it and send it again.',
          'new_employee' => 'The employee stays Inactive. Correct the details and send again.',
        ][$a->type] ?? 'The change is dropped; the old details stay in use.' }}</div>
      <button class="btn btn-sm btn-danger w-100">Pull back</button>
    </form>
  </div>
@endif
