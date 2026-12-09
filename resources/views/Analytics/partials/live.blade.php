@php
    $live = $data;
@endphp

<div class="card mb-4">
    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-3">
            <span class="va-live-dot" data-va-live-dot aria-hidden="true"></span>
            <div>
                <h5 class="mb-0">Live Storefront Pulse</h5>
                <div class="small text-muted" data-va-live-status>
                    Rolling {{ $live['live_window_minutes'] }}-minute active session window · Updated <span data-va-live-timestamp>{{ $live['refreshed_at'] }}</span>
                </div>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-light text-dark">Bot &amp; admin traffic excluded</span>
            <button type="button" id="va-live-manual-refresh" class="btn btn-light btn-sm">
                <i class="bx bx-refresh me-1"></i> Refresh now
            </button>
        </div>
    </div>
</div>

<div class="va-analytics-kpi-grid">
    <div class="va-stat-card">
        <div class="va-stat-top">
            <span class="va-stat-label">Active Visitors ({{ $live['live_window_minutes'] }}m)</span>
            <span class="va-stat-icon is-sage"><i class="bx bx-pulse"></i></span>
        </div>
        <div class="va-stat-value va-tabular" data-va-live-metric="active_visitors">{{ $live['active_visitors'] }}</div>
        <div class="va-stat-meta">Unique non-bot storefront sessions</div>
    </div>

    <div class="va-stat-card">
        <div class="va-stat-top">
            <span class="va-stat-label">Authenticated Customers</span>
            <span class="va-stat-icon"><i class="bx bx-user-check"></i></span>
        </div>
        <div class="va-stat-value va-tabular" data-va-live-metric="active_authenticated_customers">{{ $live['active_authenticated_customers'] }}</div>
        <div class="va-stat-meta">Signed-in customers active in 5m</div>
    </div>

    <div class="va-stat-card">
        <div class="va-stat-top">
            <span class="va-stat-label">Visitors Today (IST)</span>
            <span class="va-stat-icon"><i class="bx bx-group"></i></span>
        </div>
        <div class="va-stat-value va-tabular" data-va-live-metric="visitors_today">{{ $live['visitors_today'] }}</div>
        <div class="va-stat-meta">Unique sessions since 00:00 IST</div>
    </div>

    <div class="va-stat-card">
        <div class="va-stat-top">
            <span class="va-stat-label">Active Shopping Sessions</span>
            <span class="va-stat-icon is-gold"><i class="bx bx-closet"></i></span>
        </div>
        <div class="va-stat-value va-tabular" data-va-live-metric="active_shopping_sessions">{{ $live['active_shopping_sessions'] }}</div>
        <div class="va-stat-meta">Viewed items or updated bag in {{ $live['shopping_window_minutes'] }}m</div>
    </div>

    <div class="va-stat-card">
        <div class="va-stat-top">
            <span class="va-stat-label">Active Carts / Checking Out</span>
            <span class="va-stat-icon"><i class="bx bx-shopping-bag"></i></span>
        </div>
        <div class="va-stat-value va-tabular">
            <span data-va-live-metric="active_carts">{{ $live['active_carts'] }}</span> / <span data-va-live-metric="checking_out">{{ $live['checking_out'] }}</span>
        </div>
        <div class="va-stat-meta">{{ $live['total_open_carts'] }} total non-empty open carts</div>
    </div>

    @if ($caps['financials'])
        <div class="va-stat-card">
            <div class="va-stat-top">
                <span class="va-stat-label">Purchases Today</span>
                <span class="va-stat-icon is-sage"><i class="bx bx-check-circle"></i></span>
            </div>
            <div class="va-stat-value va-tabular" data-va-live-metric="purchases_today">{{ $live['purchases_today'] ?? 0 }}</div>
            <div class="va-stat-meta">Valid non-replacement orders placed today</div>
        </div>
    @endif
</div>

<div class="row g-4">
    <div class="col-12 col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header">
                <h5 class="card-title mb-0">Recently Viewed Pages (Last 60m)</h5>
                <small class="text-muted">Sanitized storefront paths (query tokens stripped)</small>
            </div>
            <div class="card-body p-0">
                @if (empty($live['recent_pages']))
                    <div class="p-4"><x-admin.empty-state icon="bx bx-file" title="No recent page views" description="Live page paths appear as shoppers navigate the storefront." /></div>
                @else
                    <div class="table-responsive">
                        <table class="table mb-0 align-middle">
                            <thead><tr><th>Page path</th><th>Views</th><th>Sessions</th><th>Last activity</th></tr></thead>
                            <tbody>
                                @foreach ($live['recent_pages'] as $page)
                                    <tr>
                                        <td class="fw-medium"><code>{{ $page['path'] }}</code></td>
                                        <td class="va-tabular">{{ $page['views'] }}</td>
                                        <td class="va-tabular">{{ $page['sessions'] }}</td>
                                        <td class="text-muted small">{{ $page['last_seen'] }}</td>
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
            <div class="card-header">
                <h5 class="card-title mb-0">Recently Viewed Products (Last 60m)</h5>
                <small class="text-muted">Product detail views in active sessions</small>
            </div>
            <div class="card-body p-0">
                @if (empty($live['recent_products']))
                    <div class="p-4"><x-admin.empty-state icon="bx bx-closet" title="No recent product views" description="Items viewed by live visitors will appear here." /></div>
                @else
                    <div class="table-responsive">
                        <table class="table mb-0 align-middle">
                            <thead><tr><th>Product</th><th>Views</th><th>Last viewed</th></tr></thead>
                            <tbody>
                                @foreach ($live['recent_products'] as $rp)
                                    <tr>
                                        <td class="fw-medium">{{ $rp['name'] }}</td>
                                        <td class="va-tabular">{{ $rp['views'] }}</td>
                                        <td class="text-muted small">{{ $rp['last_seen'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-8">
        <div class="card h-100 mb-0">
            <div class="card-header">
                <h5 class="card-title mb-0">Recent Anonymous Session Stream</h5>
                <small class="text-muted">Non-identifying interaction events (IP addresses and customer PII excluded)</small>
            </div>
            <div class="card-body p-0">
                @if (empty($live['recent_anonymous_activity']))
                    <div class="p-4"><x-admin.empty-state icon="bx bx-broadcast" title="No recent anonymous events" description="Recent browsing and search actions appear here." /></div>
                @else
                    <div class="table-responsive">
                        <table class="table mb-0 align-middle">
                            <thead><tr><th>Event</th><th>Path</th><th>Device</th><th>Time (IST)</th></tr></thead>
                            <tbody>
                                @foreach ($live['recent_anonymous_activity'] as $ev)
                                    <tr>
                                        <td><x-admin.status-badge :label="$ev['event_name']" tone="neutral" /></td>
                                        <td><code>{{ $ev['page_path'] }}</code></td>
                                        <td>{{ $ev['device'] }}</td>
                                        <td class="text-muted small va-tabular">{{ $ev['time'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-4">
        <div class="card h-100 mb-0">
            <div class="card-header">
                <h5 class="card-title mb-0">Geographical Activity</h5>
                <small class="text-muted">Privacy &amp; infrastructure transparency</small>
            </div>
            <div class="card-body">
                <x-admin.empty-state
                    icon="bx bx-globe"
                    title="Geo-location disabled"
                    :description="$live['geo_note']" />
            </div>
        </div>
    </div>
</div>
