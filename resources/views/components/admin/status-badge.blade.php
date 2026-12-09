@props([
    'label',
    'tone' => 'neutral',
    'icon' => null,
])

@php
    $toneClass = match ($tone) {
        'sage', 'success' => 'va-badge-sage',
        'gold', 'warning' => 'va-badge-gold',
        'burgundy', 'primary' => 'va-badge-burgundy',
        'danger', 'error' => 'va-badge-danger',
        'info' => 'va-badge-info',
        default => 'va-badge-neutral',
    };
@endphp

<span {{ $attributes->merge(['class' => "va-badge {$toneClass}"]) }}>
    @if ($icon)
        <i class="{{ $icon }}" aria-hidden="true"></i>
    @endif
    <span>{{ $label }}</span>
</span>
