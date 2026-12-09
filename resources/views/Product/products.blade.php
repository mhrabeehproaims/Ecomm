@extends('layouts.app')
@section('title', 'Product Catalogue | Vanthara')
@section('page_title', 'Product Catalogue')
@section('topbar_kicker', 'Catalogue')

@section('content')
<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">

            <x-admin.page-header
                eyebrow="Catalogue · Collections"
                title="Product Catalogue"
                subtitle="Manage silhouettes, clothing attributes, colour & size variants, and INR pricing."
                :editorial="true"
                :breadcrumbs="[
                    ['label' => 'Dashboard', 'url' => auth()->user()?->can('view-dashboard') ? route('home') : null],
                    ['label' => 'Products'],
                ]">
                <x-slot:actions>
                    <a href="{{ route('clothing-masters.index', 'colours') }}" class="btn btn-light">
                        <i class="bx bx-closet me-1" aria-hidden="true"></i> Clothing masters
                    </a>
                    <a href="{{ route('products.create') }}" class="btn btn-primary">
                        <i class="bx bx-plus me-1" aria-hidden="true"></i> Add product
                    </a>
                </x-slot:actions>
            </x-admin.page-header>

            @php
                $categoriesList = $products->pluck('category.categ_name')->filter()->unique()->sort()->values();
                $brandsList = $products->pluck('brand.brand_name')->filter()->unique()->sort()->values();
            @endphp

            <div class="card">
                <div class="card-body pb-3">
                    <div class="row g-3 align-items-end mb-3">
                        <div class="col-12 col-sm-4 col-md-3">
                            <label class="form-label" for="product-status-filter">Product status</label>
                            <select id="product-status-filter" class="form-select">
                                <option value="">All statuses</option>
                                <option value="Active">Active</option>
                                <option value="Inactive">Inactive</option>
                            </select>
                        </div>
                        <div class="col-6 col-sm-4 col-md-3">
                            <label class="form-label" for="product-category-filter">Category</label>
                            <select id="product-category-filter" class="form-select">
                                <option value="">All categories</option>
                                @foreach ($categoriesList as $catName)
                                    <option value="{{ $catName }}">{{ $catName }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 col-sm-4 col-md-3">
                            <label class="form-label" for="product-brand-filter">Brand</label>
                            <select id="product-brand-filter" class="form-select">
                                <option value="">All brands</option>
                                @foreach ($brandsList as $brandName)
                                    <option value="{{ $brandName }}">{{ $brandName }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-md-3 d-flex justify-content-md-end">
                            <button type="button" id="product-filters-reset" class="btn btn-light">
                                <i class="bx bx-reset me-1" aria-hidden="true"></i> Clear filters
                            </button>
                        </div>
                    </div>

                    @if ($products->isEmpty())
                        <x-admin.empty-state
                            icon="bx bx-closet"
                            title="No products in catalogue"
                            description="Start curating your collection by adding your first product and variant matrix."
                            :actionUrl="route('products.create')"
                            actionLabel="Create product" />
                    @else
                        <div class="table-responsive">
                            <table id="datatable" class="table table-bordered align-middle w-100">
                                <thead>
                                    <tr>
                                        <th class="text-center">#</th>
                                        <th>Product &amp; Style</th>
                                        <th>Category &amp; Brand</th>
                                        <th>Colours &amp; Sizes</th>
                                        <th class="text-center">Variants</th>
                                        <th>Retail Price</th>
                                        <th class="text-center">Stock</th>
                                        <th class="text-center">Status</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($products as $product)
                                        @php
                                            $activeVariants = $product->variants->where('status', true);
                                            $sellable = $product->variant_inventory ? $activeVariants->sum('stock') : $product->stock;
                                            $available = $product->status ? $sellable : 0;
                                            $low = $product->variant_inventory
                                                ? $activeVariants->contains(fn ($v) => $v->stock <= $v->minimum_stock)
                                                : $product->stock <= $product->minimum_stock;
                                            $prices = $product->variant_inventory && $activeVariants->isNotEmpty()
                                                ? $activeVariants->map(fn ($v) => $v->retail ?? $product->retail ?? $product->mrp)
                                                : collect([$product->retail ?? $product->mrp]);
                                            $minPrice = $prices->min();
                                            $maxPrice = $prices->max();
                                            $colours = $activeVariants->pluck('colour')->filter()->unique('id');
                                            $sizes = $activeVariants->pluck('size.size_name')->filter()->unique();
                                            $stockTone = $available == 0 ? 'danger' : ($low ? 'gold' : 'sage');
                                            $stockLabel = $available == 0 ? 'Out of stock' : ($low ? 'Low stock' : 'In stock');
                                        @endphp
                                        <tr>
                                            <td class="text-center text-muted">{{ $loop->iteration }}</td>
                                            <td>
                                                <div class="d-flex align-items-center gap-3">
                                                    @if ($product->primaryImage)
                                                        <img src="{{ $product->primaryImage->image_url }}" alt="{{ $product->product_name }}" class="va-thumb">
                                                    @else
                                                        <span class="va-thumb-placeholder" aria-hidden="true"><i class="bx bx-image"></i></span>
                                                    @endif
                                                    <div class="min-w-0">
                                                        <a href="javascript:void(0);"
                                                           class="btnShowProductDetails fw-semibold text-dark text-decoration-none d-block"
                                                           title="Quick preview product details"
                                                           data-id="{{ $product->product_id }}">
                                                            {{ $product->product_name }}
                                                        </a>
                                                        <div class="d-flex flex-wrap align-items-center gap-1 mt-1">
                                                            <span class="text-muted small">{{ $product->style_code ?: 'Legacy style' }}</span>
                                                            @if ($product->fabric)
                                                                <span class="va-badge va-badge-neutral">{{ $product->fabric->name }}</span>
                                                            @endif
                                                            @if ($product->fitType)
                                                                <span class="va-badge va-badge-neutral">{{ $product->fitType->name }}</span>
                                                            @endif
                                                        </div>
                                                        <span class="d-inline-flex align-items-center spinner{{ $product->product_id }} d-none mt-1">
                                                            <span class="spinner-border spinner-border-sm text-primary" role="status" aria-hidden="true"></span>
                                                            <span class="visually-hidden">Loading...</span>
                                                        </span>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="fw-medium">{{ $product->category->categ_name ?? '—' }}</div>
                                                <small class="text-muted">{{ $product->brand->brand_name ?? '—' }}</small>
                                            </td>
                                            <td>
                                                @if ($colours->isNotEmpty())
                                                    <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                                        @foreach ($colours->take(5) as $colour)
                                                            <span class="d-inline-flex align-items-center gap-1 small">
                                                                @if (preg_match('/^#[0-9a-fA-F]{6}$/', $colour->hex ?? ''))
                                                                    <span class="va-swatch-dot" style="background:{{ $colour->hex }}"></span>
                                                                @endif
                                                                <span>{{ $colour->name }}</span>
                                                            </span>
                                                        @endforeach
                                                        @if ($colours->count() > 5)
                                                            <span class="small text-muted">+{{ $colours->count() - 5 }}</span>
                                                        @endif
                                                    </div>
                                                @else
                                                    <div class="small text-muted">—</div>
                                                @endif
                                                <div class="small text-muted">{{ $sizes->join(', ') ?: '—' }}</div>
                                            </td>
                                            <td class="text-center">
                                                @if ($product->variant_inventory)
                                                    <span class="va-badge va-badge-burgundy va-tabular">{{ $product->variants->count() }}</span>
                                                @else
                                                    <span class="va-badge va-badge-neutral">Legacy</span>
                                                @endif
                                            </td>
                                            <td class="va-tabular">
                                                <div class="fw-semibold">
                                                    ₹{{ number_format((float) $minPrice, 2) }}@if ($minPrice != $maxPrice) – ₹{{ number_format((float) $maxPrice, 2) }}@endif
                                                </div>
                                                <small class="text-muted">before offers</small>
                                            </td>
                                            <td class="text-center product-availability" data-sellable="{{ $sellable }}" data-low="{{ $low ? 1 : 0 }}">
                                                <div class="fw-semibold va-tabular">{{ $available }}</div>
                                                <x-admin.status-badge :label="$stockLabel" :tone="$stockTone" />
                                            </td>
                                            <td class="text-center">
                                                <div class="form-check form-switch d-flex justify-content-center mb-0">
                                                    <input class="form-check-input switchStatus"
                                                           type="checkbox"
                                                           role="switch"
                                                           data-id="{{ $product->product_id }}"
                                                           data-url="{{ route('products.update.status', $product->product_id) }}"
                                                           name="switchStatus"
                                                           style="font-size: 1.1rem"
                                                           aria-label="Toggle {{ $product->product_name }} status"
                                                           {{ $product->status == 1 ? 'checked' : '' }}>
                                                    <span class="visually-hidden">{{ $product->status ? 'Active' : 'Inactive' }}</span>
                                                </div>
                                            </td>
                                            <td class="text-end text-nowrap">
                                                <div class="d-inline-flex align-items-center gap-1">
                                                    <button title="Share Product"
                                                            type="button"
                                                            class="btn btn-sm btn-light share-btn @if ($product->status == 0) d-none @endif"
                                                            id="ecommerceshare-{{ $product->product_id }}"
                                                            data-url="https://vanthara.com/productDetails/{{ $product->product_id }}">
                                                        <i class="bx bx-share-alt" aria-hidden="true"></i>
                                                    </button>
                                                    <a href="https://vanthara.com/productDetails/{{ encrypt($product->product_id) }}"
                                                       title="View in Storefront"
                                                       target="_blank"
                                                       rel="noopener noreferrer"
                                                       class="btn btn-sm btn-light @if ($product->status == 0) d-none @endif"
                                                       id="ecommerceview-{{ $product->product_id }}">
                                                        <i class="bx bx-show" aria-hidden="true"></i>
                                                    </a>
                                                    <a href="{{ route('products.edit', $product->product_id) }}"
                                                       title="Edit Product"
                                                       class="btn btn-sm editBtn"
                                                       data-id="{{ $product->product_id }}">
                                                        <i class="bx bx-pencil" aria-hidden="true"></i>
                                                    </a>
                                                    <button title="Delete Product"
                                                            type="button"
                                                            class="btn btn-sm BtnDelete"
                                                            data-id="{{ $product->product_id }}"
                                                            data-name="{{ $product->product_name }}">
                                                        <i class="bx bx-trash" aria-hidden="true"></i>
                                                    </button>
                                                </div>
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

    <x-product-show-modal />
    <x-delete-modal id="DeleteProductModal" form_id="deleteProductForm" />
    <x-footer />
</div>
@endsection

@push('page-scripts')
<script src="{{ asset('assets/js/toggleStatus.js') }}"></script>
<script src="{{ asset('assets/js/productPage.js') }}"></script>
<script>
    $(function () {
        var dt = $('#datatable').DataTable();
        $('#product-status-filter').on('change', function () {
            dt.column(7).search(this.value ? '^\\s*' + this.value + '\\s*$' : '', true, false).draw();
        });
        $('#product-category-filter').on('change', function () {
            dt.column(2).search(this.value || '', false, false).draw();
        });
        $('#product-brand-filter').on('change', function () {
            dt.column(2).search(this.value || '', false, false).draw();
        });
        $('#product-filters-reset').on('click', function () {
            $('#product-status-filter, #product-category-filter, #product-brand-filter').val('');
            dt.columns().search('').draw();
        });
    });
</script>
@endpush
