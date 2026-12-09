@php
    $sales = $data['sales']['current'] ?? null;
    $salesDeltas = $data['sales']['deltas'] ?? [];
    $visitors = $data['visitors']['current'] ?? ['sessions' => 0, 'page_views' => 0];
    $visitorsDelta = $data['visitors']['delta'] ?? null;
    $funnel = $data['funnel'] ?? [];
    $live = $data['live'] ?? [];
    $productsData = $data['products'] ?? [];
    $inventory = $data['inventory'] ?? null;
    $returnsData = $data['returns'] ?? null;
    $marketing = $data['marketing'] ?? [];
    $catalogueCounts = $data['catalogue_counts'] ?? ['active_products' => 0, 'available_variants' => 0];
    $bestStyles = $caps['financials'] && !empty($productsData['best_selling_revenue'])
        ? array_slice($productsData['best_selling_revenue'], 0, 5)
        : array_slice($productsData['best_selling_qty'] ?? [], 0, 5);
    $maxUnits = collect($bestStyles)->max('units_sold') ?: 1;
@endphp

{{-- Primary Executive KPI Cards --}}
<div class="va-analytics-kpi-grid">
    @if ($caps['financials'] && $sales)
        <div class="va-stat-card">
            <div class="va-stat-top">
                <span class="va-stat-label">{{ $sales['net_collections_label'] ?? 'Net Collections (Ledger)' }}</span>
                <span class="va-stat-icon is-sage"><i class="bx bx-rupee"></i></span>
            </div>
            <div class="va-stat-value va-tabular">
                {{ $sales['net_collections_available'] ? '₹' . number_format((float) $sales['net_collections'], 2) : 'Unavailable' }}
            </div>
            <div class="va-stat-meta">Net Order Sales ₹{{ number_format((float) $sales['order_value'], 2) }} · {{ $sales['net_collections_note'] }}</div>
            @if ($filter->compare && isset($salesDeltas['net_collections']) && $salesDeltas['net_collections'] !== null)
                <div class="va-kpi-delta {{ $salesDeltas['net_collections'] >= 0 ? 'is-up' : 'is-down' }}">
                    {{ $salesDeltas['net_collections'] >= 0 ? '+' : '' }}{{ $salesDeltas['net_collections'] }}% vs previous period
                </div>
            @endif
        </div>
    @endif

    <div class="va-stat-card">
        <div class="va-stat-top">
            <span class="va-stat-label">Store Visitors</span>
            <span class="va-stat-icon"><i class="bx bx-group"></i></span>
        </div>
        <div class="va-stat-value va-tabular">{{ number_format((int) $visitors['sessions']) }}</div>
        <div class="va-stat-meta">{{ number_format((int) $visitors['page_views']) }} page views (non-bot sessions)</div>
        @if ($filter->compare && $visitorsDelta !== null)
            <div class="va-kpi-delta {{ $visitorsDelta >= 0 ? 'is-up' : 'is-down' }}">
                {{ $visitorsDelta >= 0 ? '+' : '' }}{{ $visitorsDelta }}% vs previous period
            </div>
        @endif
    </div>

    @if ($caps['financials'] && $sales)
        <div class="va-stat-card">
            <div class="va-stat-top">
                <span class="va-stat-label">Valid Orders</span>
                <span class="va-stat-icon"><i class="bx bx-shopping-bag"></i></span>
            </div>
            <div class="va-stat-value va-tabular">{{ number_format((int) $sales['orders_count']) }}</div>
            <div class="va-stat-meta">{{ $sales['completed_orders'] }} completed · {{ $sales['pending_orders'] }} pending</div>
            @if ($filter->compare && isset($salesDeltas['orders_count']) && $salesDeltas['orders_count'] !== null)
                <div class="va-kpi-delta {{ $salesDeltas['orders_count'] >= 0 ? 'is-up' : 'is-down' }}">
                    {{ $salesDeltas['orders_count'] >= 0 ? '+' : '' }}{{ $salesDeltas['orders_count'] }}% vs previous period
                </div>
            @endif
        </div>

        <div class="va-stat-card">
            <div class="va-stat-top">
                <span class="va-stat-label">Conversion Rate</span>
                <span class="va-stat-icon is-sage"><i class="bx bx-target-lock"></i></span>
            </div>
            <div class="va-stat-value va-tabular">{{ number_format((float) ($funnel['overall_conversion_rate'] ?? 0), 2) }}%</div>
            <div class="va-stat-meta">{{ $funnel['converted_sessions'] ?? 0 }} converted / {{ $funnel['cohort_visited_sessions'] ?? 0 }} visited sessions</div>
        </div>

        <div class="va-stat-card">
            <div class="va-stat-top">
                <span class="va-stat-label">Average Order Value</span>
                <span class="va-stat-icon is-gold"><i class="bx bx-wallet"></i></span>
            </div>
            <div class="va-stat-value va-tabular">₹{{ number_format((float) $sales['average_order_value'], 2) }}</div>
            <div class="va-stat-meta">Gross ₹{{ number_format((float) $sales['gross_sales'], 2) }} · Discounts ₹{{ number_format((float) $sales['discounts'], 2) }}</div>
            @if ($filter->compare && isset($salesDeltas['average_order_value']) && $salesDeltas['average_order_value'] !== null)
                <div class="va-kpi-delta {{ $salesDeltas['average_order_value'] >= 0 ? 'is-up' : 'is-down' }}">
                    {{ $salesDeltas['average_order_value'] >= 0 ? '+' : '' }}{{ $salesDeltas['average_order_value'] }}% vs previous period
                </div>
            @endif
        </div>
    @endif

    @if ($caps['returns'] && $returnsData)
        <div class="va-stat-card">
            <div class="va-stat-top">
                <span class="va-stat-label">Return Rate</span>
                <span class="va-stat-icon is-gold"><i class="bx bx-revision"></i></span>
            </div>
            <div class="va-stat-value va-tabular">
                {{ $returnsData['summary']['return_rate'] !== null ? number_format((float) $returnsData['summary']['return_rate'], 1) . '%' : 'Unavailable' }}
            </div>
            <div class="va-stat-meta">{{ $returnsData['summary']['requested_count'] }} requests · {{ $returnsData['summary']['returned_units'] }} units</div>
        </div>
    @endif
