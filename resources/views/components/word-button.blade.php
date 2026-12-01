{{-- Blue "Word" button next to a PDF button (owner, 1 Dec 2026): the same document as an editable Word file.
     Staff only (billing / manage-masters); Document::respond() checks the same. --}}
@props(['href', 'label' => 'Word', 'small' => false])
@canany(['billing', 'manage-masters'])
<a {{ $attributes->merge(['class' => 'btn btn-primary'.($small ? ' btn-sm' : '')]) }} href="{{ $href.(str_contains($href, '?') ? '&' : '?').'format=word' }}" title="Download as a Word file for editing"><i class="bi bi-file-earmark-word me-1"></i>{{ $label }}</a>
@endcanany
