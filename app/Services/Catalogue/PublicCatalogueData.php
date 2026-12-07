<?php

namespace App\Services\Catalogue;

use App\Models\Product;
use App\Services\Storefront\Money;

final class PublicCatalogueData
{
    public function for(Product $product): array
    {
        $variants = $product->variant_inventory ? $product->variants->filter->status->values()->map(function ($variant) use ($product) {
            $price = app(ProductPricingService::class)->price($product, $variant);

            return ['variant_id' => $variant->variant_id, 'sku' => $variant->sku, 'colour_id' => $variant->colour_id, 'size_id' => $variant->size_id,
                'colour' => $variant->colour?->name, 'hex' => $variant->colour?->hex, 'swatch_image' => $variant->colour?->swatch_image,
                'size' => $variant->size?->size_name, 'available' => $variant->stock > 0, 'stock' => min(99, $variant->stock),
                'price' => Money::decimal($price['unit_minor']), 'mrp' => Money::decimal($price['mrp_minor'])];
        }) : collect();
        $chart = $product->sizeChart;
        $specs = [];
        foreach (['fabric', 'pattern', 'fitType', 'sleeveType', 'neckType', 'occasion', 'targetGroup', 'sizeGroup'] as $relation) {
            $specs[$relation] = $product->{$relation}?->name;
        }
        $base = app(ProductPricingService::class)->price($product);

        $chartSizes = $chart && $chart->status && is_array($chart->measurements)
            ? \App\Models\Size::whereIn('size_id', array_map('intval', array_keys($chart->measurements)))->pluck('size_name', 'size_id')
            : collect();

        return ['public_id' => $product->public_id ?? 'legacy-'.$product->product_id, 'style_code' => $product->style_code, 'slug' => $product->slug,
            'variant_inventory' => (bool) $product->variant_inventory, 'product_highlights' => $product->product_highlights ?? $product->health_benefit,
            'care_instructions' => $product->care_instructions, 'material_composition' => $product->material_composition, 'country_of_origin' => $product->country_of_origin,
            'specifications' => $specs + ($product->clothing_specs ?? []),
            'variants' => $variants->all(), 'colours' => $variants->whereNotNull('colour_id')->unique('colour_id')->map(fn ($v) => collect($v)->only(['colour_id', 'colour', 'hex', 'swatch_image']))->values()->all(),
            'sizes' => $variants->whereNotNull('size_id')->unique('size_id')->map(fn ($v) => collect($v)->only(['size_id', 'size']))->values()->all(),
            'effective_price' => $variants->isNotEmpty() ? $variants->min('price') : Money::decimal($base['unit_minor']),
            'gallery' => $product->images->map(fn ($image) => ['id' => $image->image_id, 'path' => $image->image_path, 'colour_id' => $image->colour_id, 'alt' => $image->alt_text ?? $product->product_name, 'primary' => (bool) $image->is_primary, 'order' => $image->display_order])->values()->all(),
            'size_chart' => $chart && $chart->status ? ['name' => $chart->name, 'unit' => $chart->measurement_unit, 'definitions' => $chart->definitions,
                'measurements' => collect($chart->measurements)->map(fn ($values, $sizeId) => ['size_id' => (int) $sizeId, 'size' => $chartSizes->get((int) $sizeId), 'values' => $values])->values()->all(), 'instructions' => $chart->instructions] : null,
            'seo' => ['title' => $product->meta_title, 'description' => $product->meta_description, 'canonical' => $product->canonical_url],
            // Keep the legacy field names without exposing confidential wholesale/operational data.
            'wholesale' => null, 'minimum_stock' => null,
            'stock' => $product->variant_inventory ? min(99, $variants->sum('stock')) : min(99, max(0, $product->stock))];
    }
}
