@extends('layouts.app')
@section('title', 'Delivery Charges | Vanthara')
@section('page_title', 'Delivery Charges')
@section('topbar_kicker', 'Settings · Shipping & Delivery')

@section('content')
<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">
            <x-admin.page-header
                eyebrow="Settings · Shipping & Delivery"
                title="{{ ($manualDeliveryPolicy ?? false) ? 'Delivery Charges' : 'Distance-Based Delivery Charges' }}"
                subtitle="{{ ($manualDeliveryPolicy ?? false) ? 'Maintain informational delivery charge tiers shown on product pages. Final delivery charges are confirmed and collected separately after order placement.' : 'Configure your store dispatch origin, distance calculation method, and deterministic distance tiers for checkout.' }}"
                :editorial="true"
                :breadcrumbs="[
                    ['label' => 'Dashboard', 'url' => auth()->user()?->can('view-dashboard') ? route('home') : null],
                    ['label' => 'Delivery Charges'],
                ]">
                <x-slot:actions>
                    <button type="button" class="btn btn-primary" id="add-delivery-rate-btn">
                        <i class="bx bx-plus me-1" aria-hidden="true"></i> Add Delivery Charge
                    </button>
                </x-slot:actions>
            </x-admin.page-header>

            @if (session('message'))
                <div class="alert alert-success alert-dismissible fade show mb-4" role="alert">
                    {{ session('message') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            @if ($errors->any())
                <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
                    <strong>Please review the settings below:</strong>
                    <ul class="mb-0 mt-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif

            <div class="row g-3 mb-4">
                <div class="col-6 col-xl-3">
                    <x-admin.stat-card
                        label="Active delivery rates"
                        :value="(string) $activeRateCount"
                        meta="{{ $rates->count() }} total rules configured"
                        icon="bx bx-map-pin"
                        tone="burgundy" />
                </div>
                <div class="col-6 col-xl-3">
                    <x-admin.stat-card
                        label="Max configured distance"
                        :value="$maxDistanceKm !== null ? $maxDistanceKm.' km' : 'Not set'"
                        meta="Addresses beyond max are blocked"
                        icon="bx bx-navigation"
                        tone="gold" />
                </div>
                <div class="col-6 col-xl-3">
                    <x-admin.stat-card
                        label="Minimum delivery fee"
                        :value="$minFeeInr !== null ? '₹'.$minFeeInr : 'Not set'"
                        meta="₹0.00 allowed for free delivery"
                        icon="bx bx-rupee"
                        tone="sage" />
                </div>
                <div class="col-6 col-xl-3">
                    <x-admin.stat-card
                        label="Checkout delivery policy"
                        :value="($manualDeliveryPolicy ?? false) ? 'Manual collection' : ($setting->is_enabled ? 'Automatic' : 'Disabled')"
                        meta="{{ ($manualDeliveryPolicy ?? false) ? 'Informational rates; collected separately' : match($setting->calculation_method) { 'osrm' => 'Road distance (OSRM)', 'google_routes' => 'Road distance (Google Routes)', default => 'Straight-line (Haversine)' } }}"
                        icon="bx bx-radar"
                        :tone="($manualDeliveryPolicy ?? false) ? 'sage' : ($setting->is_enabled ? 'sage' : 'danger')" />
                </div>
            </div>

            @if (($manualDeliveryPolicy ?? false))
                <div class="alert alert-info mb-4" role="status">
                    <div class="d-flex align-items-start gap-2">
                        <i class="bx bx-info-circle fs-5 mt-1" aria-hidden="true"></i>
                        <div>
                            <strong>Manual Delivery Collection Active:</strong>
                            Active rates below are displayed as informational reference tiers in the storefront's <strong>Delivery &amp; returns</strong> section. Checkout does not add automatic delivery charges or require customer map coordinates; delivery fees are confirmed and collected separately after order placement.
                        </div>
                    </div>
                </div>
            @elseif ($coverageGaps !== [])
                <div class="alert alert-warning mb-4" role="alert" id="coverage-gap-warning">
                    <div class="d-flex align-items-start gap-2">
                        <i class="bx bx-error-circle fs-5 mt-1" aria-hidden="true"></i>
                        <div>
                            <strong>Coverage gaps detected in active rules.</strong>
                            Delivery will be unavailable at checkout for distances in these uncovered ranges unless you add or activate a matching rule:
                            <span class="fw-semibold">
                                @foreach ($coverageGaps as $gap)
                                    {{ $gap['from_km'] }}–{{ $gap['to_km'] }} km{{ $loop->last ? '' : ', ' }}
                                @endforeach
                            </span>
                        </div>
                    </div>
                </div>
            @endif

            <div class="row g-4">
                @if (! ($manualDeliveryPolicy ?? false))
                <div class="col-12 col-xl-5">
                    <div class="card h-100">
                        <div class="card-header d-flex align-items-center justify-content-between">
                            <div>
                                <h5 class="card-title mb-1">Dispatch Location &amp; Method</h5>
                                <p class="text-muted small mb-0">Origin coordinates used to calculate customer delivery distance.</p>
                            </div>
                            <span class="badge {{ $setting->is_enabled ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                                {{ $setting->is_enabled ? 'Enabled' : 'Disabled' }}
                            </span>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('delivery_charges.settings.update') }}" id="delivery-settings-form">
                                @csrf
                                @method('PUT')

                                <div class="form-check form-switch mb-3 p-3 rounded border bg-light-subtle">
                                    <input class="form-check-input ms-0 me-2" type="checkbox" role="switch" id="is_enabled" name="is_enabled" value="1" @checked(old('is_enabled', $setting->is_enabled))>
                                    <label class="form-check-label fw-semibold" for="is_enabled">Enable distance-based delivery charge calculation</label>
                                    <div class="form-text mt-1">When disabled, existing configured shipping fallback rules remain active. When enabled, confirmed address coordinates and an active distance tier are required at checkout.</div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label" for="calculation_method">Distance calculation method</label>
                                    <select class="form-select" id="calculation_method" name="calculation_method">
                                        <option value="haversine" @selected(old('calculation_method', $setting->calculation_method) === 'haversine')>Straight-line distance (Haversine formula — Free)</option>
                                        <option value="osrm" @selected(old('calculation_method', $setting->calculation_method) === 'osrm')>Road distance (OSRM routing server{{ $osrmConfigured ? '' : ' — Not configured' }})</option>
                                        <option value="google_routes" @selected(old('calculation_method', $setting->calculation_method) === 'google_routes')>Road distance (Google Routes API{{ $googleRoutesConfigured ? '' : ' — API key missing' }})</option>
                                    </select>
                                    <div class="form-text">Straight-line uses the Haversine formula. Road-distance providers never silently fall back to straight-line if unavailable.</div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label" for="dispatch_name">Dispatch location name</label>
                                    <input type="text" class="form-control" id="dispatch_name" name="dispatch_name" maxlength="120" value="{{ old('dispatch_name', $setting->dispatch_name) }}" placeholder="e.g. Vanthara Atelier Kochi">
                                </div>

                                <div class="mb-3">
                                    <label class="form-label" for="dispatch_address">Complete dispatch address</label>
                                    <textarea class="form-control" id="dispatch_address" name="dispatch_address" rows="2" maxlength="500" placeholder="Street, locality, city, state, PIN code">{{ old('dispatch_address', $setting->dispatch_address) }}</textarea>
                                </div>

                                <div class="row g-2 mb-3">
                                    <div class="col-sm-6">
                                        <label class="form-label" for="dispatch_latitude">Dispatch latitude</label>
                                        <input type="number" step="0.0000001" min="-90" max="90" class="form-control" id="dispatch_latitude" name="dispatch_latitude" value="{{ old('dispatch_latitude', $setting->dispatch_latitude) }}" placeholder="e.g. 9.9312328">
                                    </div>
                                    <div class="col-sm-6">
                                        <label class="form-label" for="dispatch_longitude">Dispatch longitude</label>
                                        <input type="number" step="0.0000001" min="-180" max="180" class="form-control" id="dispatch_longitude" name="dispatch_longitude" value="{{ old('dispatch_longitude', $setting->dispatch_longitude) }}" placeholder="e.g. 76.2673041">
                                    </div>
                                </div>

                                <div class="border rounded p-3 mb-3 bg-light-subtle">
                                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                                        <span class="small fw-semibold"><i class="bx bx-current-location me-1" aria-hidden="true"></i>Dispatch Pin &amp; Coordinate Picker</span>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" id="use-browser-dispatch-location">Use Current Device Location</button>
                                    </div>
                                    <div id="dispatch-coordinate-picker" class="position-relative border rounded bg-white" style="height: 150px; cursor: crosshair; overflow: hidden;" role="button" tabindex="0" aria-label="Interactive dispatch coordinate picker">
                                        <div class="w-100 h-100 d-flex flex-column align-items-center justify-content-center text-muted small px-3 text-center" style="background-image: linear-gradient(to right, rgba(128,11,69,0.06) 1px, transparent 1px), linear-gradient(to bottom, rgba(128,11,69,0.06) 1px, transparent 1px); background-size: 24px 24px;">
                                            <span class="fw-semibold text-dark" id="dispatch-pin-readout">
                                                @if ($setting->hasDispatchCoordinates())
                                                    Pinned: {{ number_format((float) $setting->dispatch_latitude, 6) }}, {{ number_format((float) $setting->dispatch_longitude, 6) }}
                                                @else
                                                    Click anywhere on this grid to pick approximate India coordinates or enter exact lat/lng above
                                                @endif
                                            </span>
                                            <span class="mt-1">Supports manual precision entry up to 7 decimals</span>
                                        </div>
                                        <span id="dispatch-pin-dot" class="position-absolute translate-middle rounded-circle bg-danger border border-white" style="width: 12px; height: 12px; left: 50%; top: 50%; {{ $setting->hasDispatchCoordinates() ? '' : 'display:none;' }}"></span>
                                    </div>
                                    <div id="dispatch-picker-feedback" class="form-text mt-1"></div>
                                </div>

                                <button type="submit" class="btn btn-primary w-100" id="save-delivery-settings-btn">
                                    Save Dispatch &amp; Method Settings
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
                @endif

                <div class="col-12 {{ ($manualDeliveryPolicy ?? false) ? '' : 'col-xl-7' }}">
                    <div class="card h-100">
                        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <div>
                                <h5 class="card-title mb-1">Distance Charge Tiers</h5>
                                <p class="text-muted small mb-0">First tier starting at 0 km includes 0 km. Subsequent tiers use exclusive min (&gt;) and inclusive max (&le;).</p>
                            </div>
                            <div style="min-width: 220px;">
                                <label for="rate-search-input" class="visually-hidden">Search delivery rates</label>
                                <input type="search" class="form-control form-control-sm" id="rate-search-input" placeholder="Search rate name or distance...">
                            </div>
                        </div>
                        <div class="card-body">
                            @if ($rates->isEmpty())
                                <x-admin.empty-state
                                    icon="bx bx-map-alt"
                                    title="No distance delivery rates configured yet"
                                    description="Add distance ranges (for example 0–5 km, 5–10 km) with non-negative INR fees. Overlapping active ranges are automatically prevented." />
                            @else
                                <div class="table-responsive">
                                    <table class="table align-middle mb-0" id="delivery-rates-table">
                                        <thead>
                                            <tr>
                                                <th>Rate name</th>
                                                <th>Min (km)</th>
                                                <th>Max (km)</th>
                                                <th>Charge (INR)</th>
                                                <th>Status</th>
                                                <th class="text-end">Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($rates as $rate)
                                                <tr data-rate-row data-search="{{ strtolower($rate->name.' '.$rate->min_distance_km.' '.$rate->max_distance_km.' '.$rate->charge_inr) }}">
                                                    <td>
                                                        <div class="fw-semibold">{{ $rate->name }}</div>
                                                        <div class="small text-muted">
                                                            {{ $rate->min_distance_m === 0 ? '0' : '> '.$rate->min_distance_km }} to &le; {{ $rate->max_distance_km }} km
                                                        </div>
                                                    </td>
                                                    <td>{{ $rate->min_distance_km }} km</td>
                                                    <td>{{ $rate->max_distance_km }} km</td>
                                                    <td class="fw-semibold">
                                                        @if ($rate->charge_minor === 0)
                                                            <span class="badge bg-success-subtle text-success">₹0.00 (Free)</span>
                                                        @else
                                                            ₹{{ $rate->charge_inr }}
                                                        @endif
                                                    </td>
                                                    <td>
                                                        <div class="form-check form-switch mb-0">
                                                            <input class="form-check-input toggle-rate-status" type="checkbox" role="switch"
                                                                aria-label="Toggle {{ $rate->name }}"
                                                                data-url="{{ route('delivery_charges.status', $rate->id) }}"
                                                                @checked($rate->is_active)>
                                                        </div>
                                                    </td>
                                                    <td class="text-end">
                                                        <button type="button" class="btn btn-sm btn-outline-secondary edit-rate-btn me-1"
                                                            data-id="{{ $rate->id }}"
                                                            data-name="{{ $rate->name }}"
                                                            data-min-km="{{ $rate->min_distance_km }}"
                                                            data-max-km="{{ $rate->max_distance_km }}"
                                                            data-charge-inr="{{ $rate->charge_inr }}"
                                                            data-active="{{ $rate->is_active ? '1' : '0' }}"
                                                            data-url="{{ route('delivery_charges.update', $rate->id) }}">
                                                            Edit
                                                        </button>
                                                        <button type="button" class="btn btn-sm btn-outline-danger delete-rate-btn"
                                                            data-name="{{ $rate->name }}"
                                                            data-url="{{ route('delivery_charges.destroy', $rate->id) }}">
                                                            Delete
                                                        </button>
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
        </div>
    </div>
