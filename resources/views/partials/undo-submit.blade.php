{{-- Undo submit (owner, 6 Dec 2026; makers too since 7 Dec): Accounts and Super Admins move a bill submitted by mistake back to Draft. --}}
<details class="mt-2 undo-submit" @if($errors->has('undo') || $errors->has('reason') || $errors->has('confirm')) open @endif>
  <summary class="btn btn-outline-danger btn-sm w-100"><i class="bi bi-arrow-counterclockwise me-1"></i>Undo submit</summary>
  <form method="post" action="{{ $action }}" class="border border-danger-subtle rounded p-2 mt-2 small">@csrf
    <div class="mb-2 text-secondary">Moves this {{ $what }} back to <b>Draft</b> with the same number and amounts{{ $note ?? '' }}. Not possible once a payment is entered. Recorded in the Activity log.</div>
    @error('undo')<div class="alert alert-danger py-1 px-2 mb-2">{{ $message }}</div>@enderror
    <label class="form-label mb-1" for="undo-reason">Reason</label>
    <input id="undo-reason" name="reason" class="form-control form-control-sm mb-2 @error('reason') is-invalid @enderror" maxlength="300" required value="{{ old('reason') }}" placeholder="e.g. submitted for the wrong month">
    @error('reason')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
    <label class="form-label mb-1" for="undo-confirm">Type <b>UNDO</b> to confirm</label>
    <input id="undo-confirm" name="confirm" class="form-control form-control-sm mb-2" required autocomplete="off" pattern="[Uu][Nn][Dd][Oo]">
    <button class="btn btn-outline-danger btn-sm w-100">Move back to Draft</button>
  </form>
</details>
