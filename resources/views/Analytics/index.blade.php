@extends('layouts.app')

@section('title', 'Store Analytics | Vanthara')
@section('page_title', 'Store Analytics')
@section('topbar_kicker', 'Business Intelligence')

@section('content')
    <div class="main-content"
         id="va-analytics-workspace"
         data-active-tab="{{ $activeTab }}"
         data-live-url="{{ route('admin.analytics.live') }}">
        <div class="page-content">
            <div class="container-fluid">

                <x-admin.page-header
                    eyebrow="Vanthara · Business Intelligence"
                    title="Store Analytics"
                    subtitle="Understand your customers, products, inventory and post-purchase performance."
                    :editorial="true"
                    :breadcrumbs="[
                        ['label' => 'Dashboard', 'url' => auth()->user()?->can('view-dashboard') ? route('home') : null],
                        ['label' => 'Analytics'],
                    ]">
                    <x-slot:actions>
                        <span class="va-analytics-range-pill" title="Timezone: Asia/Kolkata (IST)">
                            <i class="bx bx-calendar" aria-hidden="true"></i>
                            <span>{{ $filter->rangeLabel() }} (IST)</span>
                        </span>
                        <button type="button" class="btn btn-light btn-sm" data-bs-toggle="modal" data-bs-target="#vaMetricDefinitionsModal">
                            <i class="bx bx-info-circle me-1" aria-hidden="true"></i> Metric guide
                        </button>
                        @if ($caps['export'])
                            <div class="dropdown">
                                <button class="btn btn-primary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                    <i class="bx bx-download me-1" aria-hidden="true"></i> Export CSV
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    @if ($caps['sales'])
                                        <li><a class="dropdown-item" href="{{ route('admin.analytics.export', ['report' => 'sales'] + $filter->toQueryArray()) }}">Sales trend</a></li>
                                    @endif
                                    <li><a class="dropdown-item" href="{{ route('admin.analytics.export', ['report' => 'products'] + $filter->toQueryArray()) }}">Product performance</a></li>
                                    @if ($caps['inventory'])
                                        <li><a class="dropdown-item" href="{{ route('admin.analytics.export', ['report' => 'inventory'] + $filter->toQueryArray()) }}">Inventory snapshot</a></li>
                                    @endif
                                    @if ($caps['returns'])
                                        <li><a class="dropdown-item" href="{{ route('admin.analytics.export', ['report' => 'returns'] + $filter->toQueryArray()) }}">Returns &amp; exchanges</a></li>
                                    @endif
                                    @if ($caps['customers'])
                                        <li><a class="dropdown-item" href="{{ route('admin.analytics.export', ['report' => 'customers'] + $filter->toQueryArray()) }}">Customer segments</a></li>
                                    @endif
                                    <li><a class="dropdown-item" href="{{ route('admin.analytics.export', ['report' => 'marketing'] + $filter->toQueryArray()) }}">Traffic sources</a></li>
                                    <li><a class="dropdown-item" href="{{ route('admin.analytics.export', ['report' => 'funnel'] + $filter->toQueryArray()) }}">Conversion funnel</a></li>
                                </ul>
                            </div>
                        @endif
                    </x-slot:actions>
                </x-admin.page-header>

                {{-- Global Report Filters --}}
                <form id="va-analytics-filter-form" method="GET" action="{{ route('admin.analytics') }}" class="va-analytics-filter-bar">
                    <input type="hidden" name="tab" id="va-filter-tab-input" value="{{ $activeTab }}">
                    <div class="row g-2 align-items-end">
                        <div class="col-6 col-md-3 col-xl-2">
                            <label for="va-filter-preset" class="form-label small fw-semibold mb-1">Date range</label>
                            <select name="preset" id="va-filter-preset" class="form-select form-select-sm">
                                @foreach (\App\Support\Analytics\AnalyticsFilter::PRESETS as $key => $label)
                                    <option value="{{ $key }}" {{ $filter->preset === $key ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div id="va-custom-dates" class="col-12 col-md-4 col-xl-3 {{ $filter->preset === 'custom' ? '' : 'd-none' }}">
                            <div class="row g-2">
                                <div class="col-6">
                                    <label for="va-start-date" class="form-label small fw-semibold mb-1">Start (IST)</label>
                                    <input type="date" id="va-start-date" name="start_date" value="{{ $filter->start->toDateString() }}" class="form-control form-control-sm">
                                </div>
                                <div class="col-6">
                                    <label for="va-end-date" class="form-label small fw-semibold mb-1">End (IST)</label>
                                    <input type="date" id="va-end-date" name="end_date" value="{{ $filter->end->toDateString() }}" class="form-control form-control-sm">
                                </div>
                            </div>
                        </div>

                        <div class="col-6 col-md-2">
                            <label for="va-filter-category" class="form-label small fw-semibold mb-1">Category</label>
                            <select name="category_id" id="va-filter-category" class="form-select form-select-sm">
                                <option value="">All categories</option>
                                @foreach ($filterOptions['categories'] as $cat)
                                    <option value="{{ $cat->categ_id }}" {{ $filter->categoryId === (int) $cat->categ_id ? 'selected' : '' }}>{{ $cat->categ_name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-6 col-md-2">
                            <label for="va-filter-brand" class="form-label small fw-semibold mb-1">Brand</label>
                            <select name="brand_id" id="va-filter-brand" class="form-select form-select-sm">
                                <option value="">All brands</option>
                                @foreach ($filterOptions['brands'] as $brand)
                                    <option value="{{ $brand->brand_id }}" {{ $filter->brandId === (int) $brand->brand_id ? 'selected' : '' }}>{{ $brand->brand_name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-6 col-md-3 col-xl-2">
                            <label for="va-filter-product" class="form-label small fw-semibold mb-1">Product</label>
                            <select name="product_id" id="va-filter-product" class="form-select form-select-sm">
                                <option value="">All products</option>
                                @foreach ($filterOptions['products'] as $prod)
                                    <option value="{{ $prod->product_id }}" {{ $filter->productId === (int) $prod->product_id ? 'selected' : '' }}>{{ $prod->product_name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-6 col-md-2 col-xl-1">
                            <label for="va-filter-granularity" class="form-label small fw-semibold mb-1">Grouping</label>
                            <select name="granularity" id="va-filter-granularity" class="form-select form-select-sm">
                                <option value="daily" {{ $filter->granularity === 'daily' ? 'selected' : '' }}>Daily</option>
                                <option value="weekly" {{ $filter->granularity === 'weekly' ? 'selected' : '' }}>Weekly</option>
                                <option value="monthly" {{ $filter->granularity === 'monthly' ? 'selected' : '' }}>Monthly</option>
                            </select>
                        </div>

                        <div class="col-12 col-xl-auto d-flex flex-wrap align-items-center gap-2 ms-xl-auto">
                            <div class="form-check form-switch mb-0 me-1">
                                <input type="hidden" name="compare" value="0">
                                <input class="form-check-input" type="checkbox" id="va-filter-compare" name="compare" value="1" {{ $filter->compare ? 'checked' : '' }}>
                                <label class="form-check-label small" for="va-filter-compare">Compare previous</label>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm">Apply</button>
                            <a href="{{ route('admin.analytics', ['tab' => $activeTab]) }}" class="btn btn-light btn-sm">Reset</a>
                        </div>
                    </div>
                    @if ($filter->compare)
                        <div class="mt-2 small text-muted">
                            Comparing <strong>{{ $filter->rangeLabel() }}</strong> against previous period <strong>{{ $filter->prevRangeLabel() }}</strong> (Asia/Kolkata).
                        </div>
                    @endif
                </form>

                {{-- 7-Tab Analytics Navigation --}}
                @php
                    $tabs = [
                        ['id' => 'overview', 'label' => 'Overview', 'icon' => 'bx bx-grid-alt', 'visible' => true],
                        ['id' => 'live', 'label' => 'Live View', 'icon' => 'bx bx-pulse', 'visible' => true],
                        ['id' => 'sales', 'label' => 'Sales', 'icon' => 'bx bx-rupee', 'visible' => $caps['sales']],
                        ['id' => 'products', 'label' => 'Products', 'icon' => 'bx bx-closet', 'visible' => $caps['products']],
                        ['id' => 'customers', 'label' => 'Customers', 'icon' => 'bx bx-group', 'visible' => $caps['customers']],
                        ['id' => 'inventory', 'label' => 'Inventory', 'icon' => 'bx bx-archive', 'visible' => $caps['inventory']],
                        ['id' => 'marketing', 'label' => 'Marketing', 'icon' => 'bx bx-trending-up', 'visible' => $caps['marketing']],
                    ];
                @endphp

                <nav class="va-analytics-tabs" role="tablist" aria-label="Analytics report sections">
                    @foreach ($tabs as $tabItem)
                        @if ($tabItem['visible'])
                            <button type="button"
                                    role="tab"
                                    class="va-analytics-tab {{ $activeTab === $tabItem['id'] ? 'is-active' : '' }}"
                                    aria-selected="{{ $activeTab === $tabItem['id'] ? 'true' : 'false' }}"
                                    data-va-tab="{{ $tabItem['id'] }}"
                                    data-tab-url="{{ route('admin.analytics.tab', $tabItem['id']) }}">
                                <i class="{{ $tabItem['icon'] }}" aria-hidden="true"></i>
                                <span>{{ $tabItem['label'] }}</span>
                            </button>
                        @endif
                    @endforeach
                </nav>

                {{-- Dynamic Lazy Tab Panel --}}
                <div id="va-analytics-tab-panel" role="tabpanel">
                    @include('Analytics.partials.' . $activeTab, ['filter' => $filter, 'caps' => $caps, 'data' => $tabData])
                </div>

            </div>
        </div>
        <x-footer />
    </div>

    {{-- Metric Definitions Reference Modal --}}
    <div class="modal fade" id="vaMetricDefinitionsModal" tabindex="-1" aria-labelledby="vaMetricDefinitionsTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title va-editorial-heading" id="vaMetricDefinitionsTitle">Analytics Metric Definitions</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <dl class="mb-0">
                        @foreach (\App\Services\Analytics\AnalyticsMetricDefinitions::definitions() as $key => $desc)
                            <dt class="text-capitalize small fw-semibold text-dark mt-2">{{ str_replace('_', ' ', $key) }}</dt>
                            <dd class="text-muted small border-bottom pb-2 mb-0">{{ $desc }}</dd>
                        @endforeach
                    </dl>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('page-scripts')
    <script src="{{ asset('assets/libs/chart.js/chart.umd.js') }}"></script>
    <script src="{{ asset('assets/js/vanthara-analytics.js') }}?v={{ filemtime(public_path('assets/js/vanthara-analytics.js')) }}"></script>
@endpush
