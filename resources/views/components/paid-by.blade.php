{{-- How the salary is paid (owner, 21 Dec 2026): Bank · SBI / Bank · NEFT (from the bank details) or By hand. --}}
@props(['employee'])
@php($ch = $employee->payChannel())
<span {{ $attributes->merge(['class' => 'badge '.['sbi' => 'text-bg-primary', 'neft' => 'text-bg-secondary', 'hand' => 'text-bg-warning', 'reliever' => 'text-bg-light border text-secondary', 'missing' => 'text-bg-danger'][$ch]]) }} title="{{ $employee->payChannelLabel() }}">{{ ['sbi' => 'Bank · SBI', 'neft' => 'Bank · NEFT', 'hand' => 'By hand', 'reliever' => 'Not paid', 'missing' => 'No bank'][$ch] }}</span>
