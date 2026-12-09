@php
    $sales = $data['sales'];
    $curr = $sales['summary']['current'];
    $deltas = $sales['summary']['deltas'];
    $returns = $data['returns'] ?? null;
@endphp

<div class="va-analytics-kpi-grid">
    <div class="va-stat-card">
        <div class="va-stat-top">
            <span class="va-stat-label">Gross Order Value</span>
            <span class="va-stat-icon"><i class="bx bx-receipt"></i></span>
        </div>
        <div class="va-stat-value va-tabular">₹{{ number_format((float) $curr['gross_sales'], 2) }}</div>
        <div class="va-stat-meta">Before order discounts (tax-inclusive retail pricing)</div>
    </div>

    <div class="va-stat-card">
        <div class="va-stat-top">
            <span class="va-stat-label">Discounts</span>
            <span class="va-stat-icon is-gold"><i class="bx bx-purchase-tag"></i></span>
        </div>
        <div class="va-stat-value va-tabular">₹{{ number_format((float) $curr['discounts'], 2) }}</div>
        <div class="va-stat-meta">Coupon &amp; order-level markdowns</div>
    </div>

    <div class="va-stat-card">
        <div class="va-stat-top">
            <span class="va-stat-label">Net Order Sales</span>
            <span class="va-stat-icon is-sage"><i class="bx bx-shopping-bag"></i></span>
        </div>
        <div class="va-stat-value va-tabular">₹{{ number_format((float) $curr['order_value'], 2) }}</div>
        <div class="va-stat-meta">Gross ₹{{ number_format((float) $curr['gross_sales'], 2) }} minus discounts</div>
    </div>

    <div class="va-stat-card">
        <div class="va-stat-top">
            <span class="va-stat-label">{{ $curr['net_collections_label'] }}</span>
            <span class="va-stat-icon is-sage"><i class="bx bx-rupee"></i></span>
        </div>
        <div class="va-stat-value va-tabular">
            {{ $curr['net_collections_available'] ? '₹' . number_format((float) $curr['net_collections'], 2) : 'Unavailable' }}
        </div>
        <div class="va-stat-meta">{{ $curr['net_collections_note'] }}</div>
    </div>

    <div class="va-stat-card">
        <div class="va-stat-top">
            <span class="va-stat-label">Verified Refunds</span>
            <span class="va-stat-icon"><i class="bx bx-revision"></i></span>
        </div>
        <div class="va-stat-value va-tabular">
            {{ $curr['refunds'] !== null ? '₹' . number_format((float) $curr['refunds'], 2) : 'Order-level only' }}
        </div>
        <div class="va-stat-meta">Ledger-verified refund postings</div>
    </div>

    <div class="va-stat-card">
        <div class="va-stat-top">
            <span class="va-stat-label">Profit / Gross Margin</span>
            <span class="va-stat-icon"><i class="bx bx-lock-alt"></i></span>
        </div>
        <div class="va-stat-value">Unavailable</div>
        <div class="va-stat-meta">{{ $sales['summary']['profit_margin']['reason'] }}</div>
    </div>
</div>