</div>

<div class="modal fade" id="delivery-rate-modal" tabindex="-1" aria-labelledby="delivery-rate-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="delivery-rate-form" data-store-url="{{ route('delivery_charges.store') }}">
                <div class="modal-header">
                    <h5 class="modal-title" id="delivery-rate-modal-title">Add Delivery Charge Rule</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-danger d-none" id="rate-form-error" role="alert"></div>

                    <div class="mb-3">
                        <label class="form-label" for="rate_name">Rate name</label>
                        <input type="text" class="form-control" id="rate_name" name="name" maxlength="120" required placeholder="e.g. Local Express (0–5 km)">
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label class="form-label" for="rate_min_km">Minimum distance (km)</label>
                            <input type="number" step="0.001" min="0" class="form-control" id="rate_min_km" name="min_distance_km" required placeholder="0">
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="rate_max_km">Maximum distance (km)</label>
                            <input type="number" step="0.001" min="0.001" class="form-control" id="rate_max_km" name="max_distance_km" required placeholder="5">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="rate_charge_inr">Delivery charge (INR)</label>
                        <input type="number" step="0.01" min="0" class="form-control" id="rate_charge_inr" name="charge_inr" required placeholder="20.00">
                        <div class="form-text">Enter 0 for free delivery within this distance range.</div>
                    </div>

                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" id="rate_is_active" name="is_active" value="1" checked>
                        <label class="form-check-label" for="rate_is_active">Active rule</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="save-rate-submit-btn">Save Rate</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('page-scripts')
<script src="{{ asset('assets/js/delivery-charges.js') }}"></script>
@endpush
