@php
    $cust = $data['customers'];
    $sum = $cust['summary'];
@endphp

<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="small text-muted">Aggregated customer cohorts only; personal contact identifiers are intentionally omitted from BI reporting.</div>
    <a href="{{ route('admin.analytics.export', ['report' => 'customers'] + $filter->toQueryArray()) }}" class="btn btn-light btn-sm">
        <i class="bx bx-download me-1"></i> Export CSV
    </a>
</div>

<div class="va-analytics-kpi-grid">
    <div class="va-stat-card">
        <div class="va-stat-top">
            <span class="va-stat-label">New Registered Customers</span>
            <span class="va-stat-icon"><i class="bx bx-user-plus"></i></span>
        </div>
        <div class="va-stat-value va-tabular">{{ number_format($sum['new_registered']) }}</div>
        <div class="va-stat-meta">{{ number_format($sum['total_registered']) }} total accounts registered</div>
        @if ($filter->compare && $sum['new_registered_delta'] !== null)
            <div class="va-kpi-delta {{ $sum['new_registered_delta'] >= 0 ? 'is-up' : 'is-down' }}">
                {{ $sum['new_registered_delta'] >= 0 ? '+' : '' }}{{ $sum['new_registered_delta'] }}% vs previous period
            </div>
        @endif
    </div>

    <div class="va-stat-card">
        <div class="va-stat-top">
            <span class="va-stat-label">Active Purchasing Customers</span>
            <span class="va-stat-icon is-sage"><i class="bx bx-shopping-bag"></i></span>
        </div>
        <div class="va-stat-value va-tabular">{{ number_format($sum['active_purchasers']) }}</div>
        <div class="va-stat-meta">{{ $sum['first_time_purchasers'] }} first-time · {{ $sum['returning_purchasers'] }} returning</div>
    </div>

    <div class="va-stat-card">
        <div class="va-stat-top">
            <span class="va-stat-label">Repeat Purchase Rate</span>
            <span class="va-stat-icon is-gold"><i class="bx bx-repeat"></i></span>
        </div>
        <div class="va-stat-value va-tabular">{{ $sum['repeat_purchase_rate'] }}%</div>
        <div class="va-stat-meta">{{ $sum['orders_per_customer'] }} orders per active purchaser</div>
    </div>

    <div class="va-stat-card">
        <div class="va-stat-top">
            <span class="va-stat-label">Avg Customer Lifetime Value</span>
            <span class="va-stat-icon"><i class="bx bx-wallet"></i></span>
        </div>
        <div class="va-stat-value va-tabular">
            {{ $sum['clv_available'] ? '₹' . number_format((float) $sum['average_clv'], 2) : 'Unavailable' }}
        </div>
        <div class="va-stat-meta">{{ $sum['clv_note'] }}</div>
    </div>
</div>

<div class="row g-4">
    <div class="col-12 col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header"><h5 class="card-title mb-0">Customer Registration Trend ({{ ucfirst($filter->granularity) }})</h5></div>
            <div class="card-body">
                @if (empty($cust['registration_trend']))
                    <x-admin.empty-state icon="bx bx-user" title="No registrations in period" description="New customer sign-ups will trend here." />
                @else
                    <div class="va-chart-box">
                        <canvas id="vaCustomerRegChart" aria-label="Customer registration trend"></canvas>
                    </div>
                    @php
                        $regSpec = [
                            'type' => 'line',
                            'legend' => false,
                            'labels' => array_column($cust['registration_trend'], 'label'),
                            'datasets' => [[
                                'label' => 'New registrations',
                                'data' => array_column($cust['registration_trend'], 'registrations'),
                                'borderColor' => '#800b45',
                                'borderWidth' => 2.5,
                                'tension' => 0.35,
                                'fill' => true,
                                'fillGradient' => true,
                            ]],
                        ];
                    @endphp
                    <script type="application/json" data-va-chart="vaCustomerRegChart">@json($regSpec)</script>
                @endif
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-6">
        <div class="card h-100 mb-0">
            <div class="card-header d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="card-title mb-0">Customer Segments &amp; AOV</h5>
                    <small class="text-muted">First-time vs repeat vs loyal purchasing tiers</small>
                </div>
                <a href="{{ route('customers.index') }}" class="btn btn-light btn-sm">Manage customers</a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table mb-0 align-middle">
                        <thead><tr><th>Segment</th><th>Customers</th><th>Orders</th><th class="text-end">Segment AOV</th></tr></thead>
                        <tbody>
                            @foreach ($cust['segments'] as $seg)
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $seg['segment'] }}</div>
                                        <div class="small text-muted">{{ $seg['definition'] }}</div>
                                    </td>
                                    <td class="va-tabular fw-semibold">{{ $seg['customers'] }}</td>
                                    <td class="va-tabular">{{ $seg['orders'] }}</td>
                                    <td class="text-end va-tabular fw-semibold">₹{{ number_format((float) $seg['aov'], 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
