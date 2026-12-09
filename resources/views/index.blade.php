@extends('layouts.app')
@section('title', 'Dashboard | Vanthara')
@section('page_title', 'Dashboard')
@section('topbar_kicker', 'Commerce Overview')

@section('content')
    @php
        $hour = (int) now()->format('G');
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
        $todayLabel = now()->format('l, j F Y');
    @endphp

    <div class="main-content">
        <div class="page-content">
            <div class="container-fluid">

                <x-admin.page-header
                    :eyebrow="'Commerce Overview · ' . $todayLabel"
                    :title="$greeting . ', ' . auth()->user()->name . '.'"
                    subtitle="Monitor inventory health, collections, orders, and post-purchase operations."
                    :editorial="true">
                    <x-slot:actions>
                        @can('manage-orders')
                            <a href="{{ route('orders.index') }}" class="btn btn-light">
                                <i class="bx bx-shopping-bag me-1" aria-hidden="true"></i> View orders
                            </a>
                        @endcan
                        @can('manage-catalogue')
                            <a href="{{ route('products.create') }}" class="btn btn-primary">
                                <i class="bx bx-plus me-1" aria-hidden="true"></i> Add product
                            </a>
                        @endcan
                    </x-slot:actions>
                </x-admin.page-header>

                {{-- Restrained Editorial Fashion Collection Banner --}}
                <section class="va-dash-banner" aria-label="Vanthara collection workspace overview">
                    <div class="va-dash-banner-copy">
                        <div class="va-dash-banner-eyebrow">Vanthara Collection Studio</div>
                        <h3>Curate silhouettes, variants, and seasonal stock in one workspace.</h3>
                        <p>
                            Review garment specifications, colour swatches, and variant-level inventory with accurate INR pricing and ledger safeguards.
                        </p>
                        <div class="d-flex flex-wrap gap-2">
                            @can('manage-catalogue')
                                <a href="{{ route('products.index') }}" class="btn btn-primary btn-sm">
                                    Manage collection
                                </a>
                                <a href="{{ route('clothing-masters.index', 'colours') }}" class="btn btn-light btn-sm">
                                    Clothing masters
                                </a>
                            @endcan
                            @can('manage-inventory')
                                <a href="{{ route('stocks.index') }}" class="btn btn-light btn-sm">
                                    Inventory ledger
                                </a>
                            @endcan
                        </div>
                    </div>
                    <div class="va-dash-banner-visual">
                        <div>
                            <div class="va-dash-collection-kicker">Atelier Snapshot</div>
                            <p class="va-dash-collection-quote">Crafted essentials, transparent stock.</p>
                        </div>
                        <div class="va-dash-collection-meta">
                            @if ($canCatalogue)
                                <span><strong>{{ $active_products }}</strong> active styles</span>
                                <span><strong>{{ $active_variants }}</strong> active variants</span>
                            @endif
                            @if ($canInventory)
                                <span><strong>{{ $available_stock }}</strong> sellable units</span>
                            @endif
                            @if (! $canCatalogue && ! $canInventory && $canOrders)
                                <span><strong>{{ $pending_orders }}</strong> open orders</span>
                            @endif
                        </div>
                    </div>
                </section>

                {{-- Authorized Real-Data KPI Row --}}
                <div class="va-kpi-grid mb-4">
                    @if ($canOrders)
                        <div>
                            <x-admin.stat-card
                                label="Net Sales"
                                :value="$net_sales_display ?? '₹0.00'"
                                :meta="$net_sales_note"
                                icon="bx bx-rupee"
                                tone="sage" />
                        </div>
                        <div>
                            <x-admin.stat-card
                                label="Orders"
                                :value="number_format($total_orders)"
                                :meta="$pending_orders . ' pending · ' . $delivered_orders . ' delivered'"
                                icon="bx bx-shopping-bag"
                                tone="burgundy" />
                        </div>
                    @endif

                    @if ($canCatalogue)
                        <div>
                            <x-admin.stat-card
                                label="Active Products"
                                :value="number_format($active_products)"
                                :meta="$total_products . ' total · ' . $active_variants . ' active variants'"
                                icon="bx bx-closet"
                                tone="burgundy" />
                        </div>
                    @endif

                    @if ($canInventory)
                        <div>
                            <x-admin.stat-card
                                label="Available Stock"
                                :value="number_format($available_stock)"
                                :meta="$low_stock_variants_count . ' low stock · ' . $out_of_stock_variants_count . ' out of stock'"
                                icon="bx bx-archive"
                                :tone="$low_stock_variants_count > 0 ? 'gold' : 'sage'" />
                        </div>
                    @endif

                    @if ($canReturns)
                        <div>
                            <x-admin.stat-card
                                label="Returns & Exchanges"
                                :value="number_format($total_return)"
                                :meta="$open_returns . ' open · ' . $exchange_returns . ' exchanges'"
                                icon="bx bx-revision"
                                :tone="$open_returns > 0 ? 'gold' : 'sage'" />
                        </div>
                    @endif

                    @if ($canCustomers && ! ($canOrders && $canCatalogue && $canInventory && $canReturns))
                        <div>
                            <x-admin.stat-card
                                label="Customers"
                                :value="number_format($total_customers)"
                                meta="Registered customer accounts"
                                icon="bx bx-group"
                                tone="burgundy" />
                        </div>
                    @endif
                </div>

                <div class="row g-4">
                    {{-- Recent Fashion Collection Overview --}}
                    @if ($canCatalogue)
                        <div class="col-12 {{ $canInventory ? 'col-xl-8' : '' }}">
                            <div class="card h-100 mb-0">
                                <div class="card-header d-flex align-items-center justify-content-between">
                                    <div>
                                        <h5 class="card-title mb-0">Product Collection</h5>
                                        <small class="text-muted">Recently updated styles in catalogue</small>
                                    </div>
                                    <a href="{{ route('products.index') }}" class="btn btn-light btn-sm">View all</a>
                                </div>
                                <div class="card-body">
                                    @if ($recent_products->isEmpty())
                                        <x-admin.empty-state
                                            icon="bx bx-closet"
                                            title="No products in catalogue"
                                            description="Add your first clothing style with colours, sizes, and variant stock."
                                            :actionUrl="route('products.create')"
                                            actionLabel="Add product" />
                                    @else
                                        <div class="va-collection-grid">
                                            @foreach ($recent_products as $prod)
                                                @php
                                                    $activeVars = $prod->variants->where('status', true);
                                                    $prodStock = $prod->variant_inventory ? $activeVars->sum('stock') : (int) $prod->stock;
                                                    $displayPrice = $prod->special_price > 0 ? $prod->special_price : ($prod->retail > 0 ? $prod->retail : $prod->mrp);
                                                @endphp
                                                <a href="{{ route('products.edit', $prod->product_id) }}" class="va-collection-tile">
                                                    <div class="va-collection-media">
                                                        @if ($prod->primaryImage)
                                                            <img src="{{ $prod->primaryImage->image_url }}" alt="{{ $prod->product_name }}">
                                                        @else
                                                            <div class="va-collection-media-empty">
                                                                <i class="bx bx-image" aria-hidden="true"></i>
                                                            </div>
                                                        @endif
                                                    </div>
                                                    <div class="va-collection-body">
                                                        <div class="va-collection-name">{{ $prod->product_name }}</div>
                                                        <div class="va-collection-meta">
                                                            <span class="va-tabular fw-semibold text-dark">₹{{ number_format((float) $displayPrice, 2) }}</span>
                                                            <span>{{ $prodStock }} in stock</span>
                                                        </div>
                                                    </div>
                                                </a>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endif

                    {{-- Low-Stock Variant Watchlist & Order Status Breakdown --}}
                    @if ($canInventory || $canOrders)
                        <div class="col-12 {{ $canCatalogue ? 'col-xl-4' : '' }} d-flex flex-column gap-4">
                            @if ($canInventory)
                                <div class="card mb-0">
                                    <div class="card-header d-flex align-items-center justify-content-between">
                                        <div>
                                            <h5 class="card-title mb-0">Low-Stock Variants</h5>
                                            <small class="text-muted">At or below minimum threshold</small>
                                        </div>
                                        <a href="{{ route('stocks.index') }}" class="btn btn-light btn-sm">Inventory</a>
                                    </div>
                                    <div class="card-body">
                                        @if ($low_stock_variants->isEmpty())
                                            <x-admin.empty-state
                                                icon="bx bx-check-circle"
                                                title="All variant stock healthy"
                                                description="No active variants are currently at or below their minimum stock threshold." />
                                        @else
                                            <div class="d-flex flex-column gap-2">
                                                @foreach ($low_stock_variants as $variant)
                                                    <a href="{{ route('stocks.show', $variant->product_id) }}"
                                                       class="d-flex align-items-center justify-content-between gap-2 p-2 rounded border text-decoration-none text-reset">
                                                        <div class="d-flex align-items-center gap-2 min-w-0">
                                                            @if ($variant->product?->primaryImage)
                                                                <img src="{{ $variant->product->primaryImage->image_url }}"
                                                                     alt=""
                                                                     width="36"
                                                                     height="44"
                                                                     class="rounded object-fit-cover flex-shrink-0">
                                                            @endif
                                                            <div class="min-w-0">
                                                                <div class="fw-semibold text-truncate" style="font-size: 13px;">
                                                                    {{ $variant->product?->product_name ?? 'Product #' . $variant->product_id }}
                                                                </div>
                                                                <div class="text-muted text-truncate" style="font-size: 11.5px;">
                                                                    {{ $variant->sku }}
                                                                    @if ($variant->colour || $variant->size)
                                                                        · {{ trim(($variant->colour?->name ?? '') . ' / ' . ($variant->size?->size_name ?? ''), ' /') }}
                                                                    @endif
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <x-admin.status-badge
                                                            :label="$variant->stock . ' left'"
                                                            :tone="(int) $variant->stock <= 0 ? 'danger' : 'gold'" />
                                                    </a>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endif

                            @if ($canOrders)
                                <div class="card mb-0">
                                    <div class="card-header d-flex align-items-center justify-content-between">
                                        <div>
                                            <h5 class="card-title mb-0">Order Pipeline</h5>
                                            <small class="text-muted">Current order status distribution</small>
                                        </div>
                                        <a href="{{ route('orders.index') }}" class="btn btn-light btn-sm">Orders</a>
                                    </div>
                                    <div class="card-body">
                                        @if (empty($order_status_counts))
                                            <p class="text-muted small mb-0">No orders recorded yet.</p>
                                        @else
                                            <div class="d-flex flex-column gap-2">
                                                @foreach ($order_status_counts as $statusKey => $statusCount)
                                                    @php
                                                        $tone = match ($statusKey) {
                                                            'delivered' => 'sage',
                                                            'rejected', 'cancelled' => 'danger',
                                                            'ordered', 'confirmed', 'processing' => 'gold',
                                                            default => 'info',
                                                        };
                                                    @endphp
                                                    <div class="d-flex align-items-center justify-content-between py-1 border-bottom">
                                                        <span class="text-capitalize fw-medium">{{ str_replace('_', ' ', $statusKey) }}</span>
                                                        <x-admin.status-badge :label="number_format($statusCount)" :tone="$tone" />
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endif

                    {{-- Recent Orders Table (Authorized Only) --}}
                    @if ($canOrders)
                        <div class="col-12">
                            <div class="card mb-0">
                                <div class="card-header d-flex align-items-center justify-content-between">
                                    <div>
                                        <h5 class="card-title mb-0">Recent Orders</h5>
                                        <small class="text-muted">Latest customer purchases &amp; fulfillment status</small>
                                    </div>
                                    <a href="{{ route('orders.index') }}" class="btn btn-light btn-sm">All orders</a>
                                </div>
                                <div class="card-body p-0">
                                    @if ($last_five_orders->isEmpty())
                                        <x-admin.empty-state
                                            icon="bx bx-shopping-bag"
                                            title="No orders yet"
                                            description="New customer orders will appear here with payment, snapshot, and delivery status." />
                                    @else
                                        <div class="table-responsive">
                                            <table class="table align-middle mb-0">
                                                <thead>
                                                    <tr>
                                                        <th>Order</th>
                                                        <th>Type</th>
                                                        <th>Date</th>
                                                        <th>Customer</th>
                                                        <th>Items</th>
                                                        <th>Total</th>
                                                        <th>Payment</th>
                                                        <th>Status</th>
                                                        <th class="text-end">Action</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach ($last_five_orders as $order)
                                                        @php
                                                            $payTone = $order->payment_status === 'paid' ? 'sage' : ($order->payment_status === 'refunded' ? 'danger' : 'gold');
                                                            $ordTone = match ($order->status) {
                                                                'delivered' => 'sage',
                                                                'rejected', 'cancelled' => 'danger',
                                                                'despatched', 'ontransist' => 'info',
                                                                default => 'gold',
                                                            };
                                                            $firstItem = $order->items->first();
                                                        @endphp
                                                        <tr>
                                                            <td class="fw-semibold va-tabular">#VAN{{ str_pad($order->order_id, 7, '0', STR_PAD_LEFT) }}</td>
                                                            <td>
                                                                @if ($order->reference_order_id)
                                                                    <x-admin.status-badge :label="'Exchange #VAN' . str_pad($order->reference_order_id, 7, '0', STR_PAD_LEFT)" tone="burgundy" />
                                                                @else
                                                                    <x-admin.status-badge label="New order" tone="sage" />
                                                                @endif
                                                            </td>
                                                            <td class="text-muted">{{ $order->created_at?->format('d M Y') }}</td>
                                                            <td>
                                                                <div class="fw-medium">{{ trim(($order->customer?->first_name ?? '') . ' ' . ($order->customer?->last_name ?? '')) ?: 'Customer' }}</div>
                                                                <small class="text-muted">{{ $order->customer?->phone ?? '' }}</small>
                                                            </td>
                                                            <td>
                                                                <div class="d-flex align-items-center gap-2">
                                                                    @if ($firstItem?->product?->primaryImage)
                                                                        <img src="{{ $firstItem->product->primaryImage->image_url }}" alt="" width="30" height="38" class="rounded object-fit-cover">
                                                                    @endif
                                                                    <span class="text-muted small">{{ $order->items->count() }} {{ \Illuminate\Support\Str::plural('item', $order->items->count()) }}</span>
                                                                </div>
                                                            </td>
                                                            <td class="fw-semibold va-tabular">₹{{ number_format((float) $order->total_amount, 2) }}</td>
                                                            <td><x-admin.status-badge :label="ucwords((string) ($order->payment_status ?? 'unpaid'))" :tone="$payTone" /></td>
                                                            <td><x-admin.status-badge :label="ucwords((string) ($order->status ?? 'ordered'))" :tone="$ordTone" /></td>
                                                            <td class="text-end">
                                                                <a href="{{ route('order.show', encrypt($order->order_id)) }}" class="btn btn-light btn-sm">
                                                                    Order details
                                                                </a>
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
                    @endif

                    {{-- Recent Returns & Quick Actions for Return-Only / Scoped Staff --}}
                    @if ($canReturns && $recent_returns->isNotEmpty())
                        <div class="col-12">
                            <div class="card mb-0">
                                <div class="card-header d-flex align-items-center justify-content-between">
                                    <div>
                                        <h5 class="card-title mb-0">Recent Returns &amp; Exchanges</h5>
                                        <small class="text-muted">Latest return requests requiring receipt or inspection</small>
                                    </div>
                                    <a href="{{ route('sales-return.index') }}" class="btn btn-light btn-sm">All returns</a>
                                </div>
                                <div class="card-body p-0">
                                    <div class="table-responsive">
                                        <table class="table align-middle mb-0">
                                            <thead>
                                                <tr>
                                                    <th>Return</th>
                                                    <th>Order</th>
                                                    <th>Customer</th>
                                                    <th>Type</th>
                                                    <th>Status</th>
                                                    <th class="text-end">Action</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($recent_returns as $ret)
                                                    <tr>
                                                        <td class="fw-semibold va-tabular">#RET-{{ str_pad($ret->return_id, 5, '0', STR_PAD_LEFT) }}</td>
                                                        <td class="text-muted va-tabular">#VAN{{ str_pad($ret->order_id, 7, '0', STR_PAD_LEFT) }}</td>
                                                        <td>{{ trim(($ret->customer?->first_name ?? '') . ' ' . ($ret->customer?->last_name ?? '')) ?: 'Customer' }}</td>
                                                        <td>
                                                            <x-admin.status-badge
                                                                :label="$ret->is_variant_exchange ? 'Variant Exchange' : ucwords($ret->return_type ?? 'Refund')"
                                                                :tone="$ret->is_variant_exchange ? 'burgundy' : 'neutral'" />
                                                        </td>
                                                        <td>
                                                            <x-admin.status-badge
                                                                :label="\Illuminate\Support\Str::headline($ret->status ?? 'requested')"
                                                                :tone="in_array($ret->status, ['refunded', 'replaced', 'accepted'], true) ? 'sage' : (in_array($ret->status, ['rejected', 'cancelled'], true) ? 'danger' : 'gold')" />
                                                        </td>
                                                        <td class="text-end">
                                                            <a href="{{ route('sales-return.show', encrypt($ret->return_id)) }}" class="btn btn-light btn-sm">
                                                                Inspect
                                                            </a>
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endif

                    @if (! $canOrders && ! $canReturns && ! $canCatalogue && ! $canInventory && ! $canCustomers)
                        <div class="col-12">
                            <div class="card">
                                <div class="card-body">
                                    <x-admin.empty-state
                                        icon="bx bx-lock-open-alt"
                                        title="Limited workspace access"
                                        description="Your account currently has dashboard overview access only. Operational metrics appear once module permissions are assigned." />
                                </div>
                            </div>
                        </div>
                    @endif
                </div>

            </div>
        </div>
        <x-footer />
    </div>
@endsection