</div>

{{-- Sales Performance Chart (Authorized Financials Only) --}}
@if ($caps['financials'])
    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <h5 class="card-title mb-0">Sales Performance</h5>
                <small class="text-muted">Order value across {{ $filter->rangeLabel() }} (Asia/Kolkata)</small>
            </div>
            <div class="d-flex gap-3 small text-muted">
                <span>Gross: <strong class="text-dark">₹{{ number_format((float) ($sales['gross_sales'] ?? 0), 2) }}</strong></span>
                @if (($sales['refunds'] ?? null) !== null)
                    <span>Refunds: <strong class="text-dark">₹{{ number_format((float) $sales['refunds'], 2) }}</strong></span>
                @endif
            </div>
        </div>
        <div class="card-body">
            @if (empty($data['sales_trend']))
                <x-admin.empty-state icon="bx bx-line-chart" title="No sales data in range" description="Orders matching the selected filters will chart here." />
            @else
                <div class="va-chart-box">
                    <canvas id="vaOverviewSalesChart" aria-label="Sales performance trend"></canvas>
                </div>
                @php
                    $salesChartSpec = [
                        'type' => 'line',
                        'currency' => true,
                        'legend' => true,
                        'labels' => array_column($data['sales_trend'], 'label'),
                        'datasets' => [
                            [
                                'label' => 'Order Value (INR)',
                                'data' => array_column($data['sales_trend'], 'order_total'),
                                'borderColor' => '#800b45',
                                'borderWidth' => 2.5,
                                'tension' => 0.36,
                                'fill' => true,
                                'fillGradient' => true,
                                'pointRadius' => 2.5,
                                'pointHoverRadius' => 5,
                            ],
                        ],
                    ];
                @endphp
                <script type="application/json" data-va-chart="vaOverviewSalesChart">@json($salesChartSpec)</script>
            @endif
        </div>
    </div>
@endif

