{{-- Post fields (add / edit on the work order page). Man-days (owner, 2 Dec 2026): a 24-hour guard point = 1 post x 3 shifts, billed per man-day. --}}
<div class="col-md-3"><label class="form-label small text-secondary mb-1">Post / designation</label><input class="form-control form-control-sm" name="designation" value="{{ $post?->designation }}" required></div>
<div class="col-md-1"><label class="form-label small text-secondary mb-1">Sanctioned</label><input class="form-control form-control-sm" type="number" min="0" name="sanctioned_qty" value="{{ $post?->sanctioned_qty ?? 1 }}" required></div>
<div class="col-md-2"><label class="form-label small text-secondary mb-1" title="For security guards, sweepers etc.: a 24-hour point with 8-hour shifts = 3">Shifts per day</label>
  <select class="form-select form-select-sm" name="shifts_per_day">@foreach([1 => '1 (normal)', 2 => '2 (12 hrs each)', 3 => '3 (8 hrs each, 24 hrs)', 4 => '4'] as $v => $t)<option value="{{ $v }}" @selected((int) ($post?->shifts_per_day ?? 1) === $v)>{{ $t }}</option>@endforeach</select></div>
<div class="col-md-2"><label class="form-label small text-secondary mb-1">Rate (₹)</label><input class="form-control form-control-sm" type="number" step="0.01" min="0" name="rate" value="{{ $post?->rate }}" required></div>
<div class="col-md-2"><div class="form-check small mt-3"><input type="hidden" name="man_day_rate" value="0"><input class="form-check-input" type="checkbox" name="man_day_rate" value="1" id="mdr-{{ $post?->id ?? 'new' }}" @checked($post?->man_day_rate)>
  <label class="form-check-label" for="mdr-{{ $post?->id ?? 'new' }}">Rate is per man-day</label></div></div>
@if(isset($contract) && $contract->agency?->isZplus())
<div class="col-md-2"><label class="form-label small text-secondary mb-1" title="Z Plus (owner, 20 Dec 2026): attendance may show 2 or 3 duties a day for one person, paid and billed per duty">Most duties a day</label>
  <select class="form-select form-select-sm" name="max_duties">@foreach([1 => '1 (one duty)', 2 => '2 (DEO / MTS)', 3 => '3 (guard, housekeeping, labour)'] as $v => $t)<option value="{{ $v }}" @selected((int) ($post?->max_duties ?? 1) === $v)>{{ $t }}</option>@endforeach</select></div>
@endif
