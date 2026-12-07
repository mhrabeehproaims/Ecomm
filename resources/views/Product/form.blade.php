@php
    $editing = isset($product);
    $savedVariants = $editing ? $product->variants->map(fn($v) => collect($v->getAttributes())->only(['variant_id','colour_id','size_id','sku','barcode','stock','minimum_stock','mrp','retail','wholesale','special_price','status'])->all())->values()->all() : [];
    $variantRows = old('variants', $savedVariants);
    $variantRows = collect($variantRows)->map(function($row) use ($savedVariants) {
        $saved = collect($savedVariants)->firstWhere('variant_id', $row['variant_id'] ?? null);
        if ($saved) $row['stock'] = $saved['stock'];
        return $row;
    })->all();
@endphp
@push('styles')
<link href="{{ asset('assets/libs/select2/css/select2.min.css') }}" rel="stylesheet">
<style>.catalogue-form .card-header{background:#f6f7f9;padding:.8rem 1rem}.catalogue-form .card-body{padding:1.1rem}.variant-matrix input{min-width:105px}.variant-matrix th{white-space:nowrap}.catalogue-image{width:90px;height:110px;object-fit:cover;border-radius:6px}.catalogue-form .form-label{font-weight:600}.colour-dot{display:inline-block;width:14px;height:14px;border-radius:50%;border:1px solid #aaa;margin-right:5px}.catalogue-form .card{border:1px solid #e6e8ec;box-shadow:none}.catalogue-form .table-responsive{overflow-x:auto}@media(max-width:575px){.catalogue-form .card-body{padding:.85rem}.catalogue-form .card-header{gap:.5rem;flex-wrap:wrap}.catalogue-form .select2-container{max-width:100%}}</style>
@endpush
<div class="main-content"><div class="page-content"><div class="container-fluid catalogue-form">
    <div class="d-flex justify-content-between align-items-center mb-4"><div><h4>{{ $editing ? 'Edit clothing product' : 'Create clothing product' }}</h4><p class="text-muted mb-0">One style, with inventory for every sellable combination.</p></div><a class="btn btn-light" href="{{ route('products.index') }}">All products</a></div>
    @if(session('message'))<div class="alert alert-success">{{ session('message') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert"><strong>Please correct the following:</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @if($editing && !$product->variant_inventory)<div class="alert alert-warning">This product uses legacy inventory. Run the documented catalogue cutover before adding variants. Metadata can be edited safely.</div>@endif
    <form id="clothing-product-form" method="POST" action="{{ $editing ? route('products.update', $product) : route('products.store') }}" enctype="multipart/form-data">
        @csrf @if($editing) @method('PUT') @endif
        <div class="card"><div class="card-header"><h5 class="mb-0">1. General Information</h5></div><div class="card-body row">
            @include('Product.field', ['name'=>'product_name','label'=>'Product name','value'=>$product?->product_name ?? '', 'column'=>'col-md-6'])
            @include('Product.field', ['name'=>'style_code','label'=>'Style code','value'=>$product?->style_code ?? ''])
            @include('Product.field', ['name'=>'status','label'=>'Status','options'=>[1=>'Active',0=>'Inactive'],'value'=>$product?->status ?? 1])
            @include('Product.field', ['name'=>'category','label'=>'Category','options'=>$categories->pluck('categ_name','categ_id'),'value'=>$product?->category_id ?? ''])
            @include('Product.field', ['name'=>'subcategory','label'=>'Subcategory','options'=>$subcategories->pluck('subCat_name','subCat_id'),'value'=>$product?->sub_category_id ?? ''])
            @include('Product.field', ['name'=>'product_brand','label'=>'Brand','options'=>$brands->pluck('brand_name','brand_id'),'value'=>$product?->brand_id ?? ''])
            @include('Product.field', ['name'=>'target_group_id','label'=>'Target group','options'=>($masters['target-groups'] ?? collect())->pluck('name','id'),'value'=>$product?->target_group_id ?? ''])
        </div></div>
        <div class="card"><div class="card-header"><h5 class="mb-0">2. Clothing Specifications</h5></div><div class="card-body row">
            @foreach(\App\Models\ClothingMaster::PRODUCT_FIELDS as $field=>$kind)
                @continue($field === 'target_group_id')
                @include('Product.field', ['name'=>$field,'label'=>\App\Models\ClothingMaster::KINDS[$kind],'options'=>($masters[$kind] ?? collect())->pluck('name','id'),'value'=>$product?->{$field} ?? '', 'spec'=>$field])
            @endforeach
            @include('Product.field', ['name'=>'size_chart_id','label'=>'Size chart','options'=>$sizeCharts->pluck('name','id'),'value'=>$product?->size_chart_id ?? ''])
            @include('Product.field', ['name'=>'material_composition','label'=>'Material composition','value'=>$product?->material_composition ?? '', 'spec'=>'material_composition'])
            @foreach(['waist','rise','inseam','length'] as $field)
            <div class="col-md-3 mb-3" data-clothing-field="clothing_specs.{{ $field }}"><label class="form-label" for="spec-{{ $field }}">{{ ucfirst($field) }} (include unit)</label><input class="form-control" id="spec-{{ $field }}" name="clothing_specs[{{ $field }}]" value="{{ old('clothing_specs.'.$field, $product?->clothing_specs[$field] ?? '') }}"></div>
            @endforeach
        </div></div>
        <div class="card"><div class="card-header"><h5 class="mb-0">3. Pricing &amp; Tax</h5></div><div class="card-body row">
            @foreach(['product_mrp'=>['MRP','mrp'],'retail_price'=>['Retail price','retail'],'special_price'=>['Special price','special_price']] as $input=>$config)
                @include('Product.field', ['name'=>$input,'label'=>$config[0],'value'=>$product?->{$config[1]} ?? '', 'type'=>'number'])
            @endforeach
            @include('Product.field', ['name'=>'primary_price','label'=>'Primary price','options'=>['mrp'=>'MRP','retail'=>'Retail','wholesale'=>'Wholesale','special_price'=>'Special price'],'value'=>$product?->primary_price ?? 'mrp'])
            @include('Product.field', ['name'=>'tax_schedule','label'=>'Tax schedule','options'=>$taxSchedules->pluck('tax_name','tax_id'),'value'=>$product?->tax_schedule_id ?? ''])
            @include('Product.field', ['name'=>'hsn_code','label'=>'HSN code','value'=>$product?->hsn_code ?? ''])
            <details class="col-12"><summary class="mb-3">Wholesale &amp; discount settings</summary><div class="row">
                @include('Product.field', ['name'=>'wholesale_price','label'=>'Wholesale price','value'=>$product?->wholesale ?? '', 'type'=>'number'])
                @include('Product.field', ['name'=>'discount_type','label'=>'Discount type','options'=>['rupee'=>'Rupees','percentage'=>'Percentage'],'value'=>$product?->discount_type ?? ''])
                @include('Product.field', ['name'=>'product_discount','label'=>'Discount value','value'=>$product?->discount ?? '', 'type'=>'number'])
                <p class="text-muted">Checkout retains the existing inclusive-price, active-offer and coupon rules. Discount metadata is not applied a second time.</p>
            </div></details>
        </div></div>
        <div class="card"><div class="card-header d-flex justify-content-between"><h5 class="mb-0">4. Colours, Sizes &amp; Variants</h5><span>Available: <strong id="variant-available">{{ $editing && !$product->variant_inventory && $product->status ? $product->stock : 0 }}</strong> <span class="text-muted ms-2">Total stock: <strong id="variant-total">{{ $product?->stock ?? 0 }}</strong></span></span></div><div class="card-body">
            @if(!$editing || $product->variant_inventory)
            <div class="row"><div class="col-md-4 mb-3"><label for="variant-colours" class="form-label">Colours</label><select id="variant-colours" class="form-select" multiple>@foreach($masters['colours'] ?? [] as $colour)<option value="{{ $colour->id }}" data-hex="{{ $colour->hex }}">{{ $colour->name }}</option>@endforeach</select></div><div class="col-md-4 mb-3"><label for="variant-sizes" class="form-label">Sizes</label><select id="variant-sizes" class="form-select" multiple>@foreach($sizes as $size)<option value="{{ $size->size_id }}" data-group="{{ $size->size_group_id }}">{{ $size->size_name }}</option>@endforeach</select></div><div class="col-md-4 d-flex align-items-center"><button type="button" class="btn btn-outline-primary" id="generate-variants">Generate Variants</button></div></div>
            <p class="text-muted">Choose colours and sizes, then generate combinations. Empty selections create a default variant. Regeneration preserves existing rows. Total includes inactive variants; saved stock changes use the adjustments below.</p>
            <div class="d-flex flex-wrap gap-2 mb-3"><input type="number" min="0" step="1" id="bulk-stock" placeholder="New variants: opening stock" class="form-control" style="max-width:230px"><button type="button" class="btn btn-light" data-bulk="opening_stock">Apply opening stock</button><input type="number" min="0" step="1" id="bulk-minimum" placeholder="Minimum stock" class="form-control" style="max-width:160px"><button type="button" class="btn btn-light" data-bulk="minimum_stock">Apply minimum</button><select id="bulk-price-field" class="form-select" style="max-width:160px">@foreach(['mrp','retail','wholesale','special_price'] as $price)<option value="{{ $price }}">{{ ucfirst(str_replace('_',' ',$price)) }}</option>@endforeach</select><input type="number" min="0" step="0.01" id="bulk-price" placeholder="Inherit if empty" class="form-control" style="max-width:160px"><button type="button" id="bulk-price-apply" class="btn btn-light">Apply price override</button></div>
            <div class="table-responsive"><table class="table variant-matrix"><thead><tr><th>Colour / Size</th><th>SKU</th><th>Barcode</th><th>Stock</th><th>Minimum</th><th>MRP</th><th>Retail</th><th>Wholesale</th><th>Special</th><th>Status</th><th></th></tr></thead><tbody id="variant-rows"></tbody></table></div>
            @else <p>Available legacy stock: {{ $product->stock }}. Use Stock Management for adjustments.</p> @endif
        </div></div>
        <div class="card"><div class="card-header"><h5 class="mb-0">5. Product Images</h5></div><div class="card-body">
            <p class="text-muted">JPEG, PNG or WebP; maximum 5 MB each. Colour images are shared by all sizes. Untagged images form the parent gallery.</p>
            <div class="row">@foreach($product?->images ?? [] as $i=>$image)<div class="col-md-4 mb-4"><img class="catalogue-image mb-2" src="{{ $image->image_url }}" alt="{{ $image->alt_text }}"><input type="hidden" name="images_meta[{{ $i }}][image_id]" value="{{ $image->image_id }}"><label class="d-block"><input type="radio" name="primary_image_id" value="{{ $image->image_id }}" @checked(old('primary_image_id', $image->is_primary ? $image->image_id : null) == $image->image_id)> Primary image</label><label class="d-block">Alt text<input class="form-control" name="images_meta[{{ $i }}][alt_text]" value="{{ old('images_meta.'.$i.'.alt_text', $image->alt_text) }}"></label><label class="d-block">Colour<select class="form-select" name="images_meta[{{ $i }}][colour_id]"><option value="">Parent gallery</option>@foreach(($masters['colours'] ?? collect())->merge($product?->images->pluck('colour')->filter() ?? collect())->unique('id') as $colour)<option value="{{ $colour->id }}" @selected(old('images_meta.'.$i.'.colour_id',$image->colour_id)==$colour->id)>{{ $colour->name }}</option>@endforeach</select></label><label>Order<input class="form-control" type="number" min="0" name="images_meta[{{ $i }}][display_order]" value="{{ old('images_meta.'.$i.'.display_order',$image->display_order) }}"></label><label class="d-block text-danger"><input type="checkbox" name="remove_images[]" value="{{ $image->image_id }}" @checked(in_array($image->image_id,old('remove_images',[])))> Remove image</label></div>@endforeach</div>
            <label class="form-label" for="product_images">Add gallery images</label><input type="file" id="product_images" name="product_images[]" accept="image/jpeg,image/png,image/webp" multiple class="form-control"><div id="new-image-previews" class="row mt-3"></div>
        </div></div>
        <div class="card"><div class="card-header"><h5 class="mb-0">6. Description &amp; Care Instructions</h5></div><div class="card-body row">
            @include('Product.field', ['name'=>'product_desc','label'=>'Description','value'=>$product?->description ?? '', 'type'=>'textarea','column'=>'col-md-6'])
            @include('Product.field', ['name'=>'product_highlights','label'=>'Product Highlights','value'=>$product?->product_highlights ?? $product?->health_benefit ?? '', 'type'=>'textarea','column'=>'col-md-6'])
            @include('Product.field', ['name'=>'care_instructions','label'=>'Wash and care instructions','value'=>$product?->care_instructions ?? '', 'type'=>'textarea','column'=>'col-md-6'])
            @include('Product.field', ['name'=>'country_of_origin','label'=>'Country of origin','value'=>$product?->country_of_origin ?? ''])
            @include('Product.field', ['name'=>'manufacturer_information','label'=>'Manufacturer information (optional)','value'=>$product?->manufacturer_information ?? '', 'type'=>'textarea'])
            <div class="col-12 mb-3">@foreach($product?->descriptionImages ?? [] as $image)<label class="me-3"><img class="catalogue-image" src="{{ asset('storage/'.$image->image_name) }}" alt="Description image"><input type="checkbox" name="remove_description_images[]" value="{{ $image->id }}" @checked(in_array($image->id,old('remove_description_images',[])))> Remove</label>@endforeach<label class="form-label d-block" for="desc_images">Description images</label><input type="file" class="form-control" id="desc_images" name="desc_images[]" accept="image/jpeg,image/png,image/webp" multiple><div id="description-previews"></div></div>
        </div></div>
        <div class="card"><div class="card-header"><h5 class="mb-0">7. Shipping &amp; Packaging</h5></div><div class="card-body row">
            @include('Product.field', ['name'=>'product_unit','label'=>'Product unit','options'=>$units->pluck('unit_name','unit_id'),'value'=>$editing ? $product->unit_id : $units->first(fn($u)=>strcasecmp($u->unit_name,'Pieces')===0)?->unit_id])
            @include('Product.field', ['name'=>'package_type','label'=>'Package type','options'=>$package_types->pluck('package_type','package_id'),'value'=>$product?->package_type_id ?? ''])
            @include('Product.field', ['name'=>'package_weight','label'=>'Package weight','value'=>$product?->package_weight ?? '', 'type'=>'number'])
            @include('Product.field', ['name'=>'product_weight','label'=>'Weight unit','options'=>$weights->pluck('weight_name','weight_id'),'value'=>$product?->weight_id ?? ''])
            @foreach(['length','width','height'] as $dim)<div class="col-md-2 mb-3"><label for="dimension-{{ $dim }}">{{ ucfirst($dim) }}</label><input type="number" min="0" step="0.01" class="form-control" id="dimension-{{ $dim }}" name="package_dimensions[{{ $dim }}]" value="{{ old('package_dimensions.'.$dim,$product?->package_dimensions[$dim] ?? '') }}"></div>@endforeach
            <div class="col-md-2"><label for="dimension-unit">Dimension unit</label><select id="dimension-unit" name="package_dimensions[unit]" class="form-select">@foreach(['cm','inches'] as $unit)<option @selected(old('package_dimensions.unit',$product?->package_dimensions['unit'] ?? 'cm')===$unit)>{{ $unit }}</option>@endforeach</select></div>
        </div></div>
        <div class="card"><div class="card-header"><h5 class="mb-0">8. SEO Information</h5></div><div class="card-body row">
            @include('Product.field', ['name'=>'slug','label'=>'Stable URL slug','value'=>$product?->slug ?? ''])
            @include('Product.field', ['name'=>'meta_title','label'=>'Meta title','value'=>$product?->meta_title ?? ''])
            @include('Product.field', ['name'=>'canonical_url','label'=>'Canonical product URL','value'=>$product?->canonical_url ?? '', 'type'=>'url'])
            @include('Product.field', ['name'=>'meta_description','label'=>'Meta description','value'=>$product?->meta_description ?? '', 'type'=>'textarea','column'=>'col-12'])
        </div></div>
        <div class="d-flex justify-content-end mb-4"><button type="submit" class="btn btn-primary px-5" id="save-product">{{ $editing ? 'Save product' : 'Create product' }}</button></div>
    </form>
    @if($editing && $product->variant_inventory)<div class="card"><div class="card-header"><h5 class="mb-0">Authorized stock adjustments</h5></div><div class="card-body"><p>Enter a signed quantity (+ additions, − deductions), with a reason. Repeated submissions are applied once.</p>@foreach($product->variants as $variant)<form method="POST" action="{{ route('variants.adjust', [$product,$variant->variant_id]) }}" class="row g-2 mb-3">@csrf<input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}"><div class="col-md-4"><strong>{{ $variant->sku }}</strong> · {{ $variant->colour?->name }} / {{ $variant->size?->size_name }} · {{ $variant->stock }} available</div><div class="col-md-2"><input class="form-control" type="number" name="delta" required placeholder="± quantity" aria-label="Quantity adjustment for {{ $variant->sku }}"></div><div class="col-md-4"><input class="form-control" name="reason" required minlength="5" placeholder="Adjustment / approved restock reason" aria-label="Reason for {{ $variant->sku }}"></div><div class="col-md-2"><button class="btn btn-outline-primary">Adjust stock</button></div></form>@endforeach</div></div>@endif
</div></div><x-footer /></div>
@push('page-scripts')
<script src="{{ asset('assets/libs/select2/js/select2.min.js') }}"></script>
<script>window.clothingProductForm = {{ \Illuminate\Support\Js::from(['variants'=>$variantRows,'sizes'=>$sizes->map(fn($s)=>['id'=>$s->size_id,'name'=>$s->size_name,'group'=>$s->size_group_id]),'savedSizes'=>$editing ? $product->variants->pluck('size')->filter()->unique('size_id')->map(fn($s)=>['id'=>$s->size_id,'name'=>$s->size_name,'group'=>$s->size_group_id])->values() : [],'colours'=>$masters['colours'] ?? [],'savedColours'=>$editing ? $product->variants->pluck('colour')->filter()->unique('id')->values() : [],'categories'=>$categories->map(fn($c)=>['id'=>$c->categ_id,'fields'=>$c->clothing_fields]),'subcategories'=>$subcategories,'charts'=>$sizeCharts]) }};</script>
<script src="{{ asset('assets/js/clothing-product-form.js') }}"></script>
@endpush
