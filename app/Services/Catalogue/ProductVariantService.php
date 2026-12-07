<?php

namespace App\Services\Catalogue;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class ProductVariantService
{
    public function resolve(Product $product, ?int $id, bool $lock = false, bool $active = true): ?ProductVariant
    {
        if (! $product->variant_inventory) {
            if ($id !== null) {
                throw ValidationException::withMessages(['variant_id' => 'This product does not have migrated variants.']);
            }

            return null;
        }
        $query = $product->variants();
        if ($id === null) {
            // Inactive siblings still make an omitted selection ambiguous.
            if ((clone $query)->count() !== 1) {
                throw ValidationException::withMessages(['variant_id' => 'Choose a colour and size.']);
            }
        } else {
            $query->whereKey($id);
        }
        $variant = ($lock ? $query->lockForUpdate() : $query)->first();
        if (! $variant || ($active && ! $variant->status)) {
            throw ValidationException::withMessages(['variant_id' => 'The selected variant is unavailable.']);
        }

        return $variant;
    }

    public function save(Product $product, array $rows): void
    {
        foreach ($rows as $row) {
            $id = $row['variant_id'] ?? null;
            $variant = $id ? $product->variants()->whereKey($id)->lockForUpdate()->firstOrFail() : new ProductVariant(['product_id' => $product->product_id, 'stock' => 0]);
            // Never rewrite an existing combination: its identity is referenced by orders and images.
            if ($id && ((string) $variant->colour_id !== (string) ($row['colour_id'] ?? '') || (string) $variant->size_id !== (string) ($row['size_id'] ?? ''))) {
                throw ValidationException::withMessages(['variants' => 'Existing variant combinations are immutable. Add a new combination instead.']);
            }
            if ($id && ! ($row['status'] ?? true) && (
                $variant->orderItems()->whereHas('order', fn ($q) => $q->whereIn('status', ['ordered', 'processing', 'shipped', 'reissued']))->exists()
                || (Schema::hasTable('storefront_replacement_reservations')
                    && DB::table('storefront_replacement_reservations')->where('replacement_variant_id', $id)->where('state', 'reserved')->exists())
            )) {
                throw ValidationException::withMessages(['variants' => 'A variant with outstanding orders or replacement reservations must remain active.']);
            }
            $variant->fill(collect($row)->only(['colour_id', 'size_id', 'sku', 'barcode', 'minimum_stock', 'mrp', 'retail', 'wholesale', 'special_price', 'status'])->all())->save();
            if (! $id) {
                app(ProductInventoryService::class)->move($product->product_id, $variant->variant_id, (int) ($row['opening_stock'] ?? 0), 'opening:'.$variant->variant_id, 'Opening variant stock');
            }
        }
        // Omitting a saved row never deletes or deactivates it.
        app(ProductInventoryService::class)->aggregate($product->product_id);
    }
}
