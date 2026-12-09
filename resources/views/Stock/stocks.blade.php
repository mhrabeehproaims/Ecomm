@extends('layouts.app')
@push('styles')
    <link href="{{ asset('assets/libs/select2/css/select2.min.css') }}" rel="stylesheet" type="text/css" />
    <link rel="stylesheet" href="{{ asset('assets/css/upload_product_image.css') }}">
@endpush
@section('title', 'Inventory & Stock | Vanthara')
@section('page_title', 'Inventory & Stock')
@section('topbar_kicker', 'Commerce')

@section('content')
    @php
        $totalProductsCount = $products->count();
        $totalUnitsAvailable = (int) $products->sum('stock');
        $lowVariantsCount = $products->sum(fn ($p) => $p->variants->where('status', true)->filter(fn ($v) => $v->stock > 0 && $v->stock <= $v->minimum_stock)->count());
        $oosVariantsCount = $products->sum(fn ($p) => $p->variants->where('status', true)->filter(fn ($v) => $v->stock <= 0)->count());
    @endphp
    <div class="main-content">
        <div class="page-content">
            <div class="container-fluid">

                <x-admin.page-header
                    eyebrow="Commerce · Inventory"
                    title="Inventory & Stock Control"
                    subtitle="Monitor product aggregates, variant stock health, and ledger adjustments."
                    :editorial="true"
                    :breadcrumbs="[
                        ['label' => 'Dashboard', 'url' => auth()->user()?->can('view-dashboard') ? route('home') : null],
                        ['label' => 'Inventory'],
                    ]" />

                <div class="row g-3 mb-4">
                    <div class="col-6 col-xl-3">
                        <x-admin.stat-card label="Tracked Products" :value="number_format($totalProductsCount)" icon="bx bx-box" tone="burgundy" />
                    </div>
                    <div class="col-6 col-xl-3">
                        <x-admin.stat-card label="Total Units" :value="number_format($totalUnitsAvailable)" icon="bx bx-archive" tone="sage" />
                    </div>
                    <div class="col-6 col-xl-3">
                        <x-admin.stat-card label="Low-Stock Variants" :value="number_format($lowVariantsCount)" icon="bx bx-error" tone="gold" />
                    </div>
                    <div class="col-6 col-xl-3">
                        <x-admin.stat-card label="Out-of-Stock Variants" :value="number_format($oosVariantsCount)" icon="bx bx-x-circle" tone="danger" />
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-body">
                        <form action="{{ route('stocks.index') }}" method="GET" class="row g-3 align-items-end">
                            <div class="col-md-3">
                                <label for="category" class="form-label">Category</label>
                                <select class="form-select select2" id="category" name="category" required>
                                    <option value="" selected>All categories</option>
                                    @foreach ($categories as $category)
                                        <option value="{{ $category->categ_id ?? '' }}" {{ request('category') == $category->categ_id ? 'selected' : '' }}>
                                            {{ $category->categ_name ?? '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label for="subcategory" class="form-label">Subcategory</label>
                                <select id="subcategory" name="subcategory" class="form-select select2">
                                    <option selected value="">All subcategories</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label for="product_name" class="form-label">Product</label>
                                <select id="product_name" name="product_name" class="form-select select2">
                                    <option selected value="">All products</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label for="brand_name" class="form-label">Brand</label>
                                <select id="brand_name" name="brand_name" class="form-select select2">
                                    <option selected value="">All brands</option>
                                    @foreach ($brands as $brand)
                                        <option value="{{ $brand->brand_id ?? '' }}" {{ request('brand_name') == $brand->brand_id ? 'selected' : '' }}>
                                            {{ $brand->brand_name ?? '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-3 d-flex gap-2">
                                <button type="submit" class="btn btn-primary">Filter</button>
                                <a href="{{ route('stocks.index') }}" class="btn btn-light">Clear</a>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card">
                    <div class="card-body">
                        @if ($products->isEmpty())
                            <x-admin.empty-state
                                icon="bx bx-archive"
                                title="No inventory records matched"
                                description="Clear active filters or add products with opening stock." />
                        @else
                            <div class="table-responsive">
                                <table id="datatable" class="table table-bordered align-middle w-100">
                                    <thead>
                                        <tr>
                                            <th class="text-center">#</th>
                                            <th>Product &amp; Variant Breakdown</th>
                                            <th>Category</th>
                                            <th>Subcategory</th>
                                            <th class="text-center">Available Stock</th>
                                            <th class="text-end">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($products as $product)
                                            @php
                                                $isLowParent = ($product->stock ?? 0) <= ($product->minimum_stock ?? 0);
                                            @endphp
                                            <tr>
                                                <td class="text-center text-muted">{{ $loop->iteration }}</td>
                                                <td>
                                                    <div class="fw-semibold mb-1">{{ $product->product_name }}</div>
                                                    @if ($product->variants->isNotEmpty())
                                                        <div class="d-flex flex-column gap-1">
                                                            @foreach ($product->variants as $variant)
                                                                @php
                                                                    $vTone = $variant->stock <= 0 ? 'danger' : ($variant->stock <= $variant->minimum_stock ? 'gold' : 'sage');
                                                                @endphp
                                                                <div class="d-flex flex-wrap align-items-center gap-2 small">
                                                                    <code>{{ $variant->sku }}</code>
                                                                    @if ($variant->colour && preg_match('/^#[0-9a-fA-F]{6}$/', $variant->colour->hex ?? ''))
                                                                        <span class="va-swatch-dot" style="background:{{ $variant->colour->hex }}"></span>
                                                                    @endif
                                                                    <span class="text-muted">{{ trim(($variant->colour?->name ?? '') . ' / ' . ($variant->size?->size_name ?? ''), ' /') ?: 'Default' }}</span>
                                                                    <x-admin.status-badge :label="$variant->stock . ' avail.'" :tone="$vTone" />
                                                                </div>
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                </td>
                                                <td>{{ $product->category?->categ_name ?? '—' }}</td>
                                                <td class="text-muted">{{ optional($product->subCategory)->subCat_name ?? '—' }}</td>
                                                <td class="text-center">
                                                    <a href="{{ route('stocks.show', $product->product_id) }}"
                                                       class="btn btn-sm {{ $isLowParent ? 'btn-outline-danger' : 'btn-light' }} showQuoantity-{{ $product->product_id }}"
                                                       title="View movement history">
                                                        <span class="va-tabular fw-semibold">{{ ($product->stock ?? 0) . ' ' . ($product->unit?->unit_name ?? '') }}</span>
                                                    </a>
                                                </td>
                                                <td class="text-end text-nowrap">
                                                    <a href="{{ route('stocks.show', $product->product_id) }}" class="btn btn-sm btn-light me-1">History</a>
                                                    @if ($product->variant_inventory)
                                                        <a class="btn btn-sm btn-primary" href="{{ route('products.edit', $product) }}">Adjust variants</a>
                                                    @else
                                                        <button type="button"
                                                                class="btn btn-sm btn-secondary addStock"
                                                                data-id="{{ $product->product_id }}"
                                                                data-name="{{ $product->product_name }}"
                                                                data-stock="{{ $product->stock ?? 0 }}"
                                                                data-unit="{{ ucwords(optional($product->unit)->unit_name) }}">
                                                            Add Stock
                                                        </button>
                                                    @endif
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

        <div class="modal fade modal-md" id="updateStockModal" tabindex="-1" aria-labelledby="stockModalLabel" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <div>
                            <h5 class="modal-title" id="stockModalLabel">Manage Product Stock</h5>
                            <span class="prod_name text-capitalize text-muted small"></span>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form id="update-product-stock">
                        <div class="modal-body">
                            <input type="number" name="product_id" id="hidden_id" value="" hidden>
                            <input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}">
                            <input type="text" name="hidden_unit" class="hidden_unit" hidden>

                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label">Current Stock</label>
                                    <div class="input-group flex-nowrap">
                                        <input type="number" name="current_stock" class="fw-medium form-control current_stock" required readonly>
                                        <span class="input-group-text stock_unit">unit</span>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Adjustment Quantity</label>
                                    <div class="input-group flex-nowrap">
                                        <input type="number" name="new_stock" class="fw-medium form-control new_stock" required>
                                        <span class="input-group-text stock_unit">unit</span>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="stock_status">Stock Direction</label>
                                    <select name="stock_status" id="stock_status" class="form-select">
                                        <option value="in_stock">Add</option>
                                        <option value="out_stock">Less</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="stock-reason">Reason</label>
                                    <input class="form-control" id="stock-reason" name="reason" required minlength="5" placeholder="Approved restock / audit reason">
                                </div>
                            </div>

                            <div class="p-3 rounded border bg-light text-center">
                                <div class="small text-muted mb-1">Resulting Total Stock</div>
                                <div class="fs-4 fw-semibold total_stock">
                                    <span class="TotalNewStock">0.00</span> {{ ucwords($product?->unit?->unit_name ?? 'N/A') }}
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                            <button type="submit" class="btn btn-primary">Update Stock</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <x-delete-modal id="DeleteStockModal" form_id="delete-brand" />
        <x-footer />
    </div>
@endsection

@push('page-scripts')
    <script>
        let oldSubcategory = "{{ old('subcategory') }}";
        let oldproduct_id = "{{ old('product_id') }}";
    </script>
    <script src="{{ asset('assets/libs/select2/js/select2.min.js') }}"></script>
    <script src="{{ asset('assets/js/upload_product_image.js') }}"></script>
    <script src="{{ asset('assets/js/stock.js') }}"></script>
@endpush
