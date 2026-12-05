<?php

namespace App\Services\Catalogue;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Storefront\Money;

final class ProductPricingService
{
    public function price(Product $product, ?ProductVariant $variant = null): array
    {
        $field = in_array($product->primary_price, ['retail', 'wholesale', 'special_price']) ? $product->primary_price : 'mrp';
        $base = $variant?->getAttribute($field) ?? $product->getAttribute($field);
        $actual = Money::minor($base);
        $offer = $product->offer_price;

        return ['actual_minor' => $actual, 'unit_minor' => $offer === null ? $actual : min($actual, Money::minor($offer)),
            'mrp_minor' => Money::minor($variant?->mrp ?? $product->mrp)];
    }
}
