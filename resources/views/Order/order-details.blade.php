@extends('layouts.app')
@push('styles')
    {{-- image view lib --}}
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/viewerjs/1.11.3/viewer.min.css" />

    <style>
        .viewer-backdrop { background-color: rgba(24, 15, 24, 0.72) !important; }
        .grid-container, .grid-container * { box-sizing: border-box; }
        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: var(--va-sage);
            color: #fff;
            padding: 6px 14px;
            border-radius: 999px;
            font-weight: 600;
            font-size: 12.5px;
        }
        .grid-container {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }
        .grid-container > .card {
            background: var(--va-surface);
            border: 1px solid var(--va-border);
            border-radius: var(--va-radius-lg);
            padding: 22px;
            box-shadow: var(--va-shadow-sm);
            margin-bottom: 0;
        }
        .grid-container .card-header {
            display: flex;
            align-items: center;
            margin-bottom: 16px;
            padding: 0 0 14px 0;
            border-bottom: 1px solid var(--va-border);
        }
        .card-icon {
            width: 40px;
            height: 40px;
            background: var(--va-rose);
            color: var(--va-burgundy);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 12px;
            font-size: 19px;
            flex-shrink: 0;
        }
        .card-title { font-size: 16px; font-weight: 600; color: var(--va-ink); margin: 0; }
        .info-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px solid var(--va-border);
        }
        .info-row:last-child { border-bottom: none; }
        .full-width { grid-column: 1 / -1; }
        .items-container { display: grid; gap: 14px; }
        .item-card {
            background: var(--va-ivory-soft);
            border: 1px solid var(--va-border);
            border-radius: var(--va-radius-md);
            padding: 18px;
        }
        .item-header { font-size: 15px; font-weight: 600; color: var(--va-ink); margin-bottom: 10px; }
        .item-details { display: grid; grid-template-columns: repeat(auto-fit, minmax(145px, 1fr)); gap: 12px; }
        .item-detail { display: flex; flex-direction: column; }
        .item-detail-label { font-size: 10.5px; color: var(--va-muted); text-transform: uppercase; letter-spacing: 0.06em; margin-bottom: 3px; font-weight: 600; }
        .item-detail-value { font-size: 13.5px; color: var(--va-ink); font-weight: 600; font-variant-numeric: tabular-nums; }
        .timeline {
            position: relative;
            display: flex;
            align-items: flex-start;
            gap: 24px;
            padding: 12px 4px;
            overflow-x: auto;
        }
        .timeline-item {
            position: relative;
            display: flex;
            flex-direction: column;
            align-items: center;
            min-width: 120px;
            z-index: 1;
        }
        .timeline-dot {
            position: relative;
            width: 18px;
            height: 18px;
            background: #fff;
            border: 2.5px solid var(--va-burgundy);
            border-radius: 50%;
            box-shadow: 0 0 0 4px rgba(128, 11, 69, 0.1);
            margin-bottom: 10px;
        }
        .timeline-dot::after {
            content: '';
            position: absolute;
            left: 50%;
            top: 50%;
            transform: translate(-50%, -60%) rotate(45deg);
            width: 4px;
            height: 8px;
            border: solid var(--va-burgundy);
            border-width: 0 2px 2px 0;
        }
        .timeline-dot.delivered {
            background: var(--va-sage);
            border-color: var(--va-sage);
            box-shadow: 0 0 0 4px rgba(82, 125, 100, 0.16);
        }
        .timeline-dot.delivered::after { display: block; border-color: #fff; }
        .timeline-status { font-weight: 600; color: var(--va-ink); font-size: 13px; margin-bottom: 2px; text-align: center; }
        .timeline-date { color: var(--va-muted); font-size: 11.5px; text-align: center; white-space: nowrap; }
        .product-image {
            width: 56px;
            height: 70px;
            object-fit: cover;
            border-radius: 8px;
            border: 1px solid var(--va-border);
        }
        .disabled-status { opacity: 0.65; cursor: not-allowed; pointer-events: none; }
        @media (max-width: 968px) {
            .grid-container { grid-template-columns: 1fr; }
            .item-details { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
    </style>
@endpush
@section('title', 'Order Details | Vanthara')
@section('page_title', 'Order Details')
@section('topbar_kicker', 'Commerce · Orders')
@section('content')
    <div class="main-content">
        <div class="page-content">
            <div class="container-fluid">
                <x-admin.page-header
                    eyebrow="Commerce · Order Fulfillment"
                    :title="'Order #VAN' . str_pad((string) $order_details->order_id, 7, '0', STR_PAD_LEFT)"
                    :subtitle="'Placed ' . ($order_details->created_at?->format('d M Y, h:i A') ?? '—')"
                    :editorial="true"
                    :breadcrumbs="[
                        ['label' => 'Dashboard', 'url' => auth()->user()?->can('view-dashboard') ? route('home') : null],
                        ['label' => 'Orders', 'url' => route('orders.index')],
                        ['label' => 'Order Details'],
                    ]">
                    <x-slot:actions>
                        <a href="{{ route('orders.index') }}" class="btn btn-light btn-sm">All orders</a>
                        @if ($order_details->invoice)
                            <a href="{{ route('download.invoice', $order_details->invoice->invoice_number . '.pdf') }}"
                               download="{{ $order_details->invoice->invoice_number }}.pdf"
                               class="btn btn-primary btn-sm">
                                <i class="bx bx-download me-1" aria-hidden="true"></i> Invoice
                            </a>
                        @endif
                        @if ($order_details->latestStatus)
                            <div class="statusBtn status-badge cur-status {{ in_array($order_details->latestStatus?->status, ['delivered', 'rejected'], true) ? 'disabled-status' : '' }}"
                                 style="cursor: pointer;"
                                 data-curstatus="{{ $order_details->latestStatus?->status }}"
                                 data-id="{{ $order_details->order_id }}">
                                <span>● {{ ucwords($order_details->latestStatus?->status) }}</span>
                            </div>
                        @endif
                    </x-slot:actions>
                </x-admin.page-header>

@if($order_details->payment_method === 'cod' && $order_details->status === 'delivered' && \App\Services\Storefront\CheckoutAccess::enabled() && config('storefront.cod_enabled') && \Illuminate\Support\Facades\DB::table('storefront_checkouts')->where('order_id', $order_details->order_id)->exists())
<section class="card mb-4"><div class="card-body"><h5>Record COD receipt</h5>
<p class="text-muted">Record actual collected cash or remittance evidence. This does not initiate a bank transfer.</p>
<form action="{{ route('orders.cod-receipt', $order_details->order_id) }}" method="POST" class="row g-2">@csrf
<input type="hidden" name="reference" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
<label class="col-md-3">Receipt type<select name="kind" class="form-select"><option value="collection">Cash collection</option><option value="remittance">Remittance</option></select></label>
<label class="col-md-3">Amount (INR)<input name="amount" class="form-control" inputmode="decimal" pattern="[0-9]+([.][0-9]{1,2})?" required></label>
<label class="col-md-4">Receipt / deposit reference<input name="receipt_reference" class="form-control" required minlength="3" maxlength="200"></label>
<div class="col-md-2 align-self-end"><button class="btn btn-primary" type="submit">Record receipt</button></div></form></div></section>
@endif

                <!-- Order Timeline -->
                <div class="card mb-4">
                    <div class="card-header d-flex align-items-center">
                        <div class="card-icon"><i class="bx bx-time-five" aria-hidden="true"></i></div>
                        <h2 class="card-title">Order Timeline</h2>
                    </div>
                    <div class="card-body">

                    <div class="timeline">
                        @forelse ($order_details->statusLogs ?? [] as $logs)
                            <div class="timeline-item">
                                <div class="timeline-dot {{ $loop->last ? 'delivered' : '' }}"></div>
                                <div class="timeline-status">{{ ucwords($logs->status) }}</div>
                                <div class="timeline-date">{{ $logs->created_at->format('d-m-Y h:i a') }}</div>
                            </div>

                        @empty
                            <div class="timeline-item">
                                <span>No Logs on this order</span>
                            </div>
                        @endforelse
                    </div>
                </div>
                <div class="grid-container">
                    <!-- Customer Information -->
                    <div class="card">
                        <div class="card-header">
                            <div class="card-icon"><i class="bx bx-user" aria-hidden="true"></i></div>
                            <h2 class="card-title">Customer Information</h2>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Customer Name</span>
                            <span
                                class="info-value">{{ $order_details->customer?->first_name ?? ('' . ' ' . $order_details->customer?->last_name ?? '') }}</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Phone Number</span>
                            <span class="info-value">{{ $order_details->customer->phone ?? '' }}</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">City</span>
                            <span class="info-value">{{ $order_details->customer->city ?? '' }}</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">State</span>
                            <span class="info-value">{{ $order_details->customer->state ?? '' }}</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Coupon Code Applied</span>
                            <span class="info-value">{{ $order_details->coupon_code ?? 'No' }}</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Coupon Value</span>
                            <span class="info-value">{{ $order_details->formatted_coupon_value }}</span>
                        </div>
                    </div>

                    <!-- Payment Details -->
                    <div class="card">
                        <div class="card-header">
                            <div class="card-icon"><i class="bx bx-credit-card" aria-hidden="true"></i></div>
                            <h2 class="card-title">Payment Details
                                {{ $order_details ? '(' . ucwords($order_details->payment_method) . ')' : '' }}
                            </h2>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Order Amount</span>
                            <span
                                class="info-value">{{ $order_details->total_amount + $order_details->discount ?? 0 }}</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Coupon Discount</span>
                            <span class="info-value">{{ $order_details->discount ?? 0 }}</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Delivery Charge</span>
                            <span class="info-value">₹{{ number_format((float) ($order_details->delivery_charge ?? 0), 2) }}</span>
                        </div>
                        @if ($order_details->delivery_distance_m !== null)
                            <div class="info-row">
                                <span class="info-label">Delivery Distance &amp; Tier</span>
                                <span class="info-value">{{ \App\Models\DeliveryChargeRate::formatKm((int) $order_details->delivery_distance_m) }} km ({{ $order_details->delivery_method === 'haversine' ? 'Straight-line' : ucfirst((string) $order_details->delivery_method) }}){{ $order_details->delivery_rate_name ? ' · '.$order_details->delivery_rate_name : '' }}</span>
                            </div>
                        @endif
                        <div class="info-row">
                            <span class="info-label">Total After Discount</span>
                            <span class="info-value">{{ $order_details->total_amount ?? 0 }}</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Tax Amount</span>
                            <span class="info-value">{{ $order_details->total_tax_amount ?? '' }}</span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Payment Status</span>
                            <span class="info-value">{{ strtoupper($order_details->payment_status) ?? '' }}</span>
                        </div>
                        <div class="info-row">
                            <span
                                class="info-label">{{ ($order_details->payment_status == "paid" || $order_details->payment_status == "") ? "Paid Date" : "Reason" }}</span>
                            <span class="info-value">
                                @if($order_details->payment_status == "paid")
                                    {{ optional($order_details?->paid_at)->format('d-m-Y h:i A') ?? '' }}
                                @else
                                    {{ ucfirst($order_details->payment?->meta['reason'] ?? '') }}
                                @endif
                            </span>
                        </div>
                    </div>

                    <div class="card full-width">
                        <div class="card-header mb-2">
                            <div class="card-icon"><i class="bx bx-map" aria-hidden="true"></i></div>
                            <h2 class="card-title">Delivery Address</h2>
                        </div>
                        <div class="items-container">
                            <div class="item-card">
                                <div class="item-details">
                                    <div class="item-detail">
                                        <span class="item-detail-label">Address Line 1</span>
                                        <span
                                            class="item-detail-value">{{ ucwords($order_details?->customer?->defaultDeliveryAddress?->address_line1 ?? '') }}</span>
                                    </div>
                                    @if ($order_details?->customer?->defaultDeliveryAddress?->address_line2)
                                        <div class="item-detail">
                                            <span class="item-detail-label">Address Line 2</span>
                                            <span
                                                class="item-detail-value">{{ ucwords($order_details?->customer?->defaultDeliveryAddress?->address_line2) }}</span>
                                        </div>
                                    @endif
                                    <div class="item-detail">
                                        <span class="item-detail-label">City</span>
                                        <span
                                            class="item-detail-value">{{ ucwords($order_details?->customer?->defaultDeliveryAddress?->city ?? '') }}</span>
                                    </div>
                                    <div class="item-detail">
                                        <span class="item-detail-label">State</span>
                                        <span
                                            class="item-detail-value">{{ ucwords($order_details?->customer?->defaultDeliveryAddress?->state ?? '') }}</span>
                                    </div>
                                    <div class="item-detail">
                                        <span class="item-detail-label">Pin Code</span>
                                        <span
                                            class="item-detail-value">{{ $order_details?->customer?->defaultDeliveryAddress?->postal_code ?? '' }}</span>
                                    </div>
                                    <div class="item-detail">
                                        <span class="item-detail-label">Country</span>
                                        <span
                                            class="item-detail-value">{{ ucwords($order_details?->customer?->defaultDeliveryAddress?->country ?? '') }}</span>
                                    </div>
                                    <div class="item-detail">
                                        <span class="item-detail-label">Phone</span>
                                        <span
                                            class="item-detail-value">{{ $order_details?->customer?->defaultDeliveryAddress?->phone ?? '' }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Ordered Items -->
                    <div class="card full-width">
                        <div class="card-header mb-2">
                            <div class="card-icon"><i class="bx bx-shopping-bag" aria-hidden="true"></i></div>
                            <h2 class="card-title">Ordered Items</h2>
                        </div>
                        <div class="items-container">
                            @forelse ($order_details?->items as $item)
                                <div class="item-card">
                                    <div class="item-header">{{ ucwords($item->purchased_name) }} <small>{{ $item->purchased_options }}</small></div>
                                    <div class="product-info mb-2">
                                        @if($item->product?->primaryImage)
                                            <img src="{{ $item->product?->primaryImage?->image_path ? asset('storage/' . $item->product->primaryImage->image_path) : asset('images/placeholder.png') }}"
                                                alt="{{ $item->purchased_name }} <small>{{ $item->purchased_options }}</small>" class="product-image">
                                        @endif
                                    </div>
                                    <div class="item-details">
                                        <div class="item-detail">
                                            <span class="item-detail-label">Quantity</span>
                                            <span class="item-detail-value">{{ $item->quantity }}</span>
                                        </div>

                                        @php
                                            $coupon_discount = $item->order->discount;
                                        @endphp

                                        @if ($coupon_discount > 0 || $item->offer_applied == 1)
                                            <div class="item-detail">
                                                <span class="item-detail-label">Actual Price (Single)</span>
                                                <span
                                                    class="item-detail-value">{{ $item->actual_price > 0 ? $item->actual_price : $item->price }}</span>
                                            </div>
                                        @endif

                                        <div class="item-detail">
                                            <span class="item-detail-label">Price (Single)</span>
                                            <span class="item-detail-value">{{ $item->price }}</span>
                                        </div>

                                        <div class="item-detail">
                                            <span class="item-detail-label">Total W/o Tax</span>
                                            <span
                                                class="item-detail-value">{{ $item->amount_wo_tax ? ' ₹' . $item->amount_wo_tax : '' }}</span>
                                        </div>
                                        <div class="item-detail">
                                            <span class="item-detail-label">Tax (%)</span>
                                            <span
                                                class="item-detail-value">{{ $item->tax_percent ? $item->tax_percent . ' (%)' : '' }}</span>
                                        </div>
                                        @if ($order_details->delivery_state == 'kerala')
                                            <div class="item-detail">
                                                <span class="item-detail-label">CGST (%)</span>
                                                <span
                                                    class="item-detail-value">{{ $item->cgst_percent ? $item->cgst_percent . ' (%)' : '' }}</span>
                                            </div>
                                            <div class="item-detail">
                                                <span class="item-detail-label">SGST (%)</span>
                                                <span
                                                    class="item-detail-value">{{ $item->sgst_percent ? $item->sgst_percent . ' (%)' : '' }}</span>
                                            </div>
                                            <div class="item-detail">
                                                <span class="item-detail-label">CGST Amount</span>
                                                <span
                                                    class="item-detail-value">{{ $item->cgst_amount ? ' ₹' . $item->cgst_amount : '' }}</span>
                                            </div>
                                            <div class="item-detail">
                                                <span class="item-detail-label">SGST Amount</span>
                                                <span
                                                    class="item-detail-value">{{ $item->sgst_amount ? ' ₹' . $item->sgst_amount : '' }}</span>
                                            </div>
                                        @else
                                            <div class="item-detail">
                                                <span class="item-detail-label">IGST (%)</span>
                                                <span
                                                    class="item-detail-value">{{ $item->igst_percent ? $item->igst_percent . ' (%)' : '' }}</span>
                                            </div>

                                            <div class="item-detail">
                                                <span class="item-detail-label">IGST Amount</span>
                                                <span
                                                    class="item-detail-value">{{ $item->igst_amount ? ' ₹' . $item->igst_amount : '' }}</span>
                                            </div>
                                        @endif
                                        <div class="item-detail">
                                            <span class="item-detail-label fs-6 fw-semibold">Total</span>
                                            <span class="fw-semibold fs-4">{{ '₹ ' . $item->total }}</span>
                                        </div>
                                    </div>
                                </div>
                            @empty
                                <span>No Items on this order</span>
                            @endforelse

                            {{-- <div class="item-card">
                                <div class="item-header">Smart Watch Pro</div>
                                <div class="item-details">
                                    <div class="item-detail">
                                        <span class="item-detail-label">Quantity</span>
                                        <span class="item-detail-value">1</span>
                                    </div>
                                    <div class="item-detail">
                                        <span class="item-detail-label">Price</span>
                                        <span class="item-detail-value">$750.00</span>
                                    </div>
                                    <div class="item-detail">
                                        <span class="item-detail-label">Total</span>
                                        <span class="item-detail-value">$750.00</span>
                                    </div>
                                    <div class="item-detail">
                                        <span class="item-detail-label">Tax (%)</span>
                                        <span class="item-detail-value">18%</span>
                                    </div>
                                    <div class="item-detail">
                                        <span class="item-detail-label">CGST (%)</span>
                                        <span class="item-detail-value">9%</span>
                                    </div>
                                    <div class="item-detail">
                                        <span class="item-detail-label">SGST (%)</span>
                                        <span class="item-detail-value">9%</span>
                                    </div>
                                    <div class="item-detail">
                                        <span class="item-detail-label">CGST Amount</span>
                                        <span class="item-detail-value">$67.50</span>
                                    </div>
                                    <div class="item-detail">
                                        <span class="item-detail-label">SGST Amount</span>
                                        <span class="item-detail-value">$67.50</span>
                                    </div>
                                </div>
                            </div> --}}
                        </div>
                    </div>
                </div>
                <div class="page-header d-flex justify-content-end">
                    @if ($order_details->latestStatus)
                        {{-- <div class="status-badge">● {{ $order_details->latestStatus?->status ?? '' }}</div> --}}
                        <div class="statusBtn status-badge fw-bold cur-status {{ in_array($order_details->latestStatus?->status, ['delivered', 'rejected'], true) ? 'disabled-status' : '' }}"
                            style="cursor: pointer;" data-curstatus="{{ $order_details->latestStatus?->status }}"
                            data-id="{{ $order_details->order_id }}">
                            ● {{ ucwords($order_details->latestStatus?->status) }}
                        </div>
                    @endif
                </div>
            </div> <!-- container-fluid -->
        </div>
        <!-- End Page-content -->
        <x-change-order-status-component :delivery_agents="$delivery_agents" />
        <x-footer />
    </div>
@endsection

@push('page-scripts')
    <script src="{{ asset('assets/js/enquiry.js') }}"></script>
@endpush
