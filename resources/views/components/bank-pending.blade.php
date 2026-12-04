@props(['changes' => []])
{{-- Bank details changed (added, removed or changed) and waiting for the owner's approval (owner, 4 Dec 2026). Goes back to
     normal once approved or returned. The old details stay in use until then. --}}
@if($changes)
  <div {{ $attributes->merge(['class' => 'bank-pending-note']) }}><i class="bi bi-hourglass-split me-1"></i><b>Bank change waiting for approval</b>
    (old details used until approved):
    {{ collect($changes)->map(fn ($c, $f) => \App\Services\Approvals\StaffChanges::bankChangeText($f, $c))->implode('; ') }}</div>
@endif
