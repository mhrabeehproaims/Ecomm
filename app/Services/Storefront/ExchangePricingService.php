<?php

namespace App\Services\Storefront;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Catalogue\ProductPricingService;
use Illuminate\Support\Facades\DB;

final class ExchangePricingService
{
    public function evaluate(
        object $orderItem,
        object $product,
        ?ProductVariant $originalVariant,
        ProductVariant $replacementVariant,
        ?array $checkoutBreakdown,
        ?int $requiredQuantity = null
    ): array {
        $origVariantId = $originalVariant?->variant_id ?? ($orderItem->variant_id ? (int) $orderItem->variant_id : null);
        $replVariantId = (int) $replacementVariant->variant_id;
        $isCrossVariant = $origVariantId === null || $replVariantId !== (int) $origVariantId;

        $checkoutItems = $checkoutBreakdown['items'] ?? [];
        $saved = collect($checkoutItems)->first(
            fn ($line) => (int) ($line['product_id'] ?? 0) === (int) $orderItem->product_id
                && (int) ($line['variant_id'] ?? 0) === (int) ($origVariantId ?? 0)
        );

        $origSnapshot = $this->snapshotVariant($originalVariant, $orderItem, $saved);
        $replSnapshot = $this->snapshotReplacementVariant($product, $replacementVariant);

        $baseResult = [
            'is_variant_exchange' => $isCrossVariant,
            'original_variant_id' => $origVariantId,
            'replacement_variant_id' => $replVariantId,
            'original_variant_snapshot' => $origSnapshot,
            'replacement_variant_snapshot' => $replSnapshot,
            'original_unit_minor' => isset($saved['unit_minor']) ? (int) $saved['unit_minor'] : null,
            'original_actual_minor' => isset($saved['actual_minor']) ? (int) $saved['actual_minor'] : null,
            'original_net_unit_minor' => isset($saved['total_minor'])
                ? Money::ratio((int) $saved['total_minor'], 1, max(1, (int) ($saved['quantity'] ?? $orderItem->quantity)))
                : null,
            'replacement_unit_minor' => null,
            'replacement_actual_minor' => null,
            'price_difference_minor' => 0,
            'commercial_eligibility_status' => 'disabled',
            'eligible' => false,
            'reason' => null,
        ];

        if ((int) $replacementVariant->product_id !== (int) $orderItem->product_id || (int) $product->product_id !== (int) $orderItem->product_id) {
            return [...$baseResult, 'commercial_eligibility_status' => 'invalid_product', 'reason' => 'Exchanges are permitted only between variants of the same parent product.'];
        }

        if ((int) $product->status !== 1 || ! (bool) $product->variant_inventory) {
            return [...$baseResult, 'commercial_eligibility_status' => 'invalid_product', 'reason' => 'Parent product is inactive or does not use variant inventory.'];
        }

        if (! $replacementVariant->status) {
            return [...$baseResult, 'commercial_eligibility_status' => 'variant_inactive', 'reason' => 'Selected replacement variant is inactive.'];
        }

        if (! $isCrossVariant) {
            if (! $saved) {
                return [...$baseResult, 'commercial_eligibility_status' => 'unverified_snapshot', 'reason' => 'Historical checkout snapshot is unavailable for replacement verification.'];
            }
            if ($requiredQuantity !== null && (int) $replacementVariant->stock < $requiredQuantity) {
                return [...$baseResult, 'commercial_eligibility_status' => 'insufficient_stock', 'reason' => 'Insufficient stock for the requested replacement quantity.'];
            }

            return [
                ...$baseResult,
                'replacement_unit_minor' => (int) $saved['unit_minor'],
                'replacement_actual_minor' => (int) $saved['actual_minor'],
                'price_difference_minor' => 0,
                'commercial_eligibility_status' => 'same_variant',
                'eligible' => true,
            ];
        }

        if (! config('storefront.variant_exchange_enabled', false)) {
            return [...$baseResult, 'commercial_eligibility_status' => 'disabled', 'reason' => 'Different-size and different-colour exchanges require commercial policy activation.'];
        }

        if (! $originalVariant) {
            return [...$baseResult, 'commercial_eligibility_status' => 'unverified_snapshot', 'reason' => 'Original purchased variant could not be resolved; manual reconciliation is required.'];
        }

        if (! $saved || ! isset($saved['actual_minor'], $saved['unit_minor'], $saved['total_minor'], $saved['tax_basis_points'], $checkoutBreakdown['address']['state'])) {
            return [...$baseResult, 'commercial_eligibility_status' => 'unverified_snapshot', 'reason' => 'Historical purchase pricing, tax, or delivery snapshot is unavailable; an equal-value exchange cannot be established.'];
        }

        $productModel = $product instanceof Product ? $product : (new Product)->newFromBuilder((array) $product);
        $pricing = app(ProductPricingService::class);
        $origCurr = $pricing->price($productModel, $originalVariant);
        $replCurr = $pricing->price($productModel, $replacementVariant);

        $histActual = (int) $saved['actual_minor'];
        $histUnit = (int) $saved['unit_minor'];
        $diffMinor = $replCurr['unit_minor'] - $histUnit;

        $baseResult['replacement_unit_minor'] = $replCurr['unit_minor'];
        $baseResult['replacement_actual_minor'] = $replCurr['actual_minor'];
        $baseResult['price_difference_minor'] = $diffMinor;

        $tax = DB::table('tax_schedules')->where('tax_id', $product->tax_schedule_id)->where('status', 1)->first();
        if (! $tax) {
            return [...$baseResult, 'commercial_eligibility_status' => 'tax_mismatch', 'reason' => 'Product tax schedule is unavailable; equal-value exchange cannot be established.'];
        }

        $rate = Money::minor($tax->tax_percentage);
        $local = $checkoutBreakdown['address']['state'] === config('storefront.origin_state');
        $gstValid = $local
            ? (Money::minor($tax->cgst) + Money::minor($tax->sgst)) === $rate
            : Money::minor($tax->igst) === $rate;

        if (! $gstValid || $rate !== (int) $saved['tax_basis_points']) {
            return [...$baseResult, 'commercial_eligibility_status' => 'tax_mismatch', 'reason' => 'Tax rates or GST configuration changed since purchase; an equal-value exchange cannot be established automatically.'];
        }

        if ($replCurr['unit_minor'] > $histUnit) {
            return [...$baseResult, 'commercial_eligibility_status' => 'price_higher', 'reason' => 'Selected replacement variant costs more than your purchased item price; additional payment collection is not supported.'];
        }

        if ($replCurr['unit_minor'] < $histUnit) {
            return [...$baseResult, 'commercial_eligibility_status' => 'price_lower', 'reason' => 'Selected replacement variant costs less than your purchased item price; automatic partial refunds are not supported.'];
        }

        if (
            $replCurr['actual_minor'] !== $histActual
            || $origCurr['actual_minor'] !== $replCurr['actual_minor']
            || $origCurr['unit_minor'] !== $replCurr['unit_minor']
            || $origCurr['mrp_minor'] !== $replCurr['mrp_minor']
        ) {
            return [...$baseResult, 'commercial_eligibility_status' => 'discount_mismatch', 'reason' => 'Historical offer, base, or variant pricing differs between the original and replacement variants; equal-value exchange cannot be established safely.'];
        }

        if ($requiredQuantity !== null && (int) $replacementVariant->stock < $requiredQuantity) {
            return [...$baseResult, 'commercial_eligibility_status' => 'insufficient_stock', 'reason' => 'Selected replacement variant does not have enough available stock.'];
        }

        return [
            ...$baseResult,
            'price_difference_minor' => 0,
            'commercial_eligibility_status' => 'equal',
            'eligible' => true,
        ];
    }

