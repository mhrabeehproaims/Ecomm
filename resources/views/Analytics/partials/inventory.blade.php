@php
    $inv = $data['inventory'];
    $sum = $inv['summary'];
@endphp

<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="small text-muted">Canonical ProductInventoryService reconciliation (available excludes active reservations; parent equals variant sum including inactive).</div>
    <a href="{{ route('admin.analytics.export', ['report' => 'inventory'] + $filter->toQueryArray()) }}" class="btn btn-light btn-sm">
        <i class="bx bx-download me-1"></i> Export CSV
    </a>
</div>

<div class="va-analytics-kpi-grid">
    <div class="va-stat-card">
        <div class="va-stat-top">
            <span class="va-stat-label">Total Available Inventory</span>
            <span class="va-stat-icon"><i class="bx bx-archive"></i></span>
        </div>
        <div class="va-stat-value va-tabular">{{ number_format($sum['total_available']) }}</div>
        <div class="va-stat-meta">{{ number_format($sum['sellable_available']) }} sellable · {{ number_format($sum['inactive_inventory']) }} inactive</div>
    </div>

    <div class="va-stat-card">
        <div class="va-stat-top">
            <span class="va-stat-label">Reserved Inventory</span>
            <span class="va-stat-icon is-gold"><i class="bx bx-time-five"></i></span>
        </div>
        <div class="va-stat-value va-tabular">{{ number_format($sum['total_reserved']) }}</div>
        <div class="va-stat-meta">{{ $sum['reserved_checkout'] }} checkout holds · {{ $sum['reserved_exchange'] }} exchange holds</div>
    </div>

    <div class="va-stat-card">
        <div class="va-stat-top">
            <span class="va-stat-label">Physical Stock On Hand</span>
            <span class="va-stat-icon is-sage"><i class="bx bx-box"></i></span>
        </div>
        <div class="va-stat-value va-tabular">{{ number_format($sum['physical_inventory']) }}</div>
        <div class="va-stat-meta">Available aggregate + active reservations</div>
    </div>

    <div class="va-stat-card">
        <div class="va-stat-top">
            <span class="va-stat-label">Low / Out-of-Stock Variants</span>
            <span class="va-stat-icon is-gold"><i class="bx bx-error-alt"></i></span>
        </div>
        <div class="va-stat-value va-tabular">{{ $sum['low_stock_count'] }} / {{ $sum['out_of_stock_count'] }}</div>
        <div class="va-stat-meta">{{ $sum['overall_sell_through_rate'] }}% period sell-through proxy</div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-12 col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header"><h5 class="card-title mb-0">Stock Movement Trend (Ledger Adjustments &amp; Orders)</h5></div>
            <div class="card-body">
                @if (empty($inv['movement_trend']))
                    <x-admin.empty-state icon="bx bx-transfer" title="No stock movements in period" description="Stock in/out movements appear from stock_management." />
                @else
                    <div class="va-chart-box">
                        <canvas id="vaInventoryMovementChart" aria-label="Inventory stock movement trend"></canvas>
                    </div>
                    @php
                        $movSpec = [
                            'type' => 'bar',
                            'legend' => true,
                            'labels' => array_column($inv['movement_trend'], 'label'),
                            'datasets' => [
                                ['label' => 'Units In', 'data' => array_column($inv['movement_trend'], 'units_in'), 'backgroundColor' => '#527d64', 'borderRadius' => 4],
                                ['label' => 'Units Out', 'data' => array_column($inv['movement_trend'], 'units_out'), 'backgroundColor' => '#800b45', 'borderRadius' => 4],
                            ],
                        ];
                    @endphp
                    <script type="application/json" data-va-chart="vaInventoryMovementChart">@json($movSpec)</script>
                @endif
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header"><h5 class="card-title mb-0">Available Stock by Category</h5></div>
            <div class="card-body p-0">
                @if (empty($inv['by_category']))
                    <div class="p-4"><x-admin.empty-state icon="bx bx-category" title="No categories tracked" description="Category stock totals appear here." /></div>
                @else
                    <div class="table-responsive">
                        <table class="table mb-0">
                            <thead><tr><th>Category</th><th>Products</th><th class="text-end">Available Units</th></tr></thead>
                            <tbody>
                                @foreach ($inv['by_category'] as $cat)
                                    <tr>
                                        <td class="fw-medium">{{ $cat['category'] }}</td>
                                        <td class="va-tabular">{{ $cat['products_count'] }}</td>
                                        <td class="text-end va-tabular fw-semibold">{{ number_format($cat['available_units']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-12 col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0">Low &amp; Out-of-Stock Variants</h5>
                <a href="{{ route('stocks.index') }}" class="btn btn-light btn-sm">Open Stock Control</a>
            </div>
            <div class="card-body p-0">
                @php $alerts = array_merge($inv['out_of_stock_variants'], $inv['low_stock_variants']); @endphp
                @if (empty($alerts))
                    <div class="p-4"><x-admin.empty-state icon="bx bx-check-circle" title="All active variants healthy" description="No active variants are currently low or out of stock." /></div>
                @else
                    <div class="table-responsive">
                        <table class="table mb-0 align-middle">
                            <thead><tr><th>SKU / Product</th><th>Variant</th><th>Stock</th><th>Min</th><th>Action</th></tr></thead>
                            <tbody>
                                @foreach (array_slice($alerts, 0, 12) as $al)
                                    <tr>
                                        <td>
                                            <div class="fw-semibold">{{ $al['product_name'] }}</div>
                                            <code class="small">{{ $al['sku'] }}</code>
                                        </td>
                                        <td class="small">{{ $al['colour'] }} / {{ $al['size'] }}</td>
                                        <td><x-admin.status-badge :label="(string) $al['stock']" :tone="$al['stock'] <= 0 ? 'danger' : 'gold'" /></td>
                                        <td class="va-tabular text-muted">{{ $al['minimum_stock'] }}</td>
                                        <td><a href="{{ route('stocks.show', $al['product_id']) }}" class="btn btn-light btn-sm">Adjust</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header"><h5 class="card-title mb-0">Fast-Moving &amp; Slow-Moving Products</h5></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table mb-0 align-middle">
                        <thead><tr><th>Product</th><th>Available</th><th>Period Sold</th><th>Sell-Through Proxy</th><th>Action</th></tr></thead>
                        <tbody>
                            @foreach (array_slice(array_merge($inv['fast_moving'], $inv['slow_moving']), 0, 12) as $pv)
                                <tr>
                                    <td>
                                        <div class="fw-medium">{{ $pv['name'] }}</div>
                                        <div class="small text-muted">{{ $pv['category'] }}</div>
                                    </td>
                                    <td class="va-tabular">{{ $pv['available_stock'] }}</td>
                                    <td class="va-tabular">{{ $pv['units_sold'] }}</td>
                                    <td class="va-tabular">{{ $pv['sell_through_rate'] }}%</td>
                                    <td><a href="{{ route('products.edit', $pv['product_id']) }}" class="btn btn-light btn-sm">Product</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
