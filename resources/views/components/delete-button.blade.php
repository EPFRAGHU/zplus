{{-- Delete button, shown only while "Show delete options" is on. $blocked: why it cannot be deleted (button disabled). $reason: asks for remarks (owner, 7 Dec 2026). --}}
@props(['action', 'label' => 'Delete', 'confirm' => 'Delete this record? This cannot be undone.', 'blocked' => null, 'small' => true, 'reason' => false])
@can('show-delete')
  @if($blocked)
    <span class="d-inline-block" tabindex="0" title="{{ $blocked }}"><button type="button" class="btn {{ $small ? 'btn-sm' : '' }} btn-outline-danger" disabled><i class="bi bi-trash"></i> {{ $label }}</button></span>
  @else
    <form method="post" action="{{ $action }}" class="d-inline{{ $reason ? '-flex gap-1 align-items-center' : '' }}" data-confirm="{{ $confirm }}" onsubmit="return confirm(this.dataset.confirm)">@csrf @method('delete')
      @if($reason)<input name="reason" class="form-control form-control-sm" style="width:220px" required minlength="5" maxlength="300" placeholder="Reason for deleting" aria-label="Reason for deleting">@endif
      <button class="btn {{ $small ? 'btn-sm' : '' }} btn-outline-danger"><i class="bi bi-trash"></i> {{ $label }}</button></form>
  @endif
@endcan
