@extends('layouts.app')
@push('styles')
    <style>
        .return-page-header {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 16px;
            margin-bottom: 24px;
        }
        .return-status-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 7px 14px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 600;
            border: 1px solid var(--admin-border);
            background: var(--admin-soft);
            color: var(--admin-primary);
            cursor: pointer;
        }
        .return-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }
        .return-full {
            grid-column: 1 / -1;
        }
        .return-info-row {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            padding: 10px 0;
            border-bottom: 1px solid #f2e8ec;
        }
        .return-info-row:last-child {
            border-bottom: none;
        }
        .return-item-card {
            border: 1px solid var(--admin-border);
            border-radius: 12px;
            padding: 18px;
            background: #fcf9fb;
            margin-bottom: 14px;
        }
        .return-item-card:last-child {
            margin-bottom: 0;
        }
        .return-item-metrics {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
            gap: 12px;
            margin-top: 12px;
            padding-top: 12px;
            border-top: 1px solid #efe3e8;
        }
        .return-metric-label {
            display: block;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--admin-muted);
        }
        .return-metric-value {
            font-size: 14px;
            font-weight: 650;
            color: var(--admin-ink);
        }
        .return-product-thumb {
            width: 56px;
            height: 68px;
            object-fit: cover;
            border-radius: 8px;
            border: 1px solid var(--admin-border);
            flex-shrink: 0;
        }
        .return-timeline {
            list-style: none;
            padding-left: 0;
            margin: 0;
        }
        .return-timeline li {
            position: relative;
            padding: 12px 0 12px 24px;
            border-left: 2px solid #e6d5dd;
        }
        .return-timeline li::before {
            content: '';
            position: absolute;
            left: -7px;
            top: 18px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: var(--admin-primary);
            border: 2px solid #fff;
        }
        @media (max-width: 991.98px) {
            .return-grid {
                grid-template-columns: minmax(0, 1fr);
            }
        }
    </style>
