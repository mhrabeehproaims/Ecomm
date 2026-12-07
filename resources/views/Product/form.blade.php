@php
    $editing = isset($product);
    $savedVariants = $editing ? $product->variants->map(fn($v) => collect($v->getAttributes())->only(['variant_id','colour_id','size_id','sku','barcode','stock','minimum_stock','mrp','retail','wholesale','special_price','status'])->all())->values()->all() : [];
    $variantRows = old('variants', $savedVariants);
    $variantRows = collect($variantRows)->map(function($row) use ($savedVariants) {
        $saved = collect($savedVariants)->firstWhere('variant_id', $row['variant_id'] ?? null);
        if ($saved) $row['stock'] = $saved['stock'];
        return $row;
    })->all();
    $availableStock = $editing && !$product->variant_inventory && $product->status ? $product->stock : 0;
@endphp
@push('styles')
<link href="{{ asset('assets/libs/select2/css/select2.min.css') }}" rel="stylesheet">
<style>
    .admin-ui .catalogue-form {
        max-width: 1360px;
        margin-inline: auto;
    }

    /* Hero header */
    .admin-ui .catalogue-form .cf-hero {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
        flex-wrap: wrap;
        padding: 24px 28px;
        margin-bottom: 18px;
        border: 1px solid #ead8e0;
        border-radius: 18px;
        background: linear-gradient(115deg, #f7e8ef 0%, #fcf7f4 58%, #ffffff 100%);
        box-shadow: 0 4px 20px rgba(52, 38, 49, 0.04);
    }
    .admin-ui .catalogue-form .cf-eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 4px 11px;
        border-radius: 999px;
        background: rgba(117, 61, 88, 0.1);
        color: var(--admin-primary);
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        margin-bottom: 10px;
    }
    .admin-ui .catalogue-form .cf-eyebrow-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: var(--admin-primary);
    }
    .admin-ui .catalogue-form .cf-hero-title {
        font-size: 25px;
        font-weight: 700;
        letter-spacing: -0.03em;
        color: var(--admin-ink);
        margin-bottom: 4px;
    }
    .admin-ui .catalogue-form .cf-hero-sub {
        color: var(--admin-muted);
        font-size: 13.5px;
        margin-bottom: 0;
    }
    .admin-ui .catalogue-form .cf-hero-actions {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }
    .admin-ui .catalogue-form .cf-mode-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 12px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 600;
        background: #ffffff;
        border: 1px solid var(--admin-border);
        color: #5f4656;
    }
    .admin-ui .catalogue-form .cf-back-btn {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        background: #ffffff;
        border: 1px solid #dfd0d7;
        color: var(--admin-ink);
        border-radius: 10px;
        padding: 9px 15px;
        font-weight: 600;
    }
    .admin-ui .catalogue-form .cf-back-btn:hover {
        background: #f6e9ed;
        border-color: #cda8ba;
        color: var(--admin-primary-dark);
    }

    /* Sticky section jump bar */
    .admin-ui .catalogue-form .cf-nav-wrap {
        position: sticky;
        top: 76px;
        z-index: 25;
        margin-bottom: 22px;
    }
    .admin-ui .catalogue-form .cf-nav {
        display: flex;
        align-items: center;
        gap: 6px;
        overflow-x: auto;
        scrollbar-width: none;
        padding: 8px;
        border-radius: 14px;
        background: rgba(255, 255, 255, 0.94);
        backdrop-filter: blur(10px);
        border: 1px solid var(--admin-border);
        box-shadow: 0 8px 24px rgba(52, 38, 49, 0.06);
    }
    .admin-ui .catalogue-form .cf-nav::-webkit-scrollbar {
        display: none;
    }
    .admin-ui .catalogue-form .cf-nav-link {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        flex-shrink: 0;
        padding: 7px 12px;
        border-radius: 9px;
        font-size: 12.5px;
        font-weight: 600;
        color: #66535f;
        text-decoration: none;
        transition: background 0.15s ease, color 0.15s ease;
    }
    .admin-ui .catalogue-form .cf-nav-link:hover {
        background: #f8eff3;
        color: var(--admin-primary);
    }
    .admin-ui .catalogue-form .cf-nav-link.is-active {
        background: var(--admin-primary);
        color: #ffffff;
    }
    .admin-ui .catalogue-form .cf-nav-num {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 20px;
        height: 20px;
        border-radius: 6px;
        font-size: 11px;
        font-weight: 700;
        background: rgba(117, 61, 88, 0.12);
        color: var(--admin-primary);
    }
    .admin-ui .catalogue-form .cf-nav-link.is-active .cf-nav-num {
        background: rgba(255, 255, 255, 0.22);
        color: #ffffff;
    }

    /* Section cards */
    .admin-ui .catalogue-form .cf-section.card {
        border: 1px solid var(--admin-border);
        border-radius: 16px;
        background: #ffffff;
        box-shadow: 0 4px 20px rgba(52, 38, 49, 0.035);
        margin-bottom: 22px;
        scroll-margin-top: 145px;
        overflow: visible;
    }
    .admin-ui .catalogue-form .cf-card-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        flex-wrap: wrap;
        padding: 18px 24px;
        background: linear-gradient(180deg, #ffffff 0%, #fcf8fa 100%);
        border-bottom: 1px solid var(--admin-border);
        border-radius: 16px 16px 0 0;
    }
    .admin-ui .catalogue-form .cf-header-main {
        display: flex;
        align-items: center;
        gap: 14px;
        min-width: 0;
    }
    .admin-ui .catalogue-form .cf-step-badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
        width: 38px;
        height: 38px;
        border-radius: 11px;
        background: var(--admin-soft);
        color: var(--admin-primary);
        border: 1px solid #ebd2dc;
        font-size: 13px;
        font-weight: 700;
    }
    .admin-ui .catalogue-form .cf-section-title {
        font-size: 16px;
        font-weight: 700;
        color: var(--admin-ink);
        letter-spacing: -0.02em;
    }
    .admin-ui .catalogue-form .cf-section-hint {
        font-size: 12.5px;
        color: var(--admin-muted);
        margin: 2px 0 0;
    }
    .admin-ui .catalogue-form .cf-card-body {
        padding: 24px;
    }

    /* Form controls & Select2 */
    .admin-ui .catalogue-form .form-label {
        font-size: 12.5px;
        font-weight: 600;
        color: #4f3b47;
        margin-bottom: 6px;
    }
    .admin-ui .catalogue-form .form-control,
    .admin-ui .catalogue-form .form-select {
        border: 1px solid #e3d5dc;
        border-radius: 10px;
        min-height: 42px;
        padding: 9px 13px;
        font-size: 13.5px;
        background-color: #ffffff;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .admin-ui .catalogue-form textarea.form-control {
        min-height: 92px;
        line-height: 1.55;
    }
    .admin-ui .catalogue-form .form-control:focus,
    .admin-ui .catalogue-form .form-select:focus {
        border-color: var(--admin-primary);
        box-shadow: 0 0 0 3.5px rgba(117, 61, 88, 0.12);
    }
    .admin-ui .catalogue-form .select2-container {
        max-width: 100%;
    }
    .admin-ui .catalogue-form .select2-container .select2-selection--single,
    .admin-ui .catalogue-form .select2-container--default .select2-selection--multiple {
        min-height: 42px;
        border: 1px solid #e3d5dc;
        border-radius: 10px;
        background: #ffffff;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .admin-ui .catalogue-form .select2-container--default.select2-container--focus .select2-selection--single,
    .admin-ui .catalogue-form .select2-container--default.select2-container--focus .select2-selection--multiple,
    .admin-ui .catalogue-form .select2-container--default.select2-container--open .select2-selection--single,
    .admin-ui .catalogue-form .select2-container--default.select2-container--open .select2-selection--multiple {
        border-color: var(--admin-primary);
        box-shadow: 0 0 0 3.5px rgba(117, 61, 88, 0.12);
    }
    .admin-ui .catalogue-form .select2-container--default .select2-selection--multiple {
        padding: 4px 8px;
    }
    .admin-ui .catalogue-form .select2-container--default .select2-selection--multiple .select2-selection__choice {
        background: var(--admin-soft);
        border: 1px solid #e4c7d4;
        color: #6b3650;
        border-radius: 999px;
        padding: 2px 10px;
        font-size: 12px;
        font-weight: 600;
        margin-top: 4px;
    }
    .admin-ui .catalogue-form .select2-container--default .select2-selection--multiple .select2-selection__choice__remove {
        color: #753d58;
        margin-right: 5px;
        border-right: none;
    }

    /* Sub-panels inside sections */
    .admin-ui .catalogue-form .cf-subpanel {
        background: #fcf8fa;
        border: 1px solid #ede0e6;
        border-radius: 14px;
        padding: 18px 18px 6px;
        margin-top: 6px;
    }
    .admin-ui .catalogue-form .cf-subpanel-title {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #7c6070;
        margin-bottom: 14px;
    }

    /* Wholesale details accordion */
    .admin-ui .catalogue-form .cf-details {
        background: #fcf8fa;
        border: 1px solid #ede0e6;
        border-radius: 14px;
        padding: 14px 18px;
        margin-top: 6px;
    }
    .admin-ui .catalogue-form .cf-details > summary {
        display: flex;
        align-items: center;
        justify-content: space-between;
        cursor: pointer;
        font-weight: 600;
        font-size: 13.5px;
        color: #543b49;
        list-style: none;
        user-select: none;
    }
    .admin-ui .catalogue-form .cf-details > summary::-webkit-details-marker {
        display: none;
    }
    .admin-ui .catalogue-form .cf-details > summary::after {
        content: "";
        width: 9px;
        height: 9px;
        border-right: 2px solid #753d58;
        border-bottom: 2px solid #753d58;
        transform: rotate(45deg);
        transition: transform 0.2s ease;
        margin-right: 4px;
    }
    .admin-ui .catalogue-form .cf-details[open] > summary {
        margin-bottom: 16px;
        padding-bottom: 12px;
        border-bottom: 1px solid #eadbe2;
    }
    .admin-ui .catalogue-form .cf-details[open] > summary::after {
        transform: rotate(-135deg);
    }

    /* Stock KPI pills */
    .admin-ui .catalogue-form .cf-kpi-group {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }
    .admin-ui .catalogue-form .cf-kpi-pill {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 6px 12px;
        border-radius: 999px;
        background: #ffffff;
        border: 1px solid var(--admin-border);
        font-size: 12.5px;
        color: var(--admin-muted);
    }
    .admin-ui .catalogue-form .cf-kpi-pill strong {
        color: var(--admin-ink);
        font-size: 13.5px;
        font-variant-numeric: tabular-nums;
    }
    .admin-ui .catalogue-form .cf-kpi-pill.is-primary {
        background: #f6e9ed;
        border-color: #e4c8d4;
        color: #6b3650;
    }
    .admin-ui .catalogue-form .cf-kpi-pill.is-primary strong {
        color: var(--admin-primary);
    }

    /* Variant generator & bulk toolbar */
    .admin-ui .catalogue-form .cf-generator-box {
        background: linear-gradient(135deg, #fbf4f7 0%, #fcf9f7 100%);
        border: 1px solid #ead8e0;
        border-radius: 14px;
        padding: 18px 20px;
        margin-bottom: 16px;
    }
    .admin-ui .catalogue-form .cf-generate-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-height: 42px;
        border-radius: 10px;
        padding: 9px 18px;
        font-weight: 600;
        width: 100%;
    }
    .admin-ui .catalogue-form .cf-bulk-bar {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        align-items: center;
        padding: 12px 14px;
        margin-bottom: 16px;
        background: #fcf9fb;
        border: 1px solid var(--admin-border);
        border-radius: 12px;
    }
    .admin-ui .catalogue-form .cf-bulk-group {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 6px;
    }
    .admin-ui .catalogue-form .cf-bulk-bar .form-control,
    .admin-ui .catalogue-form .cf-bulk-bar .form-select {
        width: auto;
        min-height: 36px;
        padding: 6px 10px;
        font-size: 12.5px;
        border-radius: 8px;
    }
    .admin-ui .catalogue-form .cf-bulk-bar .btn {
        padding: 7px 12px;
        font-size: 12.5px;
        border-radius: 8px;
        white-space: nowrap;
    }

    /* Variant table */
    .admin-ui .catalogue-form .cf-matrix-wrap {
        border: 1px solid var(--admin-border);
        border-radius: 14px;
        overflow-x: auto;
        background: #ffffff;
    }
    .admin-ui .catalogue-form .variant-matrix {
        margin-bottom: 0;
    }
    .admin-ui .catalogue-form .variant-matrix thead th {
        white-space: nowrap;
        background: #f8eff2;
        color: #6b5361;
        font-size: 10.5px;
        letter-spacing: 0.06em;
        padding: 12px 11px;
    }
    .admin-ui .catalogue-form .variant-matrix tbody td {
        padding: 10px 10px;
        vertical-align: middle;
    }
    .admin-ui .catalogue-form .variant-matrix input.form-control-sm,
    .admin-ui .catalogue-form .variant-matrix select.form-select-sm {
        min-width: 110px;
        min-height: 34px;
        padding: 5px 8px;
        font-size: 12.5px;
        border-radius: 8px;
    }
    .admin-ui .catalogue-form .variant-matrix input[type="number"].form-control-sm {
        min-width: 76px;
    }
    .admin-ui .catalogue-form .variant-matrix select.form-select-sm {
        min-width: 88px;
    }
    .admin-ui .catalogue-form .colour-dot {
        display: inline-block;
        width: 14px;
        height: 14px;
        border-radius: 50%;
        border: 1px solid rgba(52, 38, 49, 0.25);
        margin-right: 7px;
        vertical-align: -2px;
        flex-shrink: 0;
    }
    .admin-ui .catalogue-form .cf-empty-state {
        text-align: center;
        padding: 28px 18px;
        color: var(--admin-muted);
        background: #fdfafb;
        border-top: 1px solid #f0e6eb;
        font-size: 13px;
    }

    /* Images & dropzone */
    .admin-ui .catalogue-form .cf-media-card {
        display: flex;
        flex-direction: column;
        gap: 10px;
        height: 100%;
        padding: 14px;
        border-radius: 14px;
        border: 1px solid var(--admin-border);
        background: #fcf9fb;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .admin-ui .catalogue-form .cf-media-card:hover {
        border-color: #d6b6c5;
        box-shadow: 0 4px 14px rgba(52, 38, 49, 0.05);
    }
    .admin-ui .catalogue-form .cf-media-thumb-wrap {
        display: flex;
        align-items: center;
        gap: 12px;
    }
    .admin-ui .catalogue-form .catalogue-image {
        width: 84px;
        height: 102px;
        object-fit: cover;
        border-radius: 10px;
        border: 1px solid var(--admin-border);
        background: #ffffff;
        flex-shrink: 0;
    }
    .admin-ui .catalogue-form .cf-primary-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 10px;
        border-radius: 999px;
        background: #ffffff;
        border: 1px solid #e2d1da;
        font-size: 12px;
        font-weight: 600;
        color: #5a3e4d;
        cursor: pointer;
    }
    .admin-ui .catalogue-form .cf-remove-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 5px 10px;
        border-radius: 8px;
        background: #fdf2f1;
        border: 1px solid #f0d7d4;
        font-size: 12px;
        font-weight: 600;
        color: #b44d49;
        cursor: pointer;
        width: fit-content;
    }
    .admin-ui .catalogue-form .cf-dropzone {
        position: relative;
        border: 1.5px dashed #cfaec0;
        border-radius: 14px;
        padding: 18px 20px;
        background: #fcf8fa;
        transition: border-color 0.15s ease, background 0.15s ease;
    }
    .admin-ui .catalogue-form .cf-dropzone.is-dragover {
        border-color: var(--admin-primary);
        background: #f6e9ed;
    }
    .admin-ui .catalogue-form .cf-dropzone-head {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-bottom: 12px;
    }
    .admin-ui .catalogue-form .cf-dropzone-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 40px;
        height: 40px;
        border-radius: 11px;
        background: #ffffff;
        border: 1px solid #ead8e0;
        color: var(--admin-primary);
        flex-shrink: 0;
    }
    .admin-ui .catalogue-form .cf-dropzone input[type="file"] {
        min-height: auto;
        padding: 8px 10px;
        background: #ffffff;
        border-radius: 10px;
    }
    .admin-ui .catalogue-form .cf-dropzone input[type="file"]::file-selector-button {
        border: 1px solid #d9bcc9;
        background: var(--admin-soft);
        color: var(--admin-primary-dark);
        border-radius: 8px;
        padding: 6px 12px;
        margin-right: 12px;
        font-size: 12.5px;
        font-weight: 600;
        cursor: pointer;
    }

    /* Sticky bottom save bar */
    .admin-ui .catalogue-form .cf-submit-bar {
        position: sticky;
        bottom: 14px;
        z-index: 25;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        flex-wrap: wrap;
        padding: 14px 20px;
        margin-bottom: 24px;
        border-radius: 16px;
        background: rgba(255, 255, 255, 0.96);
        backdrop-filter: blur(10px);
        border: 1px solid #e4d4dc;
        box-shadow: 0 12px 34px rgba(43, 30, 40, 0.11);
    }
    .admin-ui .catalogue-form .cf-submit-hint {
        display: flex;
        align-items: center;
        gap: 9px;
        font-size: 13px;
        color: var(--admin-muted);
    }
    .admin-ui .catalogue-form .cf-submit-actions {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-left: auto;
    }
    .admin-ui .catalogue-form #save-product {
        min-height: 42px;
        border-radius: 10px;
        font-weight: 600;
        padding-inline: 26px;
    }

    /* Stock adjustment rows */
    .admin-ui .catalogue-form .cf-adjust-row {
        padding: 14px 16px;
        border-radius: 12px;
        border: 1px solid var(--admin-border);
        background: #fcf9fb;
        margin-bottom: 10px;
    }

    @media (max-width: 767.98px) {
        .admin-ui .catalogue-form .cf-hero {
            padding: 18px;
        }
        .admin-ui .catalogue-form .cf-hero-title {
            font-size: 21px;
        }
        .admin-ui .catalogue-form .cf-nav-wrap {
            position: static;
        }
        .admin-ui .catalogue-form .cf-card-header {
            padding: 15px 16px;
        }
        .admin-ui .catalogue-form .cf-card-body {
            padding: 16px;
        }
        .admin-ui .catalogue-form .cf-generator-box,
        .admin-ui .catalogue-form .cf-subpanel {
            padding: 14px;
        }
        .admin-ui .catalogue-form .cf-submit-bar {
            position: static;
            padding: 14px 16px;
        }
        .admin-ui .catalogue-form .cf-submit-actions {
            width: 100%;
            justify-content: space-between;
        }
        .admin-ui .catalogue-form .cf-bulk-group {
            width: 100%;
        }
        .admin-ui .catalogue-form .cf-bulk-group .form-control,
        .admin-ui .catalogue-form .cf-bulk-group .form-select {
            max-width: none !important;
            flex: 1 1 120px;
        }
    }