{{-- Live Store Activity & Conversion Funnel --}}
<div class="row g-4 mb-4">
    <div class="col-12 col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-2">
                    <span class="va-live-dot" data-va-live-dot aria-hidden="true"></span>
                    <div>
                        <h5 class="card-title mb-0">Live Store Activity</h5>
                        <small class="text-muted" data-va-live-status>Currently online ({{ $live['live_window_minutes'] ?? 5 }}-min window) · {{ $live['refreshed_at'] ?? '' }}</small>
                    </div>
                </div>
                <button type="button" class="btn btn-light btn-sm" data-va-switch-tab="live">Live View</button>
            </div>
            <div class="card-body">
                <div class="d-flex align-items-baseline justify-content-between mb-3 pb-2 border-bottom">
                    <div>
                        <div class="text-muted small">Active visitors</div>
                        <div class="fs-2 fw-bold va-tabular text-dark" data-va-live-metric="active_visitors">{{ $live['active_visitors'] ?? 0 }}</div>
                    </div>
                    <div class="text-end">
                        <div class="text-muted small">Visitors today</div>
                        <div class="fs-5 fw-semibold va-tabular" data-va-live-metric="visitors_today">{{ $live['visitors_today'] ?? 0 }}</div>
                    </div>
                </div>
                <div class="d-flex flex-column gap-2 small">
                    <div class="d-flex justify-content-between py-1">
                        <span class="text-muted">Active authenticated customers</span>
                        <strong class="va-tabular" data-va-live-metric="active_authenticated_customers">{{ $live['active_authenticated_customers'] ?? 0 }}</strong>
                    </div>
                    <div class="d-flex justify-content-between py-1">
                        <span class="text-muted">Active shopping sessions</span>
                        <strong class="va-tabular" data-va-live-metric="active_shopping_sessions">{{ $live['active_shopping_sessions'] ?? 0 }}</strong>
                    </div>
                    <div class="d-flex justify-content-between py-1">
                        <span class="text-muted">Active carts ({{ \App\Services\Analytics\VisitorAnalyticsService::CART_INACTIVITY_MINUTES }}m window)</span>
                        <strong class="va-tabular" data-va-live-metric="active_carts">{{ $live['active_carts'] ?? 0 }}</strong>
                    </div>
                    <div class="d-flex justify-content-between py-1">
                        <span class="text-muted">Checking out</span>
                        <strong class="va-tabular" data-va-live-metric="checking_out">{{ $live['checking_out'] ?? 0 }}</strong>
                    </div>
                    @if ($caps['financials'])
                        <div class="d-flex justify-content-between py-1">
                            <span class="text-muted">Purchases today</span>
                            <strong class="va-tabular" data-va-live-metric="purchases_today">{{ $live['purchases_today'] ?? 0 }}</strong>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header d-flex align-items-center justify-content-between">
                <div>
                    <h5 class="card-title mb-0">Conversion Funnel</h5>
                    <small class="text-muted">Unique storefront sessions per stage</small>
                </div>
                <span class="badge bg-light text-dark va-tabular">{{ $funnel['overall_conversion_rate'] ?? 0 }}% overall</span>
            </div>
            <div class="card-body">
                @if (!empty($funnel['history_note']))
                    <div class="alert alert-light border py-2 px-3 small mb-3">
                        <i class="bx bx-info-circle me-1 text-primary"></i> {{ $funnel['history_note'] }}
                    </div>
                @endif
                <div class="d-flex flex-column gap-3">
                    @foreach (($funnel['stages'] ?? []) as $stage)
                        <div>
                            <div class="d-flex justify-content-between align-items-baseline small mb-1">
                                <span class="fw-medium">{{ $stage['label'] }}</span>
                                <span class="va-tabular">
                                    <strong>{{ number_format($stage['sessions']) }}</strong>
                                    <span class="text-muted ms-1">({{ $stage['percent_of_store_visited'] }}%)</span>
                                </span>
                            </div>
                            <div class="va-progress-track">
                                <div class="va-progress-fill" style="width: {{ max(0, min(100, (float) $stage['percent_of_store_visited'])) }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-3 pt-2 border-top d-flex justify-content-between small text-muted">
                    <span>Abandoned cart sessions (&gt;{{ $funnel['abandonment_window_minutes'] ?? 30 }}m idle)</span>
                    <strong class="text-dark va-tabular">{{ $funnel['abandoned_cart_sessions'] ?? 0 }} @if(($funnel['abandoned_cart_rate'] ?? null) !== null) ({{ $funnel['abandoned_cart_rate'] }}%) @endif</strong>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Best-Selling Styles --}}
