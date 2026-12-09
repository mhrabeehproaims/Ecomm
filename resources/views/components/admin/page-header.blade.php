@props([
    'title',
    'eyebrow' => null,
    'subtitle' => null,
    'editorial' => false,
    'breadcrumbs' => [],
])

<div class="va-page-header">
    <div>
        @if ($breadcrumbs !== [])
            <nav aria-label="Breadcrumb" class="mb-2">
                <ol class="breadcrumb">
                    @foreach ($breadcrumbs as $crumb)
                        @if (! empty($crumb['url']) && ! $loop->last)
                            <li class="breadcrumb-item"><a href="{{ $crumb['url'] }}">{{ $crumb['label'] }}</a></li>
                        @else
                            <li class="breadcrumb-item active" aria-current="page">{{ $crumb['label'] }}</li>
                        @endif
                    @endforeach
                </ol>
            </nav>
        @endif
        @if ($eyebrow)
            <div class="va-page-eyebrow">{{ $eyebrow }}</div>
        @endif
        <h4 class="va-page-title {{ $editorial ? 'va-editorial-heading' : '' }}">{{ $title }}</h4>
        @if ($subtitle)
            <p class="va-page-sub">{{ $subtitle }}</p>
        @endif
    </div>
    @if ($actions ?? false)
        <div class="va-page-actions">{{ $actions }}</div>
    @endif
</div>