</style>
@endpush
<div class="main-content"><div class="page-content"><div class="container-fluid catalogue-form">
    <div class="cf-hero">
        <div>
            <div class="cf-eyebrow">
                <span class="cf-eyebrow-dot" aria-hidden="true"></span>
                <span>{{ $editing ? 'Edit style' : 'New catalogue entry' }}</span>
            </div>
            <h4 class="cf-hero-title">{{ $editing ? 'Edit clothing product' : 'Create clothing product' }}</h4>
            <p class="cf-hero-sub">One style, with inventory for every sellable combination.</p>
        </div>
        <div class="cf-hero-actions">
            @if($editing)
                <span class="cf-mode-pill">{{ $product->variant_inventory ? 'Variant inventory' : 'Legacy inventory' }}</span>
            @endif
            <a class="btn cf-back-btn" href="{{ route('products.index') }}">
                <i class="bx bx-arrow-back" aria-hidden="true"></i>
                <span>All products</span>
            </a>
        </div>
    </div>

    <nav class="cf-nav-wrap" aria-label="Product form sections">
        <div class="cf-nav">
            <a class="cf-nav-link is-active" href="#section-general"><span class="cf-nav-num">1</span><span>General</span></a>
            <a class="cf-nav-link" href="#section-specs"><span class="cf-nav-num">2</span><span>Specifications</span></a>
            <a class="cf-nav-link" href="#section-pricing"><span class="cf-nav-num">3</span><span>Pricing &amp; Tax</span></a>
            <a class="cf-nav-link" href="#section-variants"><span class="cf-nav-num">4</span><span>Variants</span></a>
            <a class="cf-nav-link" href="#section-images"><span class="cf-nav-num">5</span><span>Images</span></a>
            <a class="cf-nav-link" href="#section-description"><span class="cf-nav-num">6</span><span>Description</span></a>
            <a class="cf-nav-link" href="#section-shipping"><span class="cf-nav-num">7</span><span>Shipping</span></a>
            <a class="cf-nav-link" href="#section-seo"><span class="cf-nav-num">8</span><span>SEO</span></a>
            @if($editing && $product->variant_inventory)
                <a class="cf-nav-link" href="#section-stock-adjust"><span class="cf-nav-num">9</span><span>Stock Adjustments</span></a>
            @endif
        </div>
    </nav>

    @if(session('message'))<div class="alert alert-success">{{ session('message') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert"><strong>Please correct the following:</strong><ul class="mb-0 mt-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @if($editing && !$product->variant_inventory)<div class="alert alert-warning">This product uses legacy inventory. Run the documented catalogue cutover before adding variants. Metadata can be edited safely.</div>@endif

    <form id="clothing-product-form" method="POST" action="{{ $editing ? route('products.update', $product) : route('products.store') }}" enctype="multipart/form-data">
        @csrf @if($editing) @method('PUT') @endif

        <div class="card cf-section" id="section-general">
            <div class="card-header cf-card-header">
                <div class="cf-header-main">
                    <span class="cf-step-badge">01</span>
                    <div>
                        <h5 class="mb-0 cf-section-title">1. General Information</h5>
                        <p class="cf-section-hint">Core product identity, visibility status, and taxonomy placement.</p>
                    </div>
                </div>
            </div>
            <div class="card-body cf-card-body">
                <div class="row">
                    @include('Product.field', ['name'=>'product_name','label'=>'Product name','value'=>$product?->product_name ?? '', 'column'=>'col-md-6', 'placeholder'=>'e.g., Linen Relaxed Collar Shirt'])
                    @include('Product.field', ['name'=>'style_code','label'=>'Style code','value'=>$product?->style_code ?? '', 'placeholder'=>'e.g., VNT-SH-104'])
                    @include('Product.field', ['name'=>'status','label'=>'Status','options'=>[1=>'Active',0=>'Inactive'],'value'=>$product?->status ?? 1])
                    @include('Product.field', ['name'=>'category','label'=>'Category','options'=>$categories->pluck('categ_name','categ_id'),'value'=>$product?->category_id ?? ''])
                    @include('Product.field', ['name'=>'subcategory','label'=>'Subcategory','options'=>$subcategories->pluck('subCat_name','subCat_id'),'value'=>$product?->sub_category_id ?? ''])
                    @include('Product.field', ['name'=>'product_brand','label'=>'Brand','options'=>$brands->pluck('brand_name','brand_id'),'value'=>$product?->brand_id ?? ''])
                    @include('Product.field', ['name'=>'target_group_id','label'=>'Target group','options'=>($masters['target-groups'] ?? collect())->pluck('name','id'),'value'=>$product?->target_group_id ?? ''])
                </div>
            </div>
        </div>

        <div class="card cf-section" id="section-specs">
            <div class="card-header cf-card-header">
                <div class="cf-header-main">
                    <span class="cf-step-badge">02</span>
                    <div>
                        <h5 class="mb-0 cf-section-title">2. Clothing Specifications</h5>
                        <p class="cf-section-hint">Fabric, silhouette attributes, size chart alignment, and garment measurements.</p>
                    </div>
                </div>
            </div>
            <div class="card-body cf-card-body">
                <div class="row">
                    @foreach(\App\Models\ClothingMaster::PRODUCT_FIELDS as $field=>$kind)
                        @continue($field === 'target_group_id')
                        @include('Product.field', ['name'=>$field,'label'=>\App\Models\ClothingMaster::KINDS[$kind],'options'=>($masters[$kind] ?? collect())->pluck('name','id'),'value'=>$product?->{$field} ?? '', 'spec'=>$field])
                    @endforeach
                    @include('Product.field', ['name'=>'size_chart_id','label'=>'Size chart','options'=>$sizeCharts->pluck('name','id'),'value'=>$product?->size_chart_id ?? ''])
                    @include('Product.field', ['name'=>'material_composition','label'=>'Material composition','value'=>$product?->material_composition ?? '', 'spec'=>'material_composition', 'placeholder'=>'e.g., 100% Organic Cotton'])
                </div>
                <div class="cf-subpanel">
                    <div class="cf-subpanel-title">
                        <i class="bx bx-ruler" aria-hidden="true"></i>
                        <span>Garment measurements (include unit)</span>
                    </div>
                    <div class="row">
                        @foreach(['waist','rise','inseam','length'] as $field)
                        <div class="col-md-3 col-sm-6 mb-3" data-clothing-field="clothing_specs.{{ $field }}">
                            <label class="form-label" for="spec-{{ $field }}">{{ ucfirst($field) }} (include unit)</label>
                            <input class="form-control" id="spec-{{ $field }}" name="clothing_specs[{{ $field }}]" value="{{ old('clothing_specs.'.$field, $product?->clothing_specs[$field] ?? '') }}" placeholder="e.g., 32 in">
                        </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div class="card cf-section" id="section-pricing">
            <div class="card-header cf-card-header">
                <div class="cf-header-main">
                    <span class="cf-step-badge">03</span>
                    <div>
                        <h5 class="mb-0 cf-section-title">3. Pricing &amp; Tax</h5>
                        <p class="cf-section-hint">Base tax-inclusive pricing, primary checkout price tier, and GST classification.</p>
                    </div>
                </div>
            </div>
            <div class="card-body cf-card-body">
                <div class="row">
                    @foreach(['product_mrp'=>['MRP','mrp'],'retail_price'=>['Retail price','retail'],'special_price'=>['Special price','special_price']] as $input=>$config)
                        @include('Product.field', ['name'=>$input,'label'=>$config[0],'value'=>$product?->{$config[1]} ?? '', 'type'=>'number', 'placeholder'=>'0.00'])
                    @endforeach
                    @include('Product.field', ['name'=>'primary_price','label'=>'Primary price','options'=>['mrp'=>'MRP','retail'=>'Retail','wholesale'=>'Wholesale','special_price'=>'Special price'],'value'=>$product?->primary_price ?? 'mrp'])
                    @include('Product.field', ['name'=>'tax_schedule','label'=>'Tax schedule','options'=>$taxSchedules->pluck('tax_name','tax_id'),'value'=>$product?->tax_schedule_id ?? ''])
                    @include('Product.field', ['name'=>'hsn_code','label'=>'HSN code','value'=>$product?->hsn_code ?? '', 'placeholder'=>'e.g., 620520'])
                </div>
                <details class="cf-details">
                    <summary>Wholesale &amp; discount settings</summary>
                    <div class="row">
                        @include('Product.field', ['name'=>'wholesale_price','label'=>'Wholesale price','value'=>$product?->wholesale ?? '', 'type'=>'number', 'placeholder'=>'0.00'])
                        @include('Product.field', ['name'=>'discount_type','label'=>'Discount type','options'=>['rupee'=>'Rupees','percentage'=>'Percentage'],'value'=>$product?->discount_type ?? ''])
                        @include('Product.field', ['name'=>'product_discount','label'=>'Discount value','value'=>$product?->discount ?? '', 'type'=>'number', 'placeholder'=>'0.00'])
                        <p class="text-muted small mb-0">Checkout retains the existing inclusive-price, active-offer and coupon rules. Discount metadata is not applied a second time.</p>
                    </div>
                </details>
            </div>
        </div>

        <div class="card cf-section" id="section-variants">
            <div class="card-header cf-card-header">
                <div class="cf-header-main">
                    <span class="cf-step-badge">04</span>
                    <div>
                        <h5 class="mb-0 cf-section-title">4. Colours, Sizes &amp; Variants</h5>
                        <p class="cf-section-hint">Generate colour-size SKU combinations and manage per-variant pricing &amp; stock.</p>
                    </div>
                </div>
                <div class="cf-kpi-group">
                    <span class="cf-kpi-pill is-primary">Available <strong id="variant-available">{{ $availableStock }}</strong></span>
                    <span class="cf-kpi-pill">Total stock <strong id="variant-total">{{ $product?->stock ?? 0 }}</strong></span>
                </div>
            </div>
            <div class="card-body cf-card-body">
                @if(!$editing || $product->variant_inventory)
                <div class="cf-generator-box">
                    <div class="row align-items-end">
                        <div class="col-md-4 mb-3 mb-md-0">
                            <label for="variant-colours" class="form-label">Colours</label>
                            <select id="variant-colours" class="form-select" multiple>@foreach($masters['colours'] ?? [] as $colour)<option value="{{ $colour->id }}" data-hex="{{ $colour->hex }}">{{ $colour->name }}</option>@endforeach</select>
                        </div>
                        <div class="col-md-4 mb-3 mb-md-0">
                            <label for="variant-sizes" class="form-label">Sizes</label>
                            <select id="variant-sizes" class="form-select" multiple>@foreach($sizes as $size)<option value="{{ $size->size_id }}" data-group="{{ $size->size_group_id }}">{{ $size->size_name }}</option>@endforeach</select>
                        </div>
                        <div class="col-md-4">
                            <button type="button" class="btn btn-primary cf-generate-btn" id="generate-variants">
                                <i class="bx bx-grid-alt" aria-hidden="true"></i>
                                <span>Generate Variants</span>
                            </button>
                        </div>
                    </div>
                    <p class="text-muted small mb-0 mt-3">Choose colours and sizes, then generate combinations. Empty selections create a default variant. Regeneration preserves existing rows. Total includes inactive variants; saved stock changes use the adjustments below.</p>
                </div>

                <div class="cf-bulk-bar">
                    <div class="cf-bulk-group">
                        <input type="number" min="0" step="1" id="bulk-stock" placeholder="New variants: opening stock" class="form-control" style="max-width:210px">
                        <button type="button" class="btn btn-light" data-bulk="opening_stock">Apply opening stock</button>
                    </div>
                    <div class="cf-bulk-group">
                        <input type="number" min="0" step="1" id="bulk-minimum" placeholder="Minimum stock" class="form-control" style="max-width:150px">
                        <button type="button" class="btn btn-light" data-bulk="minimum_stock">Apply minimum</button>
                    </div>
                    <div class="cf-bulk-group">
                        <select id="bulk-price-field" class="form-select" style="max-width:150px">@foreach(['mrp','retail','wholesale','special_price'] as $price)<option value="{{ $price }}">{{ ucfirst(str_replace('_',' ',$price)) }}</option>@endforeach</select>
                        <input type="number" min="0" step="0.01" id="bulk-price" placeholder="Inherit if empty" class="form-control" style="max-width:150px">
                        <button type="button" id="bulk-price-apply" class="btn btn-light">Apply price override</button>
                    </div>
                </div>

                <div class="cf-matrix-wrap table-responsive">
                    <table class="table variant-matrix">
                        <thead><tr><th>Colour / Size</th><th>SKU</th><th>Barcode</th><th>Stock</th><th>Minimum</th><th>MRP</th><th>Retail</th><th>Wholesale</th><th>Special</th><th>Status</th><th></th></tr></thead>
                        <tbody id="variant-rows"></tbody>
                    </table>
                    <div id="variant-empty" class="cf-empty-state">No variants generated yet. Select colours and sizes above and click <strong>Generate Variants</strong>.</div>
                </div>
                @else
                <div class="alert alert-light border mb-0">Available legacy stock: <strong>{{ $product->stock }}</strong>. Use Stock Management for adjustments.</div>
                @endif
            </div>
        </div>

        <div class="card cf-section" id="section-images">
            <div class="card-header cf-card-header">
                <div class="cf-header-main">
                    <span class="cf-step-badge">05</span>
                    <div>
                        <h5 class="mb-0 cf-section-title">5. Product Images</h5>
                        <p class="cf-section-hint">JPEG, PNG or WebP (max 5 MB each). Colour-tagged images apply across sizes.</p>
                    </div>
                </div>
            </div>
            <div class="card-body cf-card-body">
                @if(($product?->images ?? collect())->isNotEmpty())
                <div class="row g-3 mb-4">
                    @foreach($product->images as $i=>$image)
                    <div class="col-md-4 col-sm-6">
                        <div class="cf-media-card">
                            <input type="hidden" name="images_meta[{{ $i }}][image_id]" value="{{ $image->image_id }}">
                            <div class="cf-media-thumb-wrap">
                                <img class="catalogue-image" src="{{ $image->image_url }}" alt="{{ $image->alt_text }}">
                                <div class="d-flex flex-column gap-2 min-w-0">
                                    <label class="cf-primary-pill">
                                        <input type="radio" class="form-check-input mt-0" name="primary_image_id" value="{{ $image->image_id }}" @checked(old('primary_image_id', $image->is_primary ? $image->image_id : null) == $image->image_id)>
                                        <span>Primary image</span>
                                    </label>
                                    <label class="cf-remove-pill">
                                        <input type="checkbox" class="form-check-input mt-0" name="remove_images[]" value="{{ $image->image_id }}" @checked(in_array($image->image_id,old('remove_images',[])))>
                                        <span>Remove image</span>
                                    </label>
                                </div>
                            </div>
                            <div>
                                <label class="form-label">Alt text</label>
                                <input class="form-control" name="images_meta[{{ $i }}][alt_text]" value="{{ old('images_meta.'.$i.'.alt_text', $image->alt_text) }}">
                            </div>
                            <div class="row g-2">
                                <div class="col-8">
                                    <label class="form-label">Colour</label>
                                    <select class="form-select" name="images_meta[{{ $i }}][colour_id]"><option value="">Parent gallery</option>@foreach(($masters['colours'] ?? collect())->merge($product?->images->pluck('colour')->filter() ?? collect())->unique('id') as $colour)<option value="{{ $colour->id }}" @selected(old('images_meta.'.$i.'.colour_id',$image->colour_id)==$colour->id)>{{ $colour->name }}</option>@endforeach</select>
                                </div>
                                <div class="col-4">
                                    <label class="form-label">Order</label>
                                    <input class="form-control" type="number" min="0" name="images_meta[{{ $i }}][display_order]" value="{{ old('images_meta.'.$i.'.display_order',$image->display_order) }}">
                                </div>
                            </div>
                        </div>
                    </div>
                    @endforeach
                </div>
                @endif

                <div class="cf-dropzone" data-dropzone="product_images">
                    <div class="cf-dropzone-head">
                        <span class="cf-dropzone-icon"><i class="bx bx-cloud-upload fs-4" aria-hidden="true"></i></span>
                        <div>
                            <label class="form-label mb-0 d-block" for="product_images">Add gallery images</label>
                            <small class="text-muted">Upload multiple product shots and assign colour tags or alt text below.</small>
                        </div>
                    </div>
                    <input type="file" id="product_images" name="product_images[]" accept="image/jpeg,image/png,image/webp" multiple class="form-control">
                </div>
                <div id="new-image-previews" class="row g-3 mt-2"></div>
            </div>
        </div>

        <div class="card cf-section" id="section-description">
            <div class="card-header cf-card-header">
                <div class="cf-header-main">
                    <span class="cf-step-badge">06</span>
                    <div>
                        <h5 class="mb-0 cf-section-title">6. Description &amp; Care Instructions</h5>
                        <p class="cf-section-hint">Editorial story, key garment highlights, care guidelines, and provenance.</p>
                    </div>
                </div>
            </div>
            <div class="card-body cf-card-body">
                <div class="row">
                    @include('Product.field', ['name'=>'product_desc','label'=>'Description','value'=>$product?->description ?? '', 'type'=>'textarea','column'=>'col-md-6', 'placeholder'=>'Describe silhouette, drape, and styling details...'])
                    @include('Product.field', ['name'=>'product_highlights','label'=>'Product Highlights','value'=>$product?->product_highlights ?? $product?->health_benefit ?? '', 'type'=>'textarea','column'=>'col-md-6', 'placeholder'=>'Key fabric features, pockets, breathability...'])
                    @include('Product.field', ['name'=>'care_instructions','label'=>'Wash and care instructions','value'=>$product?->care_instructions ?? '', 'type'=>'textarea','column'=>'col-md-6', 'placeholder'=>'e.g., Cold gentle machine wash, line dry in shade'])
                    @include('Product.field', ['name'=>'country_of_origin','label'=>'Country of origin','value'=>$product?->country_of_origin ?? '', 'placeholder'=>'e.g., India'])
                    @include('Product.field', ['name'=>'manufacturer_information','label'=>'Manufacturer information (optional)','value'=>$product?->manufacturer_information ?? '', 'type'=>'textarea', 'placeholder'=>'Manufacturer / packer name and address'])
                </div>
                @if(($product?->descriptionImages ?? collect())->isNotEmpty())
                <div class="row g-3 mb-3">
                    @foreach($product->descriptionImages as $image)
                    <div class="col-auto">
                        <div class="cf-media-card p-2">
                            <img class="catalogue-image" src="{{ asset('storage/'.$image->image_name) }}" alt="Description image">
                            <label class="cf-remove-pill"><input type="checkbox" class="form-check-input mt-0" name="remove_description_images[]" value="{{ $image->id }}" @checked(in_array($image->id,old('remove_description_images',[])))><span>Remove</span></label>
                        </div>
                    </div>
                    @endforeach
                </div>
                @endif
                <div class="cf-dropzone" data-dropzone="desc_images">
                    <div class="cf-dropzone-head">
                        <span class="cf-dropzone-icon"><i class="bx bx-image-add fs-4" aria-hidden="true"></i></span>
                        <div>
                            <label class="form-label mb-0 d-block" for="desc_images">Description images</label>
                            <small class="text-muted">Optional close-ups, lookbook details, or fabric texture shots.</small>
                        </div>
                    </div>
                    <input type="file" class="form-control" id="desc_images" name="desc_images[]" accept="image/jpeg,image/png,image/webp" multiple>
                </div>
                <div id="description-previews" class="row g-3 mt-2"></div>
            </div>
        </div>

        <div class="card cf-section" id="section-shipping">
            <div class="card-header cf-card-header">
                <div class="cf-header-main">
                    <span class="cf-step-badge">07</span>
                    <div>
                        <h5 class="mb-0 cf-section-title">7. Shipping &amp; Packaging</h5>
                        <p class="cf-section-hint">Unit of sale, parcel weight, packaging type, and outer box dimensions.</p>
                    </div>
                </div>
            </div>
            <div class="card-body cf-card-body">
                <div class="row">
                    @include('Product.field', ['name'=>'product_unit','label'=>'Product unit','options'=>$units->pluck('unit_name','unit_id'),'value'=>$editing ? $product->unit_id : $units->first(fn($u)=>strcasecmp($u->unit_name,'Pieces')===0)?->unit_id])
                    @include('Product.field', ['name'=>'package_type','label'=>'Package type','options'=>$package_types->pluck('package_type','package_id'),'value'=>$product?->package_type_id ?? ''])
                    @include('Product.field', ['name'=>'package_weight','label'=>'Package weight','value'=>$product?->package_weight ?? '', 'type'=>'number', 'placeholder'=>'0.00'])
                    @include('Product.field', ['name'=>'product_weight','label'=>'Weight unit','options'=>$weights->pluck('weight_name','weight_id'),'value'=>$product?->weight_id ?? ''])
                </div>
                <div class="cf-subpanel">
                    <div class="cf-subpanel-title">
                        <i class="bx bx-package" aria-hidden="true"></i>
                        <span>Package dimensions</span>
                    </div>
                    <div class="row">
                        @foreach(['length','width','height'] as $dim)
                        <div class="col-md-3 col-6 mb-3">
                            <label class="form-label" for="dimension-{{ $dim }}">{{ ucfirst($dim) }}</label>
                            <input type="number" min="0" step="0.01" class="form-control" id="dimension-{{ $dim }}" name="package_dimensions[{{ $dim }}]" value="{{ old('package_dimensions.'.$dim,$product?->package_dimensions[$dim] ?? '') }}" placeholder="0.00">
                        </div>
                        @endforeach
                        <div class="col-md-3 col-6 mb-3">
                            <label class="form-label" for="dimension-unit">Dimension unit</label>
                            <select id="dimension-unit" name="package_dimensions[unit]" class="form-select">@foreach(['cm','inches'] as $unit)<option @selected(old('package_dimensions.unit',$product?->package_dimensions['unit'] ?? 'cm')===$unit)>{{ $unit }}</option>@endforeach</select>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card cf-section" id="section-seo">
            <div class="card-header cf-card-header">
                <div class="cf-header-main">
                    <span class="cf-step-badge">08</span>
                    <div>
                        <h5 class="mb-0 cf-section-title">8. SEO Information</h5>
                        <p class="cf-section-hint">Search-friendly URL slug, metadata, and canonical reference.</p>
                    </div>
                </div>
            </div>
            <div class="card-body cf-card-body">
                <div class="row">
                    @include('Product.field', ['name'=>'slug','label'=>'Stable URL slug','value'=>$product?->slug ?? '', 'placeholder'=>'auto-generated-from-product-name'])
                    @include('Product.field', ['name'=>'meta_title','label'=>'Meta title','value'=>$product?->meta_title ?? '', 'placeholder'=>'SEO page title'])
                    @include('Product.field', ['name'=>'canonical_url','label'=>'Canonical product URL','value'=>$product?->canonical_url ?? '', 'type'=>'url', 'placeholder'=>'https://...'])
                    @include('Product.field', ['name'=>'meta_description','label'=>'Meta description','value'=>$product?->meta_description ?? '', 'type'=>'textarea','column'=>'col-12', 'placeholder'=>'Concise summary for search engines...'])
                </div>
            </div>
        </div>

        <div class="cf-submit-bar">
            <div class="cf-submit-hint">
                <i class="bx bx-check-shield fs-5 text-primary" aria-hidden="true"></i>
                <span>{{ $editing ? 'Variant IDs and existing stock are preserved on save.' : 'Review variants, pricing, and images before creating.' }}</span>
            </div>
            <div class="cf-submit-actions">
                <a class="btn btn-light" href="{{ route('products.index') }}">Cancel</a>
                <button type="submit" class="btn btn-primary" id="save-product">{{ $editing ? 'Save product' : 'Create product' }}</button>
            </div>
        </div>
    </form>

    @if($editing && $product->variant_inventory)
    <div class="card cf-section" id="section-stock-adjust">
        <div class="card-header cf-card-header">
            <div class="cf-header-main">
                <span class="cf-step-badge">09</span>
                <div>
                    <h5 class="mb-0 cf-section-title">Authorized stock adjustments</h5>
                    <p class="cf-section-hint">Enter a signed quantity (+ additions, − deductions), with a reason. Repeated submissions are applied once.</p>
                </div>
            </div>
        </div>
        <div class="card-body cf-card-body">
            @foreach($product->variants as $variant)
            <form method="POST" action="{{ route('variants.adjust', [$product,$variant->variant_id]) }}" class="cf-adjust-row row g-2 align-items-center">
                @csrf
                <input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}">
                <div class="col-md-4">
                    <div class="fw-semibold text-dark">{{ $variant->sku }}</div>
                    <div class="small text-muted">{{ $variant->colour?->name ?? 'Default colour' }} / {{ $variant->size?->size_name ?? 'Default size' }} · <strong>{{ $variant->stock }}</strong> available</div>
                </div>
                <div class="col-md-2"><input class="form-control" type="number" name="delta" required placeholder="± quantity" aria-label="Quantity adjustment for {{ $variant->sku }}"></div>
                <div class="col-md-4"><input class="form-control" name="reason" required minlength="5" placeholder="Adjustment / approved restock reason" aria-label="Reason for {{ $variant->sku }}"></div>
                <div class="col-md-2 d-grid"><button class="btn btn-outline-primary">Adjust stock</button></div>
            </form>
            @endforeach
        </div>
    </div>
    @endif
</div></div><x-footer /></div>
@push('page-scripts')
<script src="{{ asset('assets/libs/select2/js/select2.min.js') }}"></script>
<script>window.clothingProductForm = {{ \Illuminate\Support\Js::from(['variants'=>$variantRows,'sizes'=>$sizes->map(fn($s)=>['id'=>$s->size_id,'name'=>$s->size_name,'group'=>$s->size_group_id]),'savedSizes'=>$editing ? $product->variants->pluck('size')->filter()->unique('size_id')->map(fn($s)=>['id'=>$s->size_id,'name'=>$s->size_name,'group'=>$s->size_group_id])->values() : [],'colours'=>$masters['colours'] ?? [],'savedColours'=>$editing ? $product->variants->pluck('colour')->filter()->unique('id')->values() : [],'categories'=>$categories->map(fn($c)=>['id'=>$c->categ_id,'fields'=>$c->clothing_fields]),'subcategories'=>$subcategories,'charts'=>$sizeCharts]) }};</script>
<script src="{{ asset('assets/js/clothing-product-form.js') }}"></script>
@endpush
