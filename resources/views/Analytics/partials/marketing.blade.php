@php
    $mkt = $data['marketing'];
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="small text-muted">{{ $mkt['attribution_note'] }}</div>
    <a href="{{ route('admin.analytics.export', ['report' => 'marketing'] + $filter->toQueryArray()) }}" class="btn btn-light btn-sm">
        <i class="bx bx-download me-1"></i> Export CSV
    </a>
</div>

<div class="row g-4 mb-4">
    <div class="col-12 col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header"><h5 class="card-title mb-0">Traffic Sources &amp; Channels</h5></div>
            <div class="card-body">
                @if (empty($mkt['traffic_sources']))
                    <x-admin.empty-state icon="bx bx-compass" title="No attributed sessions yet" description="Channels appear once non-bot storefront visits are recorded." />
                @else
                    <div class="d-flex flex-column gap-3">
                        @foreach ($mkt['traffic_sources'] as $src)
                            <div>
                                <div class="d-flex justify-content-between small mb-1">
                                    <span class="fw-medium">{{ $src['source'] }}</span>
                                    <span class="va-tabular"><strong>{{ $src['share'] }}%</strong> ({{ $src['sessions'] }} sessions)</span>
                                </div>
                                <div class="va-progress-track"><div class="va-progress-fill" style="width: {{ $src['share'] }}%"></div></div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header"><h5 class="card-title mb-0">Referring Domains &amp; Landing Pages</h5></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead><tr><th>Top Landing Path</th><th class="text-end">Sessions</th></tr></thead>
                        <tbody>
                            @forelse ($mkt['landing_pages'] as $lp)
                                <tr>
                                    <td><code>{{ $lp['path'] }}</code></td>
                                    <td class="text-end va-tabular fw-semibold">{{ $lp['sessions'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="2" class="text-center text-muted py-4">No landing pages recorded yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-12 col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header"><h5 class="card-title mb-0">Popular Storefront Searches</h5></div>
            <div class="card-body p-0">
                @if (empty($mkt['popular_searches']))
                    <div class="p-4"><x-admin.empty-state icon="bx bx-search" title="No search queries recorded" description="Storefront search terms populate automatically." /></div>
                @else
                    <div class="table-responsive">
                        <table class="table mb-0">
                            <thead><tr><th>Search term</th><th>Searches</th><th class="text-end">Avg Results</th></tr></thead>
                            <tbody>
                                @foreach ($mkt['popular_searches'] as $ps)
                                    <tr>
                                        <td class="fw-medium">{{ $ps['term'] }}</td>
                                        <td class="va-tabular">{{ $ps['searches'] }}</td>
                                        <td class="text-end va-tabular">{{ $ps['avg_results'] }}</td>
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
            <div class="card-header"><h5 class="card-title mb-0">Zero-Result Searches (Catalogue Gaps)</h5></div>
            <div class="card-body p-0">
                @if (empty($mkt['zero_result_searches']))
                    <div class="p-4"><x-admin.empty-state icon="bx bx-check" title="No zero-result search gaps" description="Terms returning 0 products appear here so you can close assortment gaps." /></div>
                @else
                    <div class="table-responsive">
                        <table class="table mb-0">
                            <thead><tr><th>Term</th><th class="text-end">Zero-result hits</th></tr></thead>
                            <tbody>
                                @foreach ($mkt['zero_result_searches'] as $zr)
                                    <tr>
                                        <td class="fw-medium">{{ $zr['term'] }}</td>
                                        <td class="text-end va-tabular text-danger fw-semibold">{{ $zr['zero_hits'] }}</td>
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
            <div class="card-header"><h5 class="card-title mb-0">UTM Campaigns</h5></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead><tr><th>Source</th><th>Medium</th><th>Campaign</th><th class="text-end">Sessions</th></tr></thead>
                        <tbody>
                            @forelse ($mkt['utm_campaigns'] as $u)
                                <tr>
                                    <td>{{ $u['utm_source'] }}</td>
                                    <td>{{ $u['utm_medium'] }}</td>
                                    <td>{{ $u['utm_campaign'] }}</td>
                                    <td class="text-end va-tabular fw-semibold">{{ $u['sessions'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted py-4">No UTM campaign parameters captured yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    @if ($mkt['can_marketing_revenue'])
        <div class="col-12 col-xl-6">
            <div class="card h-100 mb-0">
                <div class="card-header"><h5 class="card-title mb-0">Coupon &amp; Offer Attribution</h5></div>
                <div class="card-body p-0">
                    <div class="p-3 border-bottom small d-flex justify-content-between">
                        <span class="text-muted">Offer-applied items in period</span>
                        <strong class="va-tabular">{{ $mkt['offers']['orders_count'] ?? 0 }} orders · ₹{{ number_format((float) ($mkt['offers']['attributed_item_value'] ?? 0), 2) }}</strong>
                    </div>
                    <div class="table-responsive">
                        <table class="table mb-0">
                            <thead><tr><th>Coupon code</th><th>Uses</th><th>Discount</th><th class="text-end">Order Value</th></tr></thead>
                            <tbody>
                                @forelse ($mkt['coupons'] as $cp)
                                    <tr>
                                        <td><code>{{ $cp['code'] }}</code></td>
                                        <td class="va-tabular">{{ $cp['uses'] }}</td>
                                        <td class="va-tabular">₹{{ number_format((float) $cp['total_discount'], 2) }}</td>
                                        <td class="text-end va-tabular fw-semibold">₹{{ number_format((float) $cp['attributed_order_value'], 2) }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-center text-muted py-4">No coupon usages recorded in this period.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
