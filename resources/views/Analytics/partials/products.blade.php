@php
    $prod = $data['products'];
    $returns = $data['returns'] ?? null;
    $canFin = $prod['can_financials'] ?? false;
    $maxSizeUnits = collect($prod['best_sizes'])->max('units_sold') ?: 1;
    $maxColourUnits = collect($prod['best_colours'])->max('units_sold') ?: 1;
@endphp

<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="small text-muted">Historical size, colour, and SKU metrics preserve immutable order-item snapshots; legacy rows without snapshots are grouped separately.</div>
    <a href="{{ route('admin.analytics.export', ['report' => 'products'] + $filter->toQueryArray()) }}" class="btn btn-light btn-sm">
        <i class="bx bx-download me-1"></i> Export CSV
    </a>
</div>

<div class="row g-4 mb-4">
    <div class="col-12 col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header"><h5 class="card-title mb-0">Best-Selling Products {{ $canFin ? '(Qty & Net Revenue)' : '(Units Sold)' }}</h5></div>
            <div class="card-body p-0">
                @if (empty($prod['best_selling_qty']))
                    <div class="p-4"><x-admin.empty-state icon="bx bx-closet" title="No product sales in period" description="Paid and confirmed styles will rank here." /></div>
                @else
                    <div class="table-responsive">
                        <table class="table mb-0 align-middle">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th>Sold</th>
                                    <th>Conv.</th>
                                    @if ($canFin)
                                        <th class="text-end">Revenue</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($prod['best_selling_qty'] as $p)
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                @if (!empty($p['thumbnail_url']))
                                                    <img src="{{ $p['thumbnail_url'] }}" alt="" class="va-thumb" width="36" height="44">
                                                @endif
                                                <div>
                                                    <div class="fw-semibold">{{ $p['name'] }}</div>
                                                    <div class="small text-muted">{{ $p['category'] }} · {{ $p['brand'] }}</div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="va-tabular fw-semibold">{{ $p['units_sold'] }}</td>
                                        <td class="va-tabular text-muted">{{ $p['conversion_rate'] !== null ? $p['conversion_rate'] . '%' : '—' }}</td>
                                        @if ($canFin)
                                            <td class="text-end va-tabular fw-semibold">₹{{ number_format((float) ($p['revenue'] ?? 0), 2) }}</td>
                                        @endif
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
            <div class="card-header"><h5 class="card-title mb-0">Engagement: Most Viewed &amp; High Views / Low Sales</h5></div>
            <div class="card-body p-0">
                @if (empty($prod['most_viewed']))
                    <div class="p-4"><x-admin.empty-state icon="bx bx-show" title="No product view events recorded" description="Product views populate as shoppers browse the storefront." /></div>
                @else
                    <div class="table-responsive">
                        <table class="table mb-0 align-middle">
                            <thead><tr><th>Product</th><th>Views</th><th>Cart Adds</th><th>Units Sold</th><th>Conv. %</th></tr></thead>
                            <tbody>
                                @foreach ($prod['most_viewed'] as $mv)
                                    <tr>
                                        <td class="fw-medium">{{ $mv['name'] }}</td>
                                        <td class="va-tabular">{{ $mv['views'] }}</td>
                                        <td class="va-tabular">{{ $mv['cart_adds'] }}</td>
                                        <td class="va-tabular">{{ $mv['units_sold'] }}</td>
                                        <td>
                                            <x-admin.status-badge
                                                :label="$mv['conversion_rate'] !== null ? $mv['conversion_rate'] . '%' : '0%'"
                                                :tone="($mv['conversion_rate'] ?? 0) >= 5 ? 'sage' : 'gold'" />
                                        </td>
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

