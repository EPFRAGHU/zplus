{{-- On leave today / rejoined from a leave (owner, 21 Dec 2026). Needs the employee's leaves (loaded or lazy). --}}
@props(['employee'])
@php($now = $employee->leaveOn(now()))
@php($back = $now ? null : $employee->leaves->first(fn ($l) => $l->rejoin_date && $l->rejoin_date->lte(now())))
@if($now)<div><span class="badge c-LV" title="{{ $now->label() }}">On leave{{ $now->lastDay() ? ' till '.$now->lastDay()->format('d.m.Y') : '' }}</span></div>
@elseif($back)<div><span class="badge text-bg-info" title="{{ $back->label() }}">Rejoined {{ $back->rejoin_date->format('d.m.Y') }}</span></div>@endif
