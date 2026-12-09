@props([
    'label',
    'value',
    'meta' => null,
    'icon' => 'bx bx-bar-chart-alt-2',
    'tone' => 'burgundy',
])

@php
    $toneClass = match ($tone) {
        'sage' => 'is-sage',
        'gold' => 'is-gold',
        'danger' => 'is-danger',
        default => '',
    };
@endphp

<div class="va-stat-card">
    <div class="va-stat-top">
        <span class="va-stat-label">{{ $label }}</span>
        <span class="va-stat-icon {{ $toneClass }}" aria-hidden="true">
            <i class="{{ $icon }}"></i>
        </span>
    </div>
    <div class="va-stat-value">{{ $value }}</div>
    @if ($meta)
        <div class="va-stat-meta">{{ $meta }}</div>
    @endif
</div>