@endpush
@section('title', 'Return & Exchange Details | Vanthara')
@section('page_title', 'Return #' . $return_details->return_id)
@section('topbar_kicker', 'Commerce · Returns & Exchanges')
@section('content')
    @php
        $customerName = trim(($return_details->customer?->first_name ?? '') . ' ' . ($return_details->customer?->last_name ?? ''));
        $canReceive = $isStorefrontReturn
            && in_array($return_details->status, ['accepted', 'picked_up', 'collected'], true)
            && $return_details->items->contains(fn ($i) => (int) $i->received_quantity < (int) $i->quantity);
        $canInspect = $isStorefrontReturn
            && in_array($return_details->status, ['accepted', 'picked_up', 'collected', 'refunded', 'replaced'], true)
            && $return_details->items->contains(fn ($i) => ((int) $i->sellable_quantity + (int) $i->damaged_quantity + (int) $i->rejected_quantity) < (int) $i->received_quantity);
        $canRestock = $isStorefrontReturn
            && in_array($return_details->status, ['accepted', 'picked_up', 'collected', 'refunded', 'replaced'], true)
            && $return_details->items->contains(fn ($i) => (int) $i->restocked_quantity < (int) $i->sellable_quantity);
        $isExchangeReturn = $isStorefrontReturn && $return_details->return_type === 'replacement';
        $hasActiveReservation = $return_details->reservations->contains(fn ($r) => $r->state === 'reserved');
        $hasExpiredReservation = $return_details->reservations->contains(fn ($r) => $r->state === 'reserved' && $r->expires_at && $r->expires_at->isPast());
        $canReserveExchange = $isExchangeReturn && ! $hasActiveReservation
            && in_array($return_details->status, ['requested', 'accepted', 'picked_up', 'collected'], true)
            && ! in_array($return_details->exchange_status, ['cancelled', 'rejected', 'expired'], true);
        $hasBlockedDamagedOrRejected = $return_details->items->contains(fn ($i) => (int) $i->damaged_quantity > 0 || (int) $i->rejected_quantity > 0);
        $allInspectedSellable = $return_details->items->isNotEmpty() && $return_details->items->every(function ($i) {
            $expected = (int) ($i->approved_quantity ?? $i->quantity);
            $inspected = (int) $i->sellable_quantity + (int) $i->damaged_quantity + (int) $i->rejected_quantity;

            return (int) $i->received_quantity >= $expected && $inspected >= (int) $i->received_quantity && (int) $i->damaged_quantity === 0 && (int) $i->rejected_quantity === 0 && (int) $i->sellable_quantity >= $expected;
        });
        $canFulfillExchange = $isExchangeReturn && $return_details->status === 'collected' && ! $return_details->reissued_order_id
            && ! in_array($return_details->exchange_status, ['cancelled', 'rejected', 'expired'], true)
            && (! $return_details->is_variant_exchange || ($hasActiveReservation && ! $hasExpiredReservation))
            && (! ($return_details->is_variant_exchange || $hasActiveReservation || $return_details->received_at || $return_details->inspection_status) || $allInspectedSellable);
        $canCancelExchange = $isExchangeReturn && ! $return_details->reissued_order_id
            && ! in_array($return_details->status, ['refunded', 'replaced', 'rejected'], true)
            && $return_details->exchange_status !== 'cancelled';
    @endphp
    <div class="main-content">
        <div class="page-content">
            <div class="container-fluid">
                <x-admin.page-header
                    eyebrow="Post-Purchase · Returns & Exchanges"
                    :title="'Sales Return #' . $return_details->return_id"
                    subtitle="Review receipt quantities, quality inspection, sellable restock, and replacement fulfillment."
                    :editorial="true"
                    :breadcrumbs="[
                        ['label' => 'Dashboard', 'url' => auth()->user()?->can('view-dashboard') ? route('home') : null],
                        ['label' => 'Sales Returns', 'url' => route('sales-return.index')],
                        ['label' => 'Return #' . $return_details->return_id],
                    ]">
                    <x-slot:actions>
                        <a href="{{ route('sales-return.index') }}" class="btn btn-light btn-sm">All returns</a>
                        <button type="button" class="return-status-pill statusBtn"
                            data-curstatus="{{ $return_details->status ?? '' }}"
                            data-id="{{ $return_details->return_id ?? '' }}"
                            data-return_type="{{ $return_details->return_type ?? '' }}">
                            <span>Status:</span>
                            <strong class="curStatus">{{ \Illuminate\Support\Str::headline($return_details->status ?? '') }}</strong>
                        </button>
                    </x-slot:actions>
                </x-admin.page-header>

                @if(session('message'))
                    <div class="alert alert-success" role="status">{{ session('message') }}</div>
                @endif
                @if($errors->any())
                    <div class="alert alert-danger" role="alert">
                        <strong>Please correct the following:</strong>
                        <ul class="mb-0 mt-1">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @if(!$isStorefrontReturn)
                    <div class="alert alert-warning" role="status">
                        This legacy return record is not backed by a storefront return request and requires manual reconciliation before variant receipt, inspection, or restocking.
                    </div>
                @endif
                @if($isStorefrontReturn && ($return_details->resolution_status === 'pending_commercial_review' || ($isExchangeReturn && $return_details->items->sum('received_quantity') > 0 && in_array($return_details->exchange_status, ['cancelled', 'expired'], true))))
                    <div class="alert alert-danger" id="exchange-obligation-warning" role="alert">
                        <strong>Commercial review required:</strong> Physically received or restocked return items exist on a cancelled, expired, or damaged/rejected exchange. Do not close without an approved refund or replacement decision.
                    </div>
                @endif

                <div class="return-page-header">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <x-admin.status-badge :label="'Type: ' . ucfirst($return_details->return_type) . ($return_details->is_variant_exchange ? ' (Variant Exchange)' : '')" tone="burgundy" />
                        <x-admin.status-badge :label="'Inspection: ' . \Illuminate\Support\Str::headline($return_details->inspection_status ?? 'pending_inspection')" :tone="$return_details->inspection_status === 'inspected' ? 'sage' : 'gold'" />
                        @if($return_details->exchange_status)
                            <x-admin.status-badge :label="'Exchange: ' . \Illuminate\Support\Str::headline($return_details->exchange_status)" :tone="in_array($return_details->exchange_status, ['fulfilled', 'replaced'], true) ? 'sage' : (in_array($return_details->exchange_status, ['cancelled', 'rejected', 'expired'], true) ? 'danger' : 'info')" />
                        @endif
                    </div>
                </div>

                <div class="return-grid">
                    <!-- Original Order & Customer Information -->
                    <div class="card mb-0">
                        <div class="card-header">
                            <h5 class="card-title mb-0">Order &amp; Customer Details</h5>
                        </div>
                        <div class="card-body">
                            <div class="return-info-row">
                                <span class="text-muted">Original Order</span>
                                <span class="fw-semibold">
                                    @if($return_details->order)
                                        <a href="{{ route('order.show', encrypt($return_details->order_id)) }}">#VAN{{ str_pad((string) $return_details->order_id, 7, '0', STR_PAD_LEFT) }}</a>
                                        ({{ \Illuminate\Support\Str::headline($return_details->order->status ?? '') }})
                                    @else
                                        #{{ $return_details->order_id }}
                                    @endif
                                </span>
                            </div>
                            @if($return_details->reforder)
                                <div class="return-info-row">
                                    <span class="text-muted">Replacement Order</span>
                                    <span class="fw-semibold">
                                        <a href="{{ route('order.show', encrypt($return_details->reissued_order_id)) }}">#VAN{{ str_pad((string) $return_details->reissued_order_id, 7, '0', STR_PAD_LEFT) }}</a>
                                    </span>
                                </div>
                            @endif
                            <div class="return-info-row">
                                <span class="text-muted">Customer Name</span>
                                <span class="fw-semibold">{{ $customerName ?: '—' }}</span>
                            </div>
                            <div class="return-info-row">
                                <span class="text-muted">Phone Number</span>
                                <span class="fw-semibold">{{ $return_details->customer?->phone ?? '—' }}</span>
                            </div>
                            <div class="return-info-row">
                                <span class="text-muted">Reason / Condition</span>
                                <span class="fw-semibold text-end">{{ $return_details->return_reason ?: '—' }} ({{ \Illuminate\Support\Str::headline($return_details->product_condition ?? 'unspecified') }})</span>
                            </div>
                        </div>
                    </div>

                    <!-- Lifecycle & Settlement Summary -->
                    <div class="card mb-0">
                        <div class="card-header">
                            <h5 class="card-title mb-0">Return Lifecycle &amp; Settlement</h5>
                        </div>
                        <div class="card-body">
                            <div class="return-info-row">
                                <span class="text-muted">Total Return Amount</span>
                                <span class="fw-semibold">₹ {{ number_format((float) ($return_details->total_amount ?? 0), 2) }}</span>
                            </div>
                            <div class="return-info-row">
                                <span class="text-muted">Order Payment</span>
                                <span class="fw-semibold">{{ \Illuminate\Support\Str::headline($return_details->order?->payment_status ?? 'unknown') }} · {{ strtoupper((string) ($return_details->order?->payment_method ?? '—')) }}</span>
                            </div>
                            <div class="return-info-row">
                                <span class="text-muted">Approved</span>
                                <span class="fw-semibold">{{ $return_details->approved_at?->format('d M Y H:i') ?? 'Pending' }}{{ $return_details->approvedBy ? ' · ' . $return_details->approvedBy->name : '' }}</span>
                            </div>
                            <div class="return-info-row">
                                <span class="text-muted">Physically Received</span>
                                <span class="fw-semibold">{{ $return_details->received_at?->format('d M Y H:i') ?? 'Pending' }}{{ $return_details->receivedBy ? ' · ' . $return_details->receivedBy->name : '' }}</span>
                            </div>
                            <div class="return-info-row">
                                <span class="text-muted">Quality Inspected</span>
                                <span class="fw-semibold">{{ $return_details->inspected_at?->format('d M Y H:i') ?? 'Pending' }}{{ $return_details->inspectedBy ? ' · ' . $return_details->inspectedBy->name : '' }}</span>
                            </div>
                            <div class="return-info-row">
                                <span class="text-muted">Original Delivery Evidence</span>
                                <span class="fw-semibold">{{ $deliveryEvidenceAt ? \Carbon\Carbon::parse($deliveryEvidenceAt)->format('d M Y H:i') : 'Missing' }}</span>
                            </div>
                            @if($return_details->rejected_at)
                                <div class="return-info-row">
                                    <span class="text-muted">Rejected</span>
                                    <span class="fw-semibold">{{ $return_details->rejected_at->format('d M Y H:i') }}{{ $return_details->rejectedBy ? ' · ' . $return_details->rejectedBy->name : '' }}</span>
                                </div>
                            @endif
                            @if($return_details->cancelled_at)
                                <div class="return-info-row">
                                    <span class="text-muted">Cancelled</span>
                                    <span class="fw-semibold">{{ $return_details->cancelled_at->format('d M Y H:i') }}{{ $return_details->cancelledBy ? ' · ' . $return_details->cancelledBy->name : '' }}</span>
                                </div>
                            @endif
                        </div>
                    </div>

                    @if($isExchangeReturn)
                    <!-- Variant Exchange & Reservation Management -->
                    <div class="card return-full mb-0" id="return-exchange-card">
                        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <h5 class="card-title mb-0">Exchange &amp; Replacement Reservation</h5>
                            <span class="badge bg-primary-subtle text-primary">State: {{ \Illuminate\Support\Str::headline($return_details->exchange_status ?? 'requested') }}</span>
                        </div>
                        <div class="card-body">
                            @if($hasBlockedDamagedOrRejected)
                                <div class="alert alert-warning" role="alert">
                                    Damaged or rejected returned items detected. Replacement fulfillment is blocked pending commercial review.
                                </div>
                            @endif
                            <div class="table-responsive mb-3">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Original Variant</th>
                                            <th>Requested Replacement Variant</th>
                                            <th>Approved Qty</th>
                                            <th>Replacement Stock</th>
                                            <th>Commercial Eligibility</th>
                                            <th>Reservation</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($return_details->items as $item)
                                            @php
                                                $diag = $exchangeDiagnostics[$item->return_item_id] ?? null;
                                                $replSnap = $item->replacement_variant_snapshot ?? [];
                                                $replVariant = $item->replacementVariant ?? $item->variant;
                                                $res = $item->reservation;
                                            @endphp
                                            <tr>
                                                <td>
                                                    <strong>{{ $item->original_variant_snapshot['sku'] ?? $item->orderItem?->variant_snapshot['sku'] ?? $item->variant?->sku ?? '—' }}</strong>
                                                    <div class="small text-muted">{{ $item->original_variant_snapshot['size'] ?? $item->orderItem?->variant_snapshot['size'] ?? $item->variant?->size?->size_name ?? '—' }} / {{ $item->original_variant_snapshot['colour'] ?? $item->orderItem?->variant_snapshot['colour'] ?? $item->variant?->colour?->name ?? '—' }}</div>
                                                </td>
                                                <td>
                                                    <strong>{{ $replSnap['sku'] ?? $replVariant?->sku ?? '—' }}</strong>
                                                    <div class="small text-muted">{{ $replSnap['size'] ?? $replVariant?->size?->size_name ?? '—' }} / {{ $replSnap['colour'] ?? $replVariant?->colour?->name ?? '—' }}</div>
                                                </td>
                                                <td>{{ (int) ($item->approved_quantity ?? $item->quantity) }}</td>
                                                <td>{{ $replVariant ? (int) $replVariant->stock . ($replVariant->status ? ' (Active)' : ' (Inactive)') : '—' }}</td>
                                                <td>
                                                    @php $eligStatus = $diag['commercial_eligibility_status'] ?? $item->commercial_eligibility_status ?? 'pending'; @endphp
                                                    <span class="badge {{ in_array($eligStatus, ['equal', 'same_variant'], true) ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }}">
                                                        {{ \Illuminate\Support\Str::headline($eligStatus) }} (Diff: ₹ {{ number_format(((int) ($diag['price_difference_minor'] ?? $item->price_difference_minor ?? 0)) / 100, 2) }})
                                                    </span>
                                                    @if(!empty($diag['reason']))
                                                        <div class="small text-muted mt-1">{{ $diag['reason'] }}</div>
                                                    @endif
                                                </td>
                                                <td>
                                                    @if($res)
                                                        <span class="badge bg-info-subtle text-info">{{ \Illuminate\Support\Str::headline($res->state) }}</span>
                                                        <div class="small text-muted">
                                                            @if($res->state === 'reserved')
                                                                Expires: {{ $res->expires_at?->format('d M Y H:i') }}
                                                                @if($res->expires_at?->isPast()) <strong class="text-danger">(Expired)</strong> @endif
                                                            @elseif($res->release_reason)
                                                                Reason: {{ \Illuminate\Support\Str::headline($res->release_reason) }}
                                                            @endif
                                                        </div>
                                                    @else
                                                        <span class="text-muted">Not reserved</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                @if($canReserveExchange && auth('web')->user()?->can('reserve-exchanges'))
                                    <form method="POST" action="{{ route('sales-return.exchange.reserve', $return_details->return_id) }}">
                                        @csrf
                                        <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                        <button type="submit" class="btn btn-primary" id="submit-exchange-reserve">Approve &amp; Reserve Replacement Stock</button>
                                    </form>
                                @endif
                                @if($canFulfillExchange && auth('web')->user()?->can('fulfill-exchanges'))
                                    <form method="POST" action="{{ route('sales-return.exchange.fulfill', $return_details->return_id) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-success" id="submit-exchange-fulfill">Fulfill Reserved Replacement</button>
                                    </form>
                                @endif
                                @if($hasExpiredReservation && auth('web')->user()?->can('reserve-exchanges'))
                                    <form method="POST" action="{{ route('sales-return.exchange.release-expired', $return_details->return_id) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-warning" id="submit-exchange-release-expired">Release Expired Reservation</button>
                                    </form>
                                @endif
                                @if($canCancelExchange && auth('web')->user()?->can('cancel-exchanges'))
                                    <form method="POST" action="{{ route('sales-return.exchange.cancel', $return_details->return_id) }}" class="d-flex gap-2 align-items-center">
                                        @csrf
                                        <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                        <input type="text" class="form-control form-control-sm" name="reason" id="exchange-cancel-reason" placeholder="Cancellation reason (optional)">
                                        <button type="submit" class="btn btn-outline-danger text-nowrap" id="submit-exchange-cancel">Cancel Exchange &amp; Release Stock</button>
                                    </form>
                                @endif
                            </div>
                            @if($return_details->reissued_order_id && auth('web')->user()?->can('fulfill-exchanges'))
                                <form method="POST" action="{{ route('sales-return.exchange.delivery-evidence', $return_details->return_id) }}" class="row g-2 align-items-end mt-3 pt-3 border-top">
                                    @csrf
                                    <div class="col-md-5">
                                        <label class="form-label" for="exchange-tracking-id">Replacement Tracking Reference</label>
                                        <input type="text" class="form-control" id="exchange-tracking-id" name="tracking_id" required maxlength="100" value="{{ $return_details->reforder?->delivery_tracking_id ?? '' }}" placeholder="AWB / Courier reference">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label" for="exchange-delivery-status">Replacement Delivery Evidence</label>
                                        <select class="form-select" id="exchange-delivery-status" name="status">
                                            <option value="despatched">Despatched</option>
                                            <option value="ontransist">In Transit</option>
                                            <option value="delivered">Delivered</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3 d-grid">
                                        <button type="submit" class="btn btn-outline-primary" id="submit-exchange-delivery">Record Delivery Evidence</button>
                                    </div>
                                </form>
                            @endif
                        </div>
                    </div>
                    @endif

                    <!-- Returned Items -->
                    <div class="card return-full mb-0">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="card-title mb-0">Returned Items &amp; Disposition</h5>
                            <span class="text-muted small">Damaged or rejected items never increase sellable inventory.</span>
                        </div>
                        <div class="card-body">
                            @forelse ($return_details->items as $item)
                                @php
                                    $snapshot = $item->orderItem?->variant_snapshot ?? [];
                                    $sku = $snapshot['sku'] ?? $item->variant?->sku ?? 'Unmapped';
                                    $size = $snapshot['size'] ?? $item->variant?->size?->size_name ?? '—';
                                    $colour = $snapshot['colour'] ?? $item->variant?->colour?->name ?? '—';
                                    $variantActive = $item->variant ? (bool) $item->variant->status : null;
                                    $unmappedVariant = !$item->product?->variant_inventory || !$item->variant_id || !$item->variant;
                                @endphp
                                <div class="return-item-card">
                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                                        <div class="d-flex align-items-center gap-3">
                                            @if($item->product?->primaryImage?->image_path)
                                                <img src="{{ asset('storage/' . $item->product->primaryImage->image_path) }}"
                                                    alt="{{ $item->orderItem?->purchased_name ?? $item->product?->product_name }}" class="return-product-thumb">
                                            @else
                                                <div class="return-product-thumb d-flex align-items-center justify-content-center bg-white text-muted small" aria-hidden="true">No img</div>
                                            @endif
                                            <div>
                                                <div class="fw-bold">{{ $item->orderItem?->purchased_name ?? $item->product?->product_name }}</div>
                                                <div class="text-muted small">
                                                    SKU: <strong>{{ $sku }}</strong> · Size: <strong>{{ $size }}</strong> · Colour: <strong>{{ $colour }}</strong>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="d-flex flex-wrap gap-2">
                                            <span class="badge bg-primary-subtle text-primary">Inspection: {{ \Illuminate\Support\Str::headline($item->inspection_status ?? 'pending_inspection') }}</span>
                                            @if($unmappedVariant)
                                                <span class="badge bg-danger-subtle text-danger">Unmapped variant (manual reconciliation)</span>
                                            @elseif(!$variantActive)
                                                <span class="badge bg-warning-subtle text-dark">Inactive variant (stays unpurchasable)</span>
                                            @else
                                                <span class="badge bg-success-subtle text-success">Active variant</span>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="return-item-metrics">
                                        <div><span class="return-metric-label">Requested</span><span class="return-metric-value">{{ (int) $item->quantity }}</span></div>
                                        <div><span class="return-metric-label">Received</span><span class="return-metric-value">{{ (int) $item->received_quantity }}</span></div>
                                        <div><span class="return-metric-label">Sellable</span><span class="return-metric-value text-success">{{ (int) $item->sellable_quantity }}</span></div>
                                        <div><span class="return-metric-label">Damaged</span><span class="return-metric-value text-danger">{{ (int) $item->damaged_quantity }}</span></div>
                                        <div><span class="return-metric-label">Rejected</span><span class="return-metric-value text-warning">{{ (int) $item->rejected_quantity }}</span></div>
                                        <div><span class="return-metric-label">Restocked</span><span class="return-metric-value">{{ (int) $item->restocked_quantity }} / {{ (int) $item->sellable_quantity }}</span></div>
                                        <div><span class="return-metric-label">Line Total</span><span class="return-metric-value">₹ {{ number_format((float) $item->subtotal, 2) }}</span></div>
                                    </div>
                                    @if($item->receipt_notes || $item->inspection_notes)
                                        <div class="mt-2 pt-2 border-top small text-muted">
                                            @if($item->receipt_notes)<div><strong>Receipt notes:</strong> {{ $item->receipt_notes }}</div>@endif
                                            @if($item->inspection_notes)<div><strong>Inspection notes:</strong> {{ $item->inspection_notes }}</div>@endif
                                        </div>
                                    @endif
                                </div>
                            @empty
                                <p class="text-muted mb-0">No items on this return.</p>
                            @endforelse
                        </div>
                    </div>

                    @if($canReceive && auth('web')->user()?->can('receive-returns'))
                    <!-- Record Physical Receipt -->
                    <div class="card return-full mb-0" id="return-receipt-card">
                        <div class="card-header">
                            <h5 class="card-title mb-0">Record Physical Return Receipt</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('sales-return.receipt', $return_details->return_id) }}">
                                @csrf
                                <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                <div class="table-responsive mb-3">
                                    <table class="table">
                                        <thead><tr><th>Item</th><th>Requested</th><th>Already Received</th><th>Receive Now</th></tr></thead>
                                        <tbody>
                                            @foreach($return_details->items as $idx => $item)
                                                @php $remaining = max(0, (int) $item->quantity - (int) $item->received_quantity); @endphp
                                                <tr>
                                                    <td>{{ $item->orderItem?->purchased_name ?? $item->product?->product_name }} <small class="text-muted">{{ $item->orderItem?->purchased_options }}</small></td>
                                                    <td>{{ (int) $item->quantity }}</td>
                                                    <td>{{ (int) $item->received_quantity }}</td>
                                                    <td style="max-width:140px">
                                                        <input type="hidden" name="items[{{ $idx }}][return_item_id]" value="{{ $item->return_item_id }}">
                                                        <input type="number" class="form-control" name="items[{{ $idx }}][quantity]" min="0" max="{{ $remaining }}" value="{{ $remaining }}" aria-label="Receive quantity for item {{ $item->return_item_id }}">
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                <div class="row g-3 align-items-end">
                                    <div class="col-md-9">
                                        <label class="form-label" for="receipt-notes">Condition / receipt notes (optional)</label>
                                        <input type="text" class="form-control" id="receipt-notes" name="notes" maxlength="1000" placeholder="Parcel condition, tags present, courier reference...">
                                    </div>
                                    <div class="col-md-3 d-grid">
                                        <button type="submit" class="btn btn-primary" id="submit-receipt">Record Physical Receipt</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                    @endif

                    @if($canInspect && auth('web')->user()?->can('inspect-returns'))
                    <!-- Quality Inspection -->
                    <div class="card return-full mb-0" id="return-inspection-card">
                        <div class="card-header">
                            <h5 class="card-title mb-0">Record Quality Inspection</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('sales-return.inspect', $return_details->return_id) }}">
                                @csrf
                                <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                <div class="table-responsive mb-3">
                                    <table class="table">
                                        <thead><tr><th>Item</th><th>Pending Inspection</th><th>Sellable</th><th>Damaged / Defective</th><th>Rejected / Incorrect</th></tr></thead>
                                        <tbody>
                                            @foreach($return_details->items as $idx => $item)
                                                @php $pendingInspection = max(0, (int) $item->received_quantity - ((int) $item->sellable_quantity + (int) $item->damaged_quantity + (int) $item->rejected_quantity)); @endphp
                                                <tr>
                                                    <td>{{ $item->orderItem?->purchased_name ?? $item->product?->product_name }} <small class="text-muted">{{ $item->orderItem?->purchased_options }}</small></td>
                                                    <td>{{ $pendingInspection }}</td>
                                                    <td style="max-width:120px">
                                                        <input type="hidden" name="items[{{ $idx }}][return_item_id]" value="{{ $item->return_item_id }}">
                                                        <input type="number" class="form-control" name="items[{{ $idx }}][sellable_quantity]" min="0" max="{{ $pendingInspection }}" value="{{ $pendingInspection }}" aria-label="Sellable quantity for item {{ $item->return_item_id }}">
                                                    </td>
                                                    <td style="max-width:120px">
                                                        <input type="number" class="form-control" name="items[{{ $idx }}][damaged_quantity]" min="0" max="{{ $pendingInspection }}" value="0" aria-label="Damaged quantity for item {{ $item->return_item_id }}">
                                                    </td>
                                                    <td style="max-width:120px">
                                                        <input type="number" class="form-control" name="items[{{ $idx }}][rejected_quantity]" min="0" max="{{ $pendingInspection }}" value="0" aria-label="Rejected quantity for item {{ $item->return_item_id }}">
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                <div class="row g-3 align-items-end">
                                    <div class="col-md-9">
                                        <label class="form-label" for="inspection-notes">Inspection notes (optional)</label>
                                        <input type="text" class="form-control" id="inspection-notes" name="notes" maxlength="1000" placeholder="Tag verification, fabric integrity, defect findings...">
                                    </div>
                                    <div class="col-md-3 d-grid">
                                        <button type="submit" class="btn btn-primary" id="submit-inspection">Save Inspection</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                    @endif

                    @if($canRestock && auth('web')->user()?->can('restock-returns'))
                    <!-- Variant Restocking -->
                    <div class="card return-full mb-0" id="return-restock-card">
                        <div class="card-header">
                            <h5 class="card-title mb-0">Restock Inspected Sellable Items</h5>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('sales-return.restock', $return_details->return_id) }}">
                                @csrf
                                <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                <div class="table-responsive mb-3">
                                    <table class="table">
                                        <thead><tr><th>Variant</th><th>Sellable</th><th>Already Restocked</th><th>Restock Now</th></tr></thead>
                                        <tbody>
                                            @foreach($return_details->items as $idx => $item)
                                                @php
                                                    $remainingSellable = max(0, (int) $item->sellable_quantity - (int) $item->restocked_quantity);
                                                    $unmapped = !$item->product?->variant_inventory || !$item->variant_id || !$item->variant;
                                                @endphp
                                                <tr>
                                                    <td>
                                                        {{ $item->orderItem?->purchased_name ?? $item->product?->product_name }}
                                                        <small class="text-muted">{{ $item->orderItem?->purchased_options }}</small>
                                                        @if($unmapped)<span class="badge bg-danger-subtle text-danger ms-1">Unmapped</span>@endif
                                                    </td>
                                                    <td>{{ (int) $item->sellable_quantity }}</td>
                                                    <td>{{ (int) $item->restocked_quantity }}</td>
                                                    <td style="max-width:140px">
                                                        <input type="hidden" name="items[{{ $idx }}][return_item_id]" value="{{ $item->return_item_id }}">
                                                        <input type="number" class="form-control" name="items[{{ $idx }}][quantity]" min="0" max="{{ $remainingSellable }}" value="{{ $unmapped ? 0 : $remainingSellable }}" @disabled($unmapped || $remainingSellable === 0) aria-label="Restock quantity for item {{ $item->return_item_id }}">
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                <div class="row g-3 align-items-end">
                                    <div class="col-md-9">
                                        <label class="form-label" for="restock-notes">Restock notes (optional)</label>
                                        <input type="text" class="form-control" id="restock-notes" name="notes" maxlength="1000" placeholder="Shelf / bin location or verification note...">
                                    </div>
                                    <div class="col-md-3 d-grid">
                                        <button type="submit" class="btn btn-primary" id="submit-restock">Restock Sellable Stock</button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                    @endif

                    <!-- Return Activity History -->
                    <div class="card return-full mb-0">
                        <div class="card-header">
                            <h5 class="card-title mb-0">Return Activity History</h5>
                        </div>
                        <div class="card-body">
                            @if($return_details->events->isNotEmpty())
                                <ul class="return-timeline">
                                    @foreach($return_details->events as $event)
                                        <li>
                                            <div class="d-flex flex-wrap justify-content-between gap-2">
                                                <strong>{{ $event->summary }}</strong>
                                                <span class="text-muted small">{{ $event->created_at?->format('d M Y H:i:s') }}{{ $event->actor ? ' · ' . $event->actor->name : '' }}</span>
                                            </div>
                                            <div class="small text-muted">{{ \Illuminate\Support\Str::headline($event->action) }}</div>
                                        </li>
                                    @endforeach
                                </ul>
                            @else
                                <p class="text-muted mb-0">No recorded activity events yet.</p>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <x-change_return_status_component />
        <x-footer />
    </div>
@endsection

@push('page-scripts')
    <script src="{{ asset('assets/js/update-return-status.js') }}"></script>
@endpush
