@extends('layouts.app')
@section('title', 'Vanthara | Clothing Masters')
@section('content')
<div class="main-content"><div class="page-content"><div class="container-fluid">
<h4>Clothing Masters · {{ \App\Models\ClothingMaster::KINDS[$kind] ?? ucwords(str_replace('-',' ',$kind)) }}</h4>
<nav class="d-flex flex-wrap gap-2 mb-4" aria-label="Clothing masters">@foreach(array_merge(\App\Models\ClothingMaster::KINDS,['sizes'=>'Sizes','size-charts'=>'Size Charts','category-profiles'=>'Category Fields']) as $key=>$label)<a class="btn btn-sm {{ $key===$kind ? 'btn-primary' : 'btn-light' }}" href="{{ route('clothing-masters.index',$key) }}">{{ $label }}</a>@endforeach</nav>
@if(session('message'))<div class="alert alert-success">{{ session('message') }}</div>@endif
@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<div class="row"><div class="col-xl-5"><div class="card"><div class="card-body">
@if($kind!=='category-profiles' || $record)
<h5>{{ $record ? 'Edit' : 'Add' }} {{ \App\Models\ClothingMaster::KINDS[$kind] ?? 'record' }}</h5>
<form method="POST" enctype="multipart/form-data" action="{{ $record ? route('clothing-masters.update',[$kind,$record->getKey()]) : route('clothing-masters.store',$kind) }}">
@csrf @if($record) @method('PUT') @endif
@if($kind==='category-profiles')
<p>{{ $record->categ_name }}. Empty visibility list hides all optional clothing fields. Without a profile, all optional fields are visible.</p><label class="form-label" for="clothing_fields">Category fields (JSON)</label><textarea id="clothing_fields" name="clothing_fields" class="form-control mb-3" rows="7">{{ is_array(old('clothing_fields')) ? json_encode(old('clothing_fields'), JSON_PRETTY_PRINT) : old('clothing_fields',json_encode($record->clothing_fields ?? ['visible'=>array_keys(\App\Models\ClothingMaster::PRODUCT_FIELDS),'required'=>[]],JSON_PRETTY_PRINT)) }}</textarea>
<p class="text-muted">Available keys: {{ implode(', ',array_merge(array_keys(\App\Models\ClothingMaster::PRODUCT_FIELDS),['material_composition','clothing_specs.waist','clothing_specs.rise','clothing_specs.inseam','clothing_specs.length'])) }}</p>
@else
<label class="form-label" for="master-name">Name</label><input id="master-name" name="name" class="form-control mb-3" required maxlength="100" value="{{ old('name',$kind==='sizes' ? $record?->size_name : $record?->name) }}">
@if($kind!=='size-charts')<label class="form-label" for="master-code">Code</label><input id="master-code" name="code" class="form-control mb-3" required maxlength="80" value="{{ old('code',$record?->code) }}">@endif
<div class="row"><div class="col-6"><label for="master-status">Status</label><select id="master-status" name="status" class="form-select mb-3"><option value="1" @selected(old('status',$record?->status ?? 1)==1)>Active</option><option value="0" @selected(old('status',$record?->status ?? 1)==0)>Inactive</option></select></div><div class="col-6"><label for="master-order">Display order</label><input id="master-order" name="display_order" type="number" min="0" value="{{ old('display_order',$record?->display_order ?? 0) }}" class="form-control mb-3" required></div></div>
@if($kind==='colours')<label for="master-hex">HEX colour</label><input class="form-control mb-3" id="master-hex" name="hex" placeholder="#000000" pattern="#[0-9A-Fa-f]{6}" value="{{ old('hex',$record?->hex) }}"><label for="swatch">Swatch image (optional, 2 MB)</label><input class="form-control mb-3" type="file" id="swatch" name="swatch" accept="image/png,image/jpeg,image/webp">@if($record?->swatch_image)<img width="60" src="{{ asset('storage/'.$record->swatch_image) }}" alt="{{ $record->name }} swatch">@endif @endif
@if(in_array($kind,['sizes','size-charts']))<label for="size-group">Size group</label><select id="size-group" name="size_group_id" class="form-select mb-3"><option value="">Select group</option>@foreach($groups as $group)<option value="{{ $group->id }}" @selected(old('size_group_id',$record?->size_group_id)==$group->id)>{{ $group->name }}</option>@endforeach</select>@endif
@if($kind==='size-charts')
<label for="chart-category">Category</label><select id="chart-category" name="category_id" class="form-select mb-3"><option value="">All categories</option>@foreach($categories as $category)<option value="{{ $category->categ_id }}" @selected(old('category_id',$record?->category_id)==$category->categ_id)>{{ $category->categ_name }}</option>@endforeach</select>
<label for="chart-subcategory">Subcategory</label><select id="chart-subcategory" name="sub_category_id" class="form-select mb-3"><option value="">All subcategories</option>@foreach($subcategories as $sub)<option value="{{ $sub->subCat_id }}" @selected(old('sub_category_id',$record?->sub_category_id)==$sub->subCat_id)>{{ $sub->subCat_name }}</option>@endforeach</select>
<label for="chart-unit">Measurement unit</label><select name="measurement_unit" id="chart-unit" class="form-select mb-3">@foreach(['cm','inches'] as $unit)<option @selected(old('measurement_unit',$record?->measurement_unit)===$unit)>{{ $unit }}</option>@endforeach</select>
<label for="definitions">Measurement definitions (JSON array, e.g. ["chest","length"])</label><textarea id="definitions" name="definitions" class="form-control mb-3" required>{{ is_array(old('definitions')) ? json_encode(old('definitions')) : old('definitions',json_encode($record?->definitions ?? [])) }}</textarea>
<label for="measurements">Measurements by size ID (JSON object)</label><textarea id="measurements" name="measurements" rows="5" class="form-control mb-3" required>{{ is_array(old('measurements')) ? json_encode(old('measurements')) : old('measurements',json_encode($record?->measurements ?? new stdClass)) }}</textarea><details class="mb-3"><summary>Available size IDs</summary>@foreach($sizes as $size)<div>{{ $size->size_id }} · {{ $size->size_name }} · group {{ $size->size_group_id }}</div>@endforeach</details>
<label for="instructions">Measurement instructions</label><textarea name="instructions" id="instructions" class="form-control mb-3">{{ old('instructions',$record?->instructions) }}</textarea>
@endif
@endif
<button class="btn btn-primary">Save master</button>@if($record)<a class="btn btn-light" href="{{ route('clothing-masters.index',$kind) }}">Cancel edit</a>@endif
</form>
@else <p>Select a category to configure visible and required clothing fields.</p> @endif
</div></div></div><div class="col-xl-7"><div class="card"><div class="card-body">
<form class="d-flex gap-2 mb-3" method="GET"><input name="q" class="form-control" value="{{ request('q') }}" placeholder="Search masters" aria-label="Search masters"><select name="status" class="form-select" aria-label="Filter status"><option value="">Any status</option><option value="1" @selected(request('status')==='1')>Active</option><option value="0" @selected(request('status')==='0')>Inactive</option></select><button class="btn btn-outline-primary">Search</button></form>
<div class="table-responsive"><table class="table"><thead><tr><th>Name</th><th>Code / Unit</th><th>Status</th><th>Actions</th></tr></thead><tbody>@forelse($records as $item)<tr><td>{{ $item->name ?? $item->size_name ?? $item->categ_name }}</td><td>{{ $item->code ?? $item->measurement_unit }}</td><td>{{ $item->status ? 'Active' : 'Inactive' }}</td><td><a class="btn btn-sm btn-light" href="{{ route('clothing-masters.edit',[$kind,$item->getKey()]) }}">Edit</a>@if($kind!=='category-profiles')<form class="d-inline" method="POST" action="{{ route('clothing-masters.destroy',[$kind,$item->getKey()]) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Deactivate</button></form>@endif</td></tr>@empty<tr><td colspan="4">No matching records.</td></tr>@endforelse</tbody></table></div>{{ $records->links() }}
</div></div></div></div>
</div></div><x-footer /></div>
@endsection
