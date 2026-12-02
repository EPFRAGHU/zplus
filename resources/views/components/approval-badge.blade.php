{{-- Owner approval of a sub-bill or tax invoice, shown under its status in the lists (owner, 2 Dec 2026), so it is clear
     at a glance which bills are ready to send. Nothing for months before approvals began, or once paid. --}}
@props(['type', 'subject'])
@php($state = $subject->status === 'paid' ? 'not_needed' : app(\App\Services\Approvals\Approvals::class)->state($type, $subject))
@php($b = [
    'approved' => ['text-bg-success', 'bi-check-circle', 'Approved', 'Approved by the owner: ready to send'],
    'pending' => ['text-bg-warning', 'bi-hourglass-split', 'Waiting approval', 'Sent to the owner, not decided yet'],
    'returned' => ['text-bg-danger', 'bi-arrow-return-left', 'Returned', 'Returned by the owner: correct it and send again'],
    'changed' => ['text-bg-warning', 'bi-exclamation-triangle', 'Changed – send again', 'Changed after approval: send it for approval again'],
    'not_sent' => ['text-bg-light border text-secondary', 'bi-send', 'Not sent for approval', 'Not yet sent to the owner for approval'],
][$state] ?? null)
@if($b)<span class="badge {{ $b[0] }} text-nowrap" style="font-weight:600" title="{{ $b[3] }}"><i class="bi {{ $b[1] }} me-1"></i>{{ $b[2] }}</span>@else<span class="text-secondary">—</span>@endif
