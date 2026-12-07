<?php

namespace App\Services\Catalogue;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ProductService
{
    public function save(FormRequest $request, ?Product $existing = null): Product
    {
        $uploaded = [];
        try {
            return DB::transaction(function () use ($request, $existing, &$uploaded) {
                $product = $existing ? Product::whereKey($existing->product_id)->lockForUpdate()->firstOrFail() : new Product;
                $data = $request->validated();
                $mapping = ['product_name' => 'product_name', 'product_desc' => 'description', 'product_highlights' => 'product_highlights', 'category' => 'category_id', 'subcategory' => 'sub_category_id',
                    'product_brand' => 'brand_id', 'product_unit' => 'unit_id', 'product_weight' => 'weight_id', 'package_type' => 'package_type_id',
                    'product_mrp' => 'mrp', 'retail_price' => 'retail', 'wholesale_price' => 'wholesale', 'special_price' => 'special_price', 'primary_price' => 'primary_price', 'tax_schedule' => 'tax_schedule_id',
                    'product_discount' => 'discount', 'discount_type' => 'discount_type', 'hsn_code' => 'hsn_code', 'package_weight' => 'package_weight'];
                foreach ($mapping as $input => $column) {
                    if (array_key_exists($input, $data)) {
                        $product->{$column} = $data[$input];
                    }
                }
                // Explicit compatibility bridge. Existing API clients continue reading health_benefit.
                if (array_key_exists('product_highlights', $data) || array_key_exists('health_benefit', $data)) {
                    $product->product_highlights = $data['product_highlights'] ?? $data['health_benefit'] ?? null;
                    $product->health_benefit = $product->product_highlights;
                }
                foreach (array_merge(array_keys(\App\Models\ClothingMaster::PRODUCT_FIELDS), ['style_code', 'slug', 'status', 'size_chart_id', 'material_composition', 'care_instructions', 'country_of_origin', 'manufacturer_information', 'clothing_specs', 'package_dimensions', 'meta_title', 'meta_description', 'canonical_url']) as $field) {
                    if (array_key_exists($field, $data)) {
                        $product->{$field} = $existing && in_array($field, ['clothing_specs', 'package_dimensions'], true) && is_array($data[$field])
                            ? array_replace($product->{$field} ?? [], $data[$field]) : $data[$field];
                    }
                }
                if (! $existing) {
                    $product->public_id = (string) Str::uuid();
                    $product->variant_inventory = true;
                    $product->stock = 0;
                }
                $product->save();
                if (! $product->style_code) {
                    $product->style_code = 'VAN-'.str_pad((string) $product->product_id, 6, '0', STR_PAD_LEFT);
                }
                if (! $product->slug) {
                    $product->slug = Str::slug($product->product_name).'-'.$product->product_id;
                }
                $product->save();
                if ($product->variant_inventory) {
                    $rows = $data['variants'] ?? ($existing ? [] : [['sku' => $product->style_code.'-DEFAULT', 'opening_stock' => $data['product_stock'] ?? 0, 'minimum_stock' => $data['minimum_stock'] ?? 0, 'size_id' => $data['product_size'] ?? null, 'status' => true]]);
                    app(ProductVariantService::class)->save($product, $rows);
                }
                app(ProductImageService::class)->save($product, $request, $uploaded);

                return $product->refresh();
            });
        } catch (\Throwable $error) {
            Storage::disk('public')->delete($uploaded);
            throw $error;
        }
    }
}
