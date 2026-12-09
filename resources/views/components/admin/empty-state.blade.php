@props([
    'icon' => 'bx bx-package',
    'title',
    'description' => null,
    'actionUrl' => null,
    'actionLabel' => null,
])

<div {{ $attributes->merge(['class' => 'va-empty-state']) }}>
    <div class="va-empty-icon" aria-hidden="true">
        <i class="{{ $icon }}"></i>
    </div>
    <h6>{{ $title }}</h6>
    @if ($description)
        <p>{{ $description }}</p>
    @endif
    @if ($actionUrl && $actionLabel)
        <a href="{{ $actionUrl }}" class="btn btn-primary btn-sm">{{ $actionLabel }}</a>
    @endif
</div>
