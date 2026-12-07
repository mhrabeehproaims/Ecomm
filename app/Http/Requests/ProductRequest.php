<?php

namespace App\Http\Requests;

use App\Models\ClothingMaster;
use App\Models\Product;
use App\Models\Size;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

abstract class ProductRequest extends FormRequest
{
    private ?\Illuminate\Support\Collection $savedVariantsForValidation = null;

    private ?object $savedProductForValidation = null;

    private function savedProductForValidation(): ?object
    {
        return $this->savedProductForValidation ??= $this->productId() ? DB::table('products')->where('product_id', $this->productId())->first() : null;
    }

    private function sameSavedProductValue(string $field): bool
    {
        $value = $this->input($field);

        return is_scalar($value) && (string) ($this->savedProductForValidation()?->{$field} ?? '') === (string) $value;
    }

    private function savedVariantsForValidation(): \Illuminate\Support\Collection
    {
        return $this->savedVariantsForValidation ??= $this->productId()
            ? DB::table('product_variants')->where('product_id', $this->productId())->get(['variant_id', 'colour_id', 'size_id'])->keyBy('variant_id')
            : collect();
    }

    public function authorize(): bool
    {
        return Gate::allows('manage-catalogue');
    }

    protected function productId(): ?int
    {
        $p = $this->route('product');

        return $p instanceof Product ? $p->product_id : ($p ? (int) $p : null);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('variants') && is_array($this->variants)) {
            $this->merge(['variants' => array_map(function ($row) {
                if (! is_array($row)) {
                    return $row;
                }
                if (isset($row['sku']) && is_string($row['sku'])) {
                    $row['sku'] = strtoupper(trim($row['sku']));
                }
                if (($row['barcode'] ?? null) === '') {
                    $row['barcode'] = null;
                }

                return $row;
            }, $this->variants)]);
        }
    }

    public function rules(): array
    {
        $id = $this->productId();
        $active = fn ($table, $key) => Rule::exists($table, $key)->where('status', 1);
        $price = ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999.99'];
        $r = [
            'product_name' => 'required|string|min:2|max:150', 'product_desc' => 'nullable|string|max:50000', 'health_benefit' => 'nullable|string|max:50000', 'product_highlights' => 'nullable|string|max:50000',
            'style_code' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9_-]+$/D', Rule::unique('products')->ignore($id, 'product_id')],
            'slug' => ['nullable', 'string', 'max:180', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', Rule::unique('products')->ignore($id, 'product_id')],
            'status' => 'sometimes|boolean', 'category' => ['required', 'integer', $active('categories', 'categ_id')],
            'subcategory' => ['nullable', 'integer', $active('sub_categories', 'subCat_id')->where('cat_id', $this->input('category'))],
            'product_brand' => ['required', 'integer', $active('brands', 'brand_id')],
            'product_unit' => ['nullable', 'integer', $active('units', 'unit_id')], 'product_weight' => ['nullable', 'integer', $active('weights', 'weight_id')],
            'package_type' => ['nullable', 'integer', $active('packaging_types', 'package_id')], 'tax_schedule' => ['nullable', 'integer', $active('tax_schedules', 'tax_id')],
            'product_size' => ['nullable', 'integer', $active('sizes', 'size_id')],
            'product_stock' => $id ? 'prohibited' : 'nullable|integer|min:0|max:2147483647', 'minimum_stock' => 'nullable|integer|min:0|max:2147483647',
            'product_mrp' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:999999.99'],
            'retail_price' => [...$price, 'lte:product_mrp'], 'wholesale_price' => [...$price, 'lte:product_mrp'], 'special_price' => [...$price, 'lte:product_mrp'],
            'primary_price' => ['required', Rule::in(['mrp', 'retail', 'wholesale', 'special_price'])],
            'product_discount' => ['nullable', 'numeric', 'min:0', $this->input('discount_type') === 'percentage' ? 'max:100' : 'lte:product_mrp'],
            'discount_type' => 'nullable|in:rupee,percentage', 'hsn_code' => 'nullable|string|max:30', 'package_weight' => 'nullable|numeric|min:0|max:999999',
            'material_composition' => 'nullable|string|max:2000', 'care_instructions' => 'nullable|string|max:5000', 'country_of_origin' => 'nullable|string|max:100', 'manufacturer_information' => 'nullable|string|max:2000',
            'size_chart_id' => ['nullable', 'integer', Rule::exists('size_charts', 'id')->where('size_group_id', $this->input('size_group_id'))->when(! $this->sameSavedProductValue('size_chart_id'), fn ($rule) => $rule->where('status', 1))],
            'clothing_specs' => 'nullable|array:waist,rise,inseam,length', 'clothing_specs.*' => 'nullable|string|max:100',
            'package_dimensions' => 'nullable|array:length,width,height,unit', 'package_dimensions.length' => 'nullable|numeric|min:0', 'package_dimensions.width' => 'nullable|numeric|min:0', 'package_dimensions.height' => 'nullable|numeric|min:0', 'package_dimensions.unit' => 'nullable|in:cm,inches',
            'meta_title' => 'nullable|string|max:160', 'meta_description' => 'nullable|string|max:320', 'canonical_url' => 'nullable|url:http,https|max:500',
            'variants' => 'sometimes|array|min:1|max:500',
            'variants.*' => 'array:variant_id,colour_id,size_id,sku,barcode,opening_stock,minimum_stock,mrp,retail,wholesale,special_price,status',
            'variants.*.variant_id' => ['nullable', 'integer', 'distinct', Rule::exists('product_variants', 'variant_id')->where('product_id', $id ?? 0)],
            'variants.*.colour_id' => Rule::forEach(function ($value, $attribute) {
                if (! is_scalar($value) && $value !== null) {
                    return ['integer'];
                }
                $index = explode('.', $attribute)[1];
                $saved = $this->savedVariantsForValidation()->get($this->input("variants.$index.variant_id"));
                $rule = Rule::exists('clothing_masters', 'id')->where('kind', 'colours');
                if (! $saved || (string) $saved->colour_id !== (string) $value) {
                    $rule->where('status', 1);
                }

                return ['nullable', 'integer', $rule];
            }),
            'variants.*.size_id' => Rule::forEach(function ($value, $attribute) {
                if (! is_scalar($value) && $value !== null) {
                    return ['integer'];
                }
                $index = explode('.', $attribute)[1];
                $saved = $this->savedVariantsForValidation()->get($this->input("variants.$index.variant_id"));
                $rule = Rule::exists('sizes', 'size_id');
                if (! $saved || (string) $saved->size_id !== (string) $value) {
                    $rule->where('status', 1);
                }

                return ['nullable', 'integer', $rule];
            }),
            'variants.*.sku' => 'required|string|max:100|regex:/^[A-Z0-9_-]+$/D|distinct:ignore_case',
            'variants.*.barcode' => 'nullable|string|max:100|distinct:ignore_case', 'variants.*.opening_stock' => 'nullable|integer|min:0|max:2147483647',
            'variants.*.minimum_stock' => 'required|integer|min:0|max:2147483647', 'variants.*.status' => 'required|boolean',
            'product_images' => 'nullable|array|max:30', 'product_images.*' => 'image|mimes:jpg,jpeg,png,webp|max:5120',
            'desc_images' => 'nullable|array|max:30', 'desc_images.*' => 'image|mimes:jpg,jpeg,png,webp|max:5120',
            'remove_images' => 'nullable|array', 'remove_images.*' => ['integer', Rule::exists('product_images', 'image_id')->where('product_id', $id ?? 0)],
            'remove_description_images' => 'nullable|array', 'remove_description_images.*' => ['integer', Rule::exists('product_description_images', 'id')->where('product_id', $id ?? 0)],
            'primary_image_id' => ['nullable', 'integer', Rule::exists('product_images', 'image_id')->where('product_id', $id ?? 0)],
            'images_meta' => 'nullable|array|max:100', 'images_meta.*' => 'array:image_id,colour_id,alt_text,display_order',
            'images_meta.*.image_id' => ['required', 'integer', 'distinct', Rule::exists('product_images', 'image_id')->where('product_id', $id ?? 0)],
            'new_images_meta' => 'nullable|array|max:30', 'new_images_meta.*' => 'array:colour_id,alt_text,display_order',
        ];
        foreach (['images_meta', 'new_images_meta'] as $prefix) {
            $r[$prefix.'.*.colour_id'] = Rule::forEach(function ($value, $attribute) use ($prefix) {
                if (! is_scalar($value) && $value !== null) {
                    return ['integer'];
                }
                $index = explode('.', $attribute)[1];
                $imageId = $prefix === 'images_meta' ? $this->input("images_meta.$index.image_id") : null;
                $same = $imageId && DB::table('product_images')->where('product_id', $this->productId())->where('image_id', $imageId)->where('colour_id', $value)->exists();
                $rule = Rule::exists('clothing_masters', 'id')->where('kind', 'colours');
                if (! $same) {
                    $rule->where('status', 1);
                }

                return ['nullable', 'integer', $rule];
            });
            $r[$prefix.'.*.alt_text'] = 'nullable|string|max:200';
            $r[$prefix.'.*.display_order'] = 'nullable|integer|min:0|max:100000';
        }
        foreach (ClothingMaster::PRODUCT_FIELDS as $field => $kind) {
            $rule = Rule::exists('clothing_masters', 'id')->where('kind', $kind);
            if (! $this->sameSavedProductValue($field)) {
                $rule->where('status', 1);
            }
            $r[$field] = ['nullable', 'integer', $rule];
        }
        foreach (['mrp', 'retail', 'wholesale', 'special_price'] as $field) {
            $r['variants.*.'.$field] = $price;
        }

        return $r;
    }

    public function after(): array
    {
        return [function ($v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $selected = ['mrp' => 'product_mrp', 'retail' => 'retail_price', 'wholesale' => 'wholesale_price', 'special_price' => 'special_price'][$this->primary_price];
            if ($this->input($selected) === null) {
                $v->errors()->add($selected, 'Enter the selected primary price.');
            }
            $seen = [];
            foreach ($this->input('variants', []) as $i => $row) {
                $combo = ($row['colour_id'] ?? 0).':'.($row['size_id'] ?? 0);
                if (isset($seen[$combo])) {
                    $v->errors()->add("variants.$i.size_id", 'Duplicate colour/size combination.');
                }
                $seen[$combo] = true;
                $variantId = $row['variant_id'] ?? null;
                foreach (['sku', 'barcode'] as $field) {
                    if (! empty($row[$field]) && DB::table('product_variants')->where($field, $row[$field])->when($variantId, fn ($q) => $q->where('variant_id', '!=', $variantId))->exists()) {
                        $v->errors()->add("variants.$i.$field", 'This value is already in use.');
                    }
                }
                if ($variantId && isset($row['opening_stock'])) {
                    $v->errors()->add("variants.$i.opening_stock", 'Use a stock adjustment for saved variants.');
                }
                if (! empty($row['size_id']) && $this->filled('size_group_id') && ! Size::whereKey($row['size_id'])->where('size_group_id', $this->size_group_id)->exists()) {
                    $v->errors()->add("variants.$i.size_id", 'Size does not belong to the selected size group.');
                }
                $mrp = $row['mrp'] ?? $this->product_mrp;
                foreach (['retail', 'wholesale', 'special_price'] as $field) {
                    $parentField = ['retail' => 'retail_price', 'wholesale' => 'wholesale_price', 'special_price' => 'special_price'][$field];
                    if (($row[$field] ?? $this->input($parentField)) > $mrp) {
                        $v->errors()->add("variants.$i.$field", 'Selling price cannot exceed variant MRP.');
                    }
                }
                if ($this->productId() && DB::table('product_variants')->where('product_id', $this->productId())->where('colour_key', $row['colour_id'] ?? 0)->where('size_key', $row['size_id'] ?? 0)->when($variantId, fn ($q) => $q->where('variant_id', '!=', $variantId))->exists()) {
                    $v->errors()->add("variants.$i.size_id", 'This saved combination already exists.');
                }
            }
            $category = \App\Models\Category::find($this->category);
            if (! $this->exists('subcategory') && $this->savedProductForValidation()?->sub_category_id
                && ! DB::table('sub_categories')->where('subCat_id', $this->savedProductForValidation()->sub_category_id)->where('cat_id', $this->category)->exists()) {
                $v->errors()->add('category', 'The existing subcategory does not belong to the selected category; select or clear it.');
            }
            foreach (($category?->clothing_fields['required'] ?? []) as $field) {
                if (! $this->filled($field)) {
                    $v->errors()->add($field, 'Required for this category.');
                }
            }
            if ($this->filled('size_chart_id')) {
                $chart = \App\Models\SizeChart::find($this->size_chart_id);
                if (($chart->category_id && $chart->category_id != $this->category) || ($chart->sub_category_id && $chart->sub_category_id != $this->subcategory)) {
                    $v->errors()->add('size_chart_id', 'The chart is assigned to another category or subcategory.');
                }
            }
        }];
    }
}