    private function snapshotVariant(?ProductVariant $variant, object $orderItem, ?array $saved): array
    {
        $orderSnap = isset($orderItem->variant_snapshot) && is_string($orderItem->variant_snapshot)
            ? json_decode($orderItem->variant_snapshot, true)
            : (is_array($orderItem->variant_snapshot ?? null) ? $orderItem->variant_snapshot : []);

        return [
            'variant_id' => $variant?->variant_id ?? ($orderItem->variant_id ? (int) $orderItem->variant_id : null),
            'sku' => $orderSnap['sku'] ?? $saved['sku'] ?? $variant?->sku,
            'size_id' => $variant?->size_id,
            'size' => $orderSnap['size'] ?? $saved['size'] ?? $variant?->size?->size_name,
            'colour_id' => $variant?->colour_id,
            'colour' => $orderSnap['colour'] ?? $saved['colour'] ?? $variant?->colour?->name,
            'name' => $orderSnap['name'] ?? $saved['name'] ?? null,
            'style_code' => $orderSnap['style_code'] ?? $saved['style_code'] ?? null,
        ];
    }

    private function snapshotReplacementVariant(object $product, ProductVariant $variant): array
    {
        $variant->loadMissing(['colour', 'size']);

        return [
            'variant_id' => (int) $variant->variant_id,
            'sku' => $variant->sku,
            'size_id' => $variant->size_id ? (int) $variant->size_id : null,
            'size' => $variant->size?->size_name,
            'colour_id' => $variant->colour_id ? (int) $variant->colour_id : null,
            'colour' => $variant->colour?->name,
            'name' => $product->product_name,
            'style_code' => $product->style_code,
        ];
    }
}