<div class="card">
    <div class="card-header d-flex align-items-center justify-content-between">
        <div>
            <h5 class="card-title mb-0">Best-Selling Styles</h5>
            <small class="text-muted">Top performing styles excluding cancelled and zero-charge replacement orders</small>
        </div>
        <button type="button" class="btn btn-light btn-sm" data-va-switch-tab="products">View report</button>
    </div>
    <div class="card-body">
        @if (empty($bestStyles))
            <x-admin.empty-state icon="bx bx-closet" title="No product sales in this period" description="Best-selling styles will appear once valid orders are recorded." />
        @else
            <div class="d-flex flex-column gap-3">
                @foreach ($bestStyles as $prod)
                    @php $pct = $maxUnits > 0 ? round(($prod['units_sold'] / $maxUnits) * 100) : 0; @endphp
                    <div class="d-flex align-items-center gap-3 pb-2 border-bottom">
                        @if (!empty($prod['thumbnail_url']))
                            <img src="{{ $prod['thumbnail_url'] }}" alt="{{ $prod['name'] }}" class="va-thumb" width="44" height="54">
                        @else
                            <div class="va-thumb-empty"><i class="bx bx-image"></i></div>
                        @endif
                        <div class="flex-grow-1 min-w-0">
                            <div class="d-flex justify-content-between align-items-baseline gap-2 mb-1">
                                <span class="fw-semibold text-truncate">{{ $prod['name'] }}</span>
                                @if ($caps['financials'] && $prod['revenue'] !== null)
                                    <span class="fw-semibold va-tabular">₹{{ number_format((float) $prod['revenue'], 2) }}</span>
                                @endif
                            </div>
                            <div class="small text-muted mb-1">{{ $prod['units_sold'] }} units sold · {{ $prod['category'] }}</div>
                            <div class="va-progress-track">
                                <div class="va-progress-fill" style="width: {{ $pct }}%"></div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

{{-- Traffic Sources & Device Breakdown --}}
<div class="row g-4 mb-4">
    <div class="col-12 col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header d-flex align-items-center justify-content-between">
                <div>
                    <h5 class="card-title mb-0">Traffic Sources</h5>
                    <small class="text-muted">First-party storefront session attribution</small>
                </div>
                <button type="button" class="btn btn-light btn-sm" data-va-switch-tab="marketing">Marketing</button>
            </div>
            <div class="card-body">
                @if (empty($marketing['traffic_sources']))
                    <x-admin.empty-state icon="bx bx-compass" title="No attributed sessions yet" description="Traffic channels populate automatically as storefront visits arrive." />
                @else
                    <div class="d-flex flex-column gap-3">
                        @foreach (array_slice($marketing['traffic_sources'], 0, 5) as $src)
                            <div>
                                <div class="d-flex justify-content-between small mb-1">
                                    <span class="fw-medium">{{ $src['source'] }}</span>
                                    <span class="va-tabular"><strong>{{ $src['share'] }}%</strong> <span class="text-muted">({{ $src['sessions'] }})</span></span>
                                </div>
                                <div class="va-progress-track">
                                    <div class="va-progress-fill is-gold" style="width: {{ $src['share'] }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header">
                <h5 class="card-title mb-0">Device Breakdown</h5>
                <small class="text-muted">Coarse device classification without browser fingerprinting</small>
            </div>
            <div class="card-body">
                @if (($marketing['total_sessions'] ?? 0) === 0 || empty($marketing['device_breakdown']))
                    <x-admin.empty-state icon="bx bx-devices" title="No session device data yet" description="Mobile, desktop, and tablet mix appears as visitors browse." />
                @else
                    @php
                        $topDevice = collect($marketing['device_breakdown'])->sortByDesc('sessions')->first();
                        $deviceSpec = [
                            'type' => 'doughnut',
                            'legend' => false,
                            'labels' => array_column($marketing['device_breakdown'], 'device'),
                            'datasets' => [[
                                'data' => array_column($marketing['device_breakdown'], 'sessions'),
                                'backgroundColor' => ['#800b45', '#b59a68', '#f3e5eb', '#81767c'],
                                'borderWidth' => 0,
                            ]],
                        ];
                    @endphp
                    <div class="va-chart-box is-donut mb-3">
                        <canvas id="vaOverviewDeviceChart" aria-label="Device breakdown"></canvas>
                        @if ($topDevice)
                            <div class="va-donut-center">
                                <strong>{{ $topDevice['share'] }}%</strong>
                                <span>{{ $topDevice['device'] }}</span>
                            </div>
                        @endif
                    </div>
                    <script type="application/json" data-va-chart="vaOverviewDeviceChart">@json($deviceSpec)</script>
                    <div class="d-flex flex-column gap-1 small">
                        @foreach ($marketing['device_breakdown'] as $dev)
                            <div class="d-flex justify-content-between">
                                <span>{{ $dev['device'] }}</span>
                                <span class="fw-semibold va-tabular">{{ $dev['share'] }}% ({{ $dev['sessions'] }})</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