{{-- Fashion-Specific Performance: Sizes, Colours & Snapshotted Variants --}}
<div class="row g-4 mb-4">
    <div class="col-12 col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header"><h5 class="card-title mb-0">Best-Selling Sizes</h5></div>
            <div class="card-body">
                @if (empty($prod['best_sizes']))
                    <x-admin.empty-state icon="bx bx-ruler" title="No size sales data" description="Purchased size snapshots appear here." />
                @else
                    <div class="va-chart-box mb-3" style="height: 200px;">
                        <canvas id="vaProductSizesChart" aria-label="Best-selling garment sizes"></canvas>
                    </div>
                    @php
                        $sizeChartSpec = [
                            'type' => 'bar',
                            'horizontal' => true,
                            'legend' => false,
                            'labels' => array_column($prod['best_sizes'], 'size'),
                            'datasets' => [[
                                'label' => 'Units sold',
                                'data' => array_column($prod['best_sizes'], 'units_sold'),
                                'backgroundColor' => '#800b45',
                                'borderRadius' => 6,
                            ]],
                        ];
                    @endphp
                    <script type="application/json" data-va-chart="vaProductSizesChart">@json($sizeChartSpec)</script>
                @endif
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header"><h5 class="card-title mb-0">Best-Selling Colours</h5></div>
            <div class="card-body">
                @if (empty($prod['best_colours']))
                    <x-admin.empty-state icon="bx bx-palette" title="No colour sales data" description="Purchased colour snapshots appear here." />
                @else
                    <div class="d-flex flex-column gap-3">
                        @foreach ($prod['best_colours'] as $col)
                            @php $cPct = round(($col['units_sold'] / $maxColourUnits) * 100); @endphp
                            <div>
                                <div class="d-flex justify-content-between align-items-center small mb-1">
                                    <span class="d-inline-flex align-items-center gap-2 fw-medium">
                                        <span class="va-swatch-dot" style="background-color: {{ $col['hex'] }}"></span>
                                        {{ $col['colour'] }}
                                    </span>
                                    <span class="va-tabular fw-semibold">{{ $col['units_sold'] }} units</span>
                                </div>
                                <div class="va-progress-track">
                                    <div class="va-progress-fill" style="width: {{ $cPct }}%; background-color: {{ $col['hex'] === '#ffffff' || strtolower($col['hex']) === '#fff' ? '#b59a68' : $col['hex'] }};"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header"><h5 class="card-title mb-0">Best-Selling Variants / SKUs (Snapshot-Backed)</h5></div>
    <div class="card-body p-0">
        @if (empty($prod['best_variants']))
            <div class="p-4"><x-admin.empty-state icon="bx bx-barcode" title="No variant sales yet" description="Individual SKU sales appear here." /></div>
        @else
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th>SKU</th><th>Product</th><th>Colour</th><th>Size</th><th>Units Sold</th>@if($canFin)<th class="text-end">Revenue</th>@endif</tr></thead>
                    <tbody>
                        @foreach ($prod['best_variants'] as $v)
                            <tr>
                                <td><code>{{ $v['sku'] }}</code></td>
                                <td class="fw-medium">{{ $v['product_name'] }}</td>
                                <td>{{ $v['colour'] }}</td>
                                <td>{{ $v['size'] }}</td>
                                <td class="va-tabular fw-semibold">{{ $v['units_sold'] }}</td>
                                @if ($canFin)
                                    <td class="text-end va-tabular">₹{{ number_format((float) ($v['revenue'] ?? 0), 2) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

@if ($caps['returns'] && $returns)
    <div class="row g-4">
        <div class="col-12 col-xl-6">
            <div class="card h-100 mb-0">
                <div class="card-header"><h5 class="card-title mb-0">Return Reasons &amp; Disposition Quality</h5></div>
                <div class="card-body">
                    <div class="d-flex justify-content-between small py-1 border-bottom">
                        <span class="text-muted">Sellable vs Damaged vs Rejected qty</span>
                        <strong class="va-tabular">{{ $returns['summary']['sellable_returned_qty'] }} / {{ $returns['summary']['damaged_returned_qty'] }} / {{ $returns['summary']['rejected_returned_qty'] }}</strong>
                    </div>
                    <div class="mt-3 d-flex flex-column gap-2">
                        @forelse ($returns['reasons'] as $r)
                            <div class="d-flex justify-content-between small">
                                <span>{{ $r['reason'] }}</span>
                                <strong class="va-tabular">{{ $r['count'] }}</strong>
                            </div>
                        @empty
                            <p class="text-muted small mb-0">No return requests in selected period.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-6">
            <div class="card h-100 mb-0">
                <div class="card-header"><h5 class="card-title mb-0">Products &amp; Sizes with Highest Returns</h5></div>
                <div class="card-body p-0">
                    @if (empty($returns['by_product']))
                        <div class="p-4"><x-admin.empty-state icon="bx bx-revision" title="No returned items" description="Returned product and size distributions appear here." /></div>
                    @else
                        <div class="table-responsive">
                            <table class="table mb-0 align-middle">
                                <thead><tr><th>Product</th><th>Returned Qty</th><th>Sellable</th><th>Damaged</th></tr></thead>
                                <tbody>
                                    @foreach ($returns['by_product'] as $rp)
                                        <tr>
                                            <td class="fw-medium">{{ $rp['name'] }}</td>
                                            <td class="va-tabular fw-semibold">{{ $rp['returned_qty'] }}</td>
                                            <td class="va-tabular text-success">{{ $rp['sellable_qty'] }}</td>
                                            <td class="va-tabular text-danger">{{ $rp['damaged_qty'] }}</td>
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
@endif

@php $rev = $data['reviews'] ?? null; @endphp
@if ($rev)
    <div class="row g-4 mt-1">
        <div class="col-12 col-xl-6">
            <div class="card h-100 mb-0">
                <div class="card-header"><h5 class="card-title mb-0">Published Reviews &amp; Fit Sentiment</h5></div>
                <div class="card-body">
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <div class="small text-muted">Published Reviews</div>
                            <div class="fs-5 fw-semibold va-tabular">{{ number_format($rev['total_published']) }}</div>
                        </div>
                        <div class="col-6">
                            <div class="small text-muted">Average Rating</div>
                            <div class="fs-5 fw-semibold va-tabular">{{ $rev['average_rating'] !== null ? number_format($rev['average_rating'], 1) . ' / 5' : 'Unavailable' }}</div>
                        </div>
                    </div>
                    <div class="small fw-semibold text-muted mb-2">Rating Distribution</div>
                    <div class="d-flex flex-column gap-1 mb-3">
                        @foreach ($rev['rating_distribution'] as $star => $dist)
                            <div class="d-flex justify-content-between small">
                                <span>{{ $star }} Star{{ (int) $star > 1 ? 's' : '' }}</span>
                                <span class="va-tabular">{{ $dist['count'] }} ({{ $dist['share'] }}%)</span>
                            </div>
                        @endforeach
                    </div>
                    <div class="small fw-semibold text-muted mb-2">Fit Feedback Breakdown</div>
                    <div class="d-flex justify-content-between small border-top pt-2">
                        <span>Runs small: <strong class="va-tabular">{{ $rev['fit_distribution']['runs_small'] }}</strong></span>
                        <span>True to size: <strong class="va-tabular">{{ $rev['fit_distribution']['true_to_size'] }}</strong></span>
                        <span>Runs large: <strong class="va-tabular">{{ $rev['fit_distribution']['runs_large'] }}</strong></span>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-xl-6">
            <div class="card h-100 mb-0">
                <div class="card-header"><h5 class="card-title mb-0">Most Reviewed &amp; Low-Rated Styles</h5></div>
                <div class="card-body p-0">
                    @if (empty($rev['most_reviewed']) && empty($rev['low_rated']))
                        <div class="p-4"><x-admin.empty-state icon="bx bx-star" title="No published product reviews" description="Published verified-purchase ratings and low-rated alerts appear here." /></div>
                    @else
                        <div class="table-responsive">
                            <table class="table mb-0 align-middle">
                                <thead><tr><th>Product</th><th>Published</th><th>Avg Rating</th><th>Flag</th></tr></thead>
                                <tbody>
                                    @foreach ($rev['low_rated'] as $lr)
                                        <tr>
                                            <td class="fw-medium">{{ $lr['name'] }}</td>
                                            <td class="va-tabular">{{ $lr['review_count'] }}</td>
                                            <td class="va-tabular text-danger fw-semibold">{{ number_format($lr['average_rating'], 1) }} ★</td>
                                            <td><span class="badge bg-danger-subtle text-danger">Low Rating</span></td>
                                        </tr>
                                    @endforeach
                                    @foreach ($rev['most_reviewed'] as $mr)
                                        @continue(collect($rev['low_rated'])->contains('product_id', $mr['product_id']))
                                        <tr>
                                            <td class="fw-medium">{{ $mr['name'] }}</td>
                                            <td class="va-tabular">{{ $mr['review_count'] }}</td>
                                            <td class="va-tabular fw-semibold">{{ number_format($mr['average_rating'], 1) }} ★</td>
                                            <td><span class="badge bg-light text-dark">Top Reviewed</span></td>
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
@endif
