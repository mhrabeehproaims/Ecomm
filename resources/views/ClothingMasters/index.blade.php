@extends('layouts.app')
@section('title', 'Clothing Masters | Vanthara')
@section('page_title', 'Clothing Masters')
@section('topbar_kicker', 'Catalogue')

@section('content')
@php
    $allKinds = array_merge(
        \App\Models\ClothingMaster::KINDS,
        ['sizes' => 'Sizes', 'size-charts' => 'Size Charts', 'category-profiles' => 'Category Fields']
    );
    $currentLabel = $allKinds[$kind] ?? ucwords(str_replace('-', ' ', $kind));
    $kindGroups = [
        'Product Attributes' => ['colours', 'fabrics'],
        'Style & Design' => ['patterns', 'fit-types', 'sleeve-types', 'neck-types', 'occasions', 'target-groups'],
        'Sizes & Measurements' => ['size-groups', 'sizes', 'size-charts'],
        'Category Setup' => ['category-profiles'],
    ];
@endphp
<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">

            <x-admin.page-header
                eyebrow="Catalogue · Clothing Masters"
                :title="$currentLabel"
                subtitle="Configure standardized clothing attributes, colour swatches, size groups, and measurement charts."
                :editorial="true"
                :breadcrumbs="[
                    ['label' => 'Dashboard', 'url' => auth()->user()?->can('view-dashboard') ? route('home') : null],
                    ['label' => 'Clothing Masters'],
                    ['label' => $currentLabel],
                ]" />

            <div class="card mb-4">
                <div class="card-body py-3">
                    <nav class="d-flex flex-column gap-2" aria-label="Clothing masters">
                        @foreach ($kindGroups as $groupLabel => $keys)
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <span class="text-muted text-uppercase fw-bold me-1" style="font-size: 10px; letter-spacing: 0.08em; min-width: 145px;">{{ $groupLabel }}</span>
                                @foreach ($keys as $key)
                                    @if (isset($allKinds[$key]))
                                        <a class="btn btn-sm {{ $key === $kind ? 'btn-primary' : 'btn-light' }}"
                                           href="{{ route('clothing-masters.index', $key) }}">{{ $allKinds[$key] }}</a>
                                    @endif
                                @endforeach
                            </div>
                        @endforeach
                    </nav>
                </div>
            </div>

            @if (session('message'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    {{ session('message') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger" role="alert">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif

            <div class="row g-4">
                <div class="col-xl-5">
                    <div class="card mb-0">
                        <div class="card-header">
                            <h5 class="card-title mb-0">
                                @if ($kind === 'category-profiles' && ! $record)
                                    Category Field Configuration
                                @else
                                    {{ $record ? 'Edit ' : 'Add ' }}{{ $currentLabel }}
                                @endif
                            </h5>
                        </div>
                        <div class="card-body">
                            @if ($kind !== 'category-profiles' || $record)
                                <form method="POST"
                                      enctype="multipart/form-data"
                                      action="{{ $record ? route('clothing-masters.update', [$kind, $record->getKey()]) : route('clothing-masters.store', $kind) }}">
                                    @csrf
                                    @if ($record)
                                        @method('PUT')
                                    @endif

                                    @if ($kind === 'category-profiles')
                                        <p class="text-muted small">
                                            Configure visible and required clothing specification fields for <strong>{{ $record->categ_name }}</strong>.
                                            An empty visibility list hides optional clothing fields; without a profile, all optional fields are shown.
                                        </p>
                                        <div class="mb-3">
                                            <label class="form-label" for="clothing_fields">Category fields (JSON)</label>
                                            <textarea id="clothing_fields"
                                                      name="clothing_fields"
                                                      class="form-control font-monospace"
                                                      rows="8">{{ is_array(old('clothing_fields')) ? json_encode(old('clothing_fields'), JSON_PRETTY_PRINT) : old('clothing_fields', json_encode($record->clothing_fields ?? ['visible' => array_keys(\App\Models\ClothingMaster::PRODUCT_FIELDS), 'required' => []], JSON_PRETTY_PRINT)) }}</textarea>
                                        </div>
                                        <p class="text-muted small">
                                            Available keys: <code>{{ implode(', ', array_merge(array_keys(\App\Models\ClothingMaster::PRODUCT_FIELDS), ['material_composition', 'clothing_specs.waist', 'clothing_specs.rise', 'clothing_specs.inseam', 'clothing_specs.length'])) }}</code>
                                        </p>
                                    @else
                                        <div class="mb-3">
                                            <label class="form-label" for="master-name">Name</label>
                                            <input id="master-name"
                                                   name="name"
                                                   class="form-control"
                                                   required
                                                   maxlength="{{ $kind === 'sizes' ? 50 : 100 }}"
                                                   value="{{ old('name', $kind === 'sizes' ? $record?->size_name : $record?->name) }}">
                                        </div>

                                        @if ($kind !== 'size-charts')
                                            <div class="mb-3">
                                                <label class="form-label" for="master-code">Code</label>
                                                <input id="master-code"
                                                       name="code"
                                                       class="form-control"
                                                       required
                                                       maxlength="80"
                                                       value="{{ old('code', $record?->code) }}">
                                            </div>
                                        @endif

                                        <div class="row g-3 mb-3">
                                            <div class="col-6">
                                                <label class="form-label" for="master-status">Status</label>
                                                <select id="master-status" name="status" class="form-select">
                                                    <option value="1" @selected(old('status', $record?->status ?? 1) == 1)>Active</option>
                                                    <option value="0" @selected(old('status', $record?->status ?? 1) == 0)>Inactive</option>
                                                </select>
                                            </div>
                                            <div class="col-6">
                                                <label class="form-label" for="master-order">Display order</label>
                                                <input id="master-order"
                                                       name="display_order"
                                                       type="number"
                                                       min="0"
                                                       value="{{ old('display_order', $record?->display_order ?? 0) }}"
                                                       class="form-control"
                                                       required>
                                            </div>
                                        </div>

                                        @if ($kind === 'colours')
                                            <div class="mb-3">
                                                <label class="form-label" for="master-hex">HEX colour</label>
                                                <div class="input-group">
                                                    <span class="input-group-text">
                                                        <span id="va-hex-preview"
                                                              class="va-swatch-dot"
                                                              style="width:16px;height:16px;background:{{ preg_match('/^#[0-9a-fA-F]{6}$/', old('hex', $record?->hex ?? '')) ? old('hex', $record?->hex) : '#281C28' }}"></span>
                                                    </span>
                                                    <input class="form-control"
                                                           id="master-hex"
                                                           name="hex"
                                                           placeholder="#000000"
                                                           pattern="#[0-9A-Fa-f]{6}"
                                                           value="{{ old('hex', $record?->hex) }}">
                                                </div>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label" for="swatch">Swatch image (optional, max 2 MB)</label>
                                                <input class="form-control" type="file" id="swatch" name="swatch" accept="image/png,image/jpeg,image/webp">
                                                @if ($record?->swatch_image)
                                                    <div class="mt-2">
                                                        <img width="60" height="60" class="rounded border object-fit-cover" src="{{ asset('storage/'.$record->swatch_image) }}" alt="{{ $record->name }} swatch">
                                                    </div>
                                                @endif
                                            </div>
                                        @endif

                                        @if (in_array($kind, ['sizes', 'size-charts']))
                                            <div class="mb-3">
                                                <label class="form-label" for="size-group">Size group</label>
                                                <select id="size-group" name="size_group_id" class="form-select">
                                                    <option value="">Select group</option>
                                                    @foreach ($groups as $group)
                                                        <option value="{{ $group->id }}" @selected(old('size_group_id', $record?->size_group_id) == $group->id)>{{ $group->name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        @endif

                                        @if ($kind === 'size-charts')
                                            <div class="row g-3 mb-3">
                                                <div class="col-md-6">
                                                    <label class="form-label" for="chart-category">Category</label>
                                                    <select id="chart-category" name="category_id" class="form-select">
                                                        <option value="">All categories</option>
                                                        @foreach ($categories as $category)
                                                            <option value="{{ $category->categ_id }}" @selected(old('category_id', $record?->category_id) == $category->categ_id)>{{ $category->categ_name }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label" for="chart-subcategory">Subcategory</label>
                                                    <select id="chart-subcategory" name="sub_category_id" class="form-select">
                                                        <option value="">All subcategories</option>
                                                        @foreach ($subcategories as $sub)
                                                            <option value="{{ $sub->subCat_id }}" @selected(old('sub_category_id', $record?->sub_category_id) == $sub->subCat_id)>{{ $sub->subCat_name }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label" for="chart-unit">Measurement unit</label>
                                                <select name="measurement_unit" id="chart-unit" class="form-select">
                                                    @foreach (['cm', 'inches'] as $unit)
                                                        <option @selected(old('measurement_unit', $record?->measurement_unit) === $unit)>{{ $unit }}</option>
                                                    @endforeach
                                                </select>
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label" for="definitions">Measurement definitions (JSON array, e.g. ["chest","length"])</label>
                                                <textarea id="definitions"
                                                          name="definitions"
                                                          class="form-control font-monospace"
                                                          required>{{ is_array(old('definitions')) ? json_encode(old('definitions')) : old('definitions', json_encode($record?->definitions ?? [])) }}</textarea>
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label" for="measurements">Measurements by size ID (JSON object)</label>
                                                <textarea id="measurements"
                                                          name="measurements"
                                                          rows="5"
                                                          class="form-control font-monospace"
                                                          required>{{ is_array(old('measurements')) ? json_encode(old('measurements')) : old('measurements', json_encode($record?->measurements ?? new stdClass)) }}</textarea>
                                                <details class="mt-2 small text-muted">
                                                    <summary class="fw-semibold" style="cursor:pointer;">Available size IDs</summary>
                                                    <div class="mt-2 p-2 rounded border bg-light">
                                                        @foreach ($sizes as $size)
                                                            <div><code>{{ $size->size_id }}</code> · {{ $size->size_name }} · group {{ $size->size_group_id ?: 'none' }}</div>
                                                        @endforeach
                                                    </div>
                                                </details>
                                            </div>

                                            <div class="mb-3">
                                                <label class="form-label" for="instructions">Measurement instructions</label>
                                                <textarea name="instructions" id="instructions" class="form-control">{{ old('instructions', $record?->instructions) }}</textarea>
                                            </div>
                                        @endif
                                    @endif

                                    <div class="d-flex flex-wrap gap-2">
                                        <button class="btn btn-primary" type="submit">Save master</button>
                                        @if ($record)
                                            <a class="btn btn-light" href="{{ route('clothing-masters.index', $kind) }}">Cancel edit</a>
                                        @endif
                                    </div>
                                </form>
                            @else
                                <x-admin.empty-state
                                    icon="bx bx-sliders"
                                    title="Select a category to configure"
                                    description="Choose any category from the list on the right to control visible and required clothing attributes." />
                            @endif
                        </div>
                    </div>
                </div>

                <div class="col-xl-7">
                    <div class="card mb-0">
                        <div class="card-header">
                            <form class="row g-2 align-items-center" method="GET">
                                <div class="col-sm">
                                    <input name="q" class="form-control" value="{{ request('q') }}" placeholder="Search {{ strtolower($currentLabel) }}..." aria-label="Search masters">
                                </div>
                                <div class="col-sm-auto" style="min-width: 145px;">
                                    <select name="status" class="form-select" aria-label="Filter status">
                                        <option value="">Any status</option>
                                        <option value="1" @selected(request('status') === '1')>Active</option>
                                        <option value="0" @selected(request('status') === '0')>Inactive</option>
                                    </select>
                                </div>
                                <div class="col-sm-auto d-flex gap-2">
                                    <button class="btn btn-outline-primary" type="submit">Search</button>
                                    @if (request()->filled('q') || request()->filled('status'))
                                        <a href="{{ route('clothing-masters.index', $kind) }}" class="btn btn-light">Reset</a>
                                    @endif
                                </div>
                            </form>
                        </div>

                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th>Name</th>
                                            <th>Code / Unit</th>
                                            <th>Status</th>
                                            <th class="text-end">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($records as $item)
                                            <tr>
                                                <td>
                                                    <div class="d-flex align-items-center gap-2">
                                                        @if ($kind === 'colours' && preg_match('/^#[0-9a-fA-F]{6}$/', $item->hex ?? ''))
                                                            <span aria-hidden="true" class="va-swatch-dot" style="width:16px;height:16px;background:{{ $item->hex }}"></span>
                                                        @endif
                                                        <div>
                                                            <div class="fw-semibold">{{ $item->name ?? $item->size_name ?? $item->categ_name }}</div>
                                                            @if ($kind === 'size-charts' && is_array($item->definitions) && count($item->definitions) > 0)
                                                                <small class="text-muted">Columns: {{ implode(', ', $item->definitions) }}</small>
                                                            @endif
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="text-muted"><code>{{ $item->code ?? $item->measurement_unit ?? '—' }}</code></td>
                                                <td>
                                                    <x-admin.status-badge
                                                        :label="$item->status ? 'Active' : 'Inactive'"
                                                        :tone="$item->status ? 'sage' : 'danger'" />
                                                </td>
                                                <td class="text-end text-nowrap">
                                                    <a class="btn btn-sm btn-light" href="{{ route('clothing-masters.edit', [$kind, $item->getKey()]) }}">Edit</a>
                                                    @if ($kind !== 'category-profiles')
                                                        <form class="d-inline" method="POST" action="{{ route('clothing-masters.destroy', [$kind, $item->getKey()]) }}">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button class="btn btn-sm btn-outline-danger" type="submit">Deactivate</button>
                                                        </form>
                                                    @endif
                                                </td>
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="4" class="p-0">
                                                    <x-admin.empty-state
                                                        icon="bx bx-closet"
                                                        title="No matching records"
                                                        description="Adjust your search query or create a new {{ strtolower($currentLabel) }} entry." />
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                            @if ($records->hasPages())
                                <div class="p-3 border-top">
                                    {{ $records->links() }}
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            @if ($kind === 'size-charts' && $record && is_array($record->definitions) && is_array($record->measurements))
                @php
                    $sizeLookup = $sizes->keyBy('size_id');
                @endphp
                <div class="card mt-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Size Chart Preview · {{ $record->name }} ({{ $record->measurement_unit }})</h5>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Size</th>
                                        @foreach ($record->definitions as $col)
                                            <th class="text-center text-uppercase">{{ $col }} ({{ $record->measurement_unit }})</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($record->measurements as $sizeId => $rowValues)
                                        <tr>
                                            <td class="fw-semibold">{{ $sizeLookup[$sizeId]->size_name ?? ('Size #' . $sizeId) }}</td>
                                            @foreach ($record->definitions as $col)
                                                <td class="text-center va-tabular">{{ $rowValues[$col] ?? '—' }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif

        </div>
    </div>
    <x-footer />
</div>
@endsection

@push('page-scripts')
<script>
    (function () {
        var hexInput = document.getElementById('master-hex');
        var hexDot = document.getElementById('va-hex-preview');
        if (hexInput && hexDot) {
            hexInput.addEventListener('input', function () {
                if (/^#[0-9a-fA-F]{6}$/.test(hexInput.value.trim())) {
                    hexDot.style.background = hexInput.value.trim();
                }
            });
        }
    })();
</script>
@endpush