{{-- Inventory Insights & Fashion Highlights --}}
<div class="row g-4">
    @if ($caps['inventory'] && $inventory)
        <div class="col-12 col-xl-6">
            <div class="card h-100 mb-0">
                <div class="card-header d-flex align-items-center justify-content-between">
                    <div>
                        <h5 class="card-title mb-0">Inventory Insights</h5>
                        <small class="text-muted">Canonical ProductInventoryService stock breakdown</small>
                    </div>
                    <button type="button" class="btn btn-light btn-sm" data-va-switch-tab="inventory">Inventory report</button>
                </div>
                <div class="card-body">
                    <div class="d-flex justify-content-between py-2 border-bottom small">
                        <span class="text-muted">Active products / sellable variants</span>
                        <strong class="va-tabular">{{ $catalogueCounts['active_products'] }} / {{ $catalogueCounts['available_variants'] }}</strong>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom small">
                        <span class="text-muted">Low-stock variants</span>
                        <strong class="va-tabular text-warning">{{ $inventory['low_stock_count'] }}</strong>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom small">
                        <span class="text-muted">Out-of-stock variants</span>
                        <strong class="va-tabular text-danger">{{ $inventory['out_of_stock_count'] }}</strong>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom small">
                        <span class="text-muted">Slow-moving active products</span>
                        <strong class="va-tabular">{{ $inventory['slow_moving_count'] }}</strong>
                    </div>
                    <div class="d-flex justify-content-between pt-2 small">
                        <span class="text-muted">Active reserved units (checkout + exchange)</span>
                        <strong class="va-tabular">{{ $inventory['total_reserved'] }}</strong>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <div class="col-12 {{ ($caps['inventory'] && $inventory) ? 'col-xl-6' : '' }}">
        <div class="card h-100 mb-0">
            <div class="card-header d-flex align-items-center justify-content-between">
                <div>
                    <h5 class="card-title mb-0">Fashion Highlights</h5>
                    <small class="text-muted">Top garment sizes &amp; colours from historical snapshots</small>
                </div>
                <button type="button" class="btn btn-light btn-sm" data-va-switch-tab="products">Sizes &amp; colours</button>
            </div>
            <div class="card-body">
                @php
                    $topSize = $productsData['best_sizes'][0] ?? null;
                    $topColour = $productsData['best_colours'][0] ?? null;
                @endphp
                <div class="d-flex justify-content-between py-2 border-bottom small">
                    <span class="text-muted">Best-selling size</span>
                    <strong>{{ $topSize ? $topSize['size'] . ' (' . $topSize['units_sold'] . ' units)' : 'No size sales yet' }}</strong>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom small">
                    <span class="text-muted">Best-selling colour</span>
                    <strong class="d-inline-flex align-items-center gap-2">
                        @if ($topColour)
                            <span class="va-swatch-dot" style="background-color: {{ $topColour['hex'] }}"></span>
                            {{ $topColour['colour'] }} ({{ $topColour['units_sold'] }} units)
                        @else
                            No colour sales yet
                        @endif
                    </strong>
                </div>
                @if ($caps['returns'] && $returnsData)
                    <div class="d-flex justify-content-between py-2 border-bottom small">
                        <span class="text-muted">Top return reason</span>
                        <strong>{{ $returnsData['reasons'][0]['reason'] ?? 'No return requests in range' }}</strong>
                    </div>
                    <div class="d-flex justify-content-between pt-2 small">
                        <span class="text-muted">Exchange requests / completed</span>
                        <strong class="va-tabular">{{ $returnsData['summary']['exchange_request_count'] }} / {{ $returnsData['summary']['completed_exchange_count'] }}</strong>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