<div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="card-title mb-0">Sales Trend ({{ ucfirst($filter->granularity) }})</h5>
            <small class="text-muted">Order value, discounts, and verified ledger net sales across {{ $filter->rangeLabel() }}</small>
        </div>
        <a href="{{ route('admin.analytics.export', ['report' => 'sales'] + $filter->toQueryArray()) }}" class="btn btn-light btn-sm">
            <i class="bx bx-download me-1"></i> Export CSV
        </a>
    </div>
    <div class="card-body">
        @if (empty($sales['trend']))
            <x-admin.empty-state icon="bx bx-line-chart" title="No sales trend data" description="Valid non-replacement orders will appear here." />
        @else
            <div class="va-chart-box">
                <canvas id="vaSalesTrendChart" aria-label="Detailed sales trend"></canvas>
            </div>
            @php
                $datasets = [
                    [
                        'label' => 'Order Value (INR)',
                        'data' => array_column($sales['trend'], 'order_total'),
                        'borderColor' => '#800b45',
                        'borderWidth' => 2.5,
                        'tension' => 0.35,
                        'fill' => true,
                        'fillGradient' => true,
                    ],
                ];
                if (! $filter->hasScopedCatalogueFilters()) {
                    $datasets[] = [
                        'label' => 'Net Collections (Ledger INR)',
                        'data' => array_column($sales['trend'], 'ledger_net'),
                        'borderColor' => '#527d64',
                        'borderWidth' => 2,
                        'tension' => 0.35,
                        'fill' => false,
                    ];
                }
                $salesSpec = [
                    'type' => 'line',
                    'currency' => true,
                    'legend' => true,
                    'labels' => array_column($sales['trend'], 'label'),
                    'datasets' => $datasets,
                ];
            @endphp
            <script type="application/json" data-va-chart="vaSalesTrendChart">@json($salesSpec)</script>
        @endif
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-12 col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header"><h5 class="card-title mb-0">Sales by Category</h5></div>
            <div class="card-body p-0">
                @if (empty($sales['by_category']))
                    <div class="p-4"><x-admin.empty-state icon="bx bx-category" title="No category sales" description="Category revenue appears after orders are placed." /></div>
                @else
                    <div class="table-responsive">
                        <table class="table mb-0">
                            <thead><tr><th>Category</th><th>Orders</th><th>Units</th><th class="text-end">Revenue</th></tr></thead>
                            <tbody>
                                @foreach ($sales['by_category'] as $row)
                                    <tr>
                                        <td class="fw-medium">{{ $row['name'] }}</td>
                                        <td class="va-tabular">{{ $row['orders_count'] }}</td>
                                        <td class="va-tabular">{{ $row['units_sold'] }}</td>
                                        <td class="text-end va-tabular fw-semibold">₹{{ number_format((float) $row['revenue'], 2) }}</td>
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
            <div class="card-header"><h5 class="card-title mb-0">Sales by Brand</h5></div>
            <div class="card-body p-0">
                @if (empty($sales['by_brand']))
                    <div class="p-4"><x-admin.empty-state icon="bx bx-award" title="No brand sales" description="Brand revenue appears after orders are placed." /></div>
                @else
                    <div class="table-responsive">
                        <table class="table mb-0">
                            <thead><tr><th>Brand</th><th>Orders</th><th>Units</th><th class="text-end">Revenue</th></tr></thead>
                            <tbody>
                                @foreach ($sales['by_brand'] as $row)
                                    <tr>
                                        <td class="fw-medium">{{ $row['name'] }}</td>
                                        <td class="va-tabular">{{ $row['orders_count'] }}</td>
                                        <td class="va-tabular">{{ $row['units_sold'] }}</td>
                                        <td class="text-end va-tabular fw-semibold">₹{{ number_format((float) $row['revenue'], 2) }}</td>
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
            <div class="card-header"><h5 class="card-title mb-0">Payment Method Mix</h5></div>
            <div class="card-body p-0">
                @if (empty($sales['by_payment_method']))
                    <div class="p-4"><x-admin.empty-state icon="bx bx-credit-card" title="No payment records" description="Payment channel totals appear once orders exist." /></div>
                @else
                    <div class="table-responsive">
                        <table class="table mb-0">
                            <thead><tr><th>Payment method</th><th>Orders</th><th class="text-end">Order total</th></tr></thead>
                            <tbody>
                                @foreach ($sales['by_payment_method'] as $row)
                                    <tr>
                                        <td class="fw-semibold">{{ $row['method'] }}</td>
                                        <td class="va-tabular">{{ $row['orders_count'] }}</td>
                                        <td class="text-end va-tabular">₹{{ number_format((float) $row['order_total'], 2) }}</td>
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
            <div class="card-header"><h5 class="card-title mb-0">Order Status Distribution &amp; Return Adjustments</h5></div>
            <div class="card-body">
                @foreach ($sales['status_distribution'] as $st)
                    <div class="d-flex justify-content-between py-1 border-bottom small">
                        <span class="text-capitalize">{{ str_replace('_', ' ', $st['status']) }}</span>
                        <span class="va-tabular"><strong>{{ $st['orders_count'] }}</strong> · ₹{{ number_format((float) $st['order_total'], 2) }}</span>
                    </div>
                @endforeach

                <div class="mt-3 pt-2">
                    <div class="small fw-semibold text-uppercase text-muted mb-2">Return Financial Adjustments</div>
                    <div class="d-flex justify-content-between small py-1">
                        <span class="text-muted">Requested return claim value</span>
                        <strong class="va-tabular">₹{{ number_format((float) $sales['return_adjustments']['requested_return_value'], 2) }}</strong>
                    </div>
                    <div class="d-flex justify-content-between small py-1">
                        <span class="text-muted">Verified ledger refunds issued</span>
                        <strong class="va-tabular">₹{{ number_format((float) $sales['return_adjustments']['verified_ledger_refunds'], 2) }}</strong>
                    </div>
                    <div class="d-flex justify-content-between small py-1">
                        <span class="text-muted">Exchange price differences</span>
                        <strong class="va-tabular">₹{{ number_format((float) $sales['return_adjustments']['exchange_price_difference'], 2) }}</strong>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@if ($caps['returns'] && $returns)
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <div>
                <h5 class="card-title mb-0">Returns &amp; Exchange Operations Summary</h5>
                <small class="text-muted">Requested vs received vs inspected vs completed post-purchase outcomes</small>
            </div>
            <a href="{{ route('admin.analytics.export', ['report' => 'returns'] + $filter->toQueryArray()) }}" class="btn btn-light btn-sm">Export Returns CSV</a>
        </div>
        <div class="card-body">
            <div class="row g-3 text-center">
                <div class="col-6 col-md-2"><div class="p-2 border rounded"><div class="small text-muted">Requested</div><div class="fs-5 fw-bold va-tabular">{{ $returns['summary']['requested_count'] }}</div></div></div>
                <div class="col-6 col-md-2"><div class="p-2 border rounded"><div class="small text-muted">Approved</div><div class="fs-5 fw-bold va-tabular">{{ $returns['summary']['approved_count'] }}</div></div></div>
                <div class="col-6 col-md-2"><div class="p-2 border rounded"><div class="small text-muted">Received</div><div class="fs-5 fw-bold va-tabular">{{ $returns['summary']['received_count'] }}</div></div></div>
                <div class="col-6 col-md-2"><div class="p-2 border rounded"><div class="small text-muted">Completed</div><div class="fs-5 fw-bold va-tabular">{{ $returns['summary']['completed_count'] }}</div></div></div>
                <div class="col-6 col-md-2"><div class="p-2 border rounded"><div class="small text-muted">Exchanges (Req / Done)</div><div class="fs-5 fw-bold va-tabular">{{ $returns['summary']['exchange_request_count'] }} / {{ $returns['summary']['completed_exchange_count'] }}</div></div></div>
                <div class="col-6 col-md-2"><div class="p-2 border rounded"><div class="small text-muted">Expired Holds / Review</div><div class="fs-5 fw-bold va-tabular">{{ $returns['summary']['expired_exchange_reservations'] }} / {{ $returns['summary']['pending_commercial_review'] }}</div></div></div>
            </div>
        </div>
    </div>
@endif
