<?php

namespace App\Services\Catalogue;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockManagement;
use App\Services\Storefront\CatalogInvalidation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ProductInventoryService
{
    // All callers acquire customer/order locks first, then products ascending, then variants ascending.
    // A parent lock serializes aggregate updates and metadata/variant administration.
    public function move(int $productId, ?int $variantId, int $delta, string $key, string $reason): void
    {
        DB::transaction(function () use ($productId, $variantId, $delta, $key, $reason) {
            $product = Product::whereKey($productId)->lockForUpdate()->firstOrFail();
            $previous = StockManagement::where('event_key', $key)->lockForUpdate()->first();
            if ($previous) {
                abort_unless((int) $previous->product_id === $productId && $previous->variant_id === $variantId
                    && (int) $previous->quantity === abs($delta) && $previous->stock_status === ($delta < 0 ? 'out_stock' : 'in_stock'), 409, 'This inventory key was already used for a different adjustment.');

                return;
            }
            if ($product->variant_inventory) {
                $variant = ProductVariant::where('product_id', $productId)->whereKey($variantId)->lockForUpdate()->first();
                abort_unless($variant, 409, 'A valid sellable variant is required.');
                if ($delta < 0 && (! $variant->status || (int) $product->status !== 1)) {
                    throw ValidationException::withMessages(['stock' => 'This variant is inactive.']);
                }
                $query = ProductVariant::whereKey($variantId);
            } else {
                abort_if($variantId !== null, 409, 'Product inventory has not been migrated.');
                $query = Product::whereKey($productId);
            }
            if ($delta < 0) {
                $changed = $query->where('stock', '>=', -$delta)->decrement('stock', -$delta, ['updated_at' => now()]);
                if ($changed !== 1) {
                    throw ValidationException::withMessages(['stock' => 'Insufficient available stock.']);
                }
            } elseif ($delta > 0) {
                if ($query->where('stock', '<=', 2147483647 - $delta)->increment('stock', $delta, ['updated_at' => now()]) !== 1) {
                    throw ValidationException::withMessages(['stock' => 'Stock exceeds the supported inventory limit.']);
                }
            }
            StockManagement::create(['product_id' => $productId, 'variant_id' => $variantId, 'quantity' => abs($delta),
                'stock_status' => $delta < 0 ? 'out_stock' : 'in_stock', 'event_key' => $key, 'notes' => $reason]);
            if ($product->variant_inventory) {
                $this->aggregate($productId);
            }
            app(CatalogInvalidation::class)->changed();
            DB::afterCommit(function () use ($productId, $variantId) {
                $variant = $variantId ? ProductVariant::find($variantId) : null;
                if ($variant && $variant->stock <= $variant->minimum_stock) {
                    \App\Models\Notification::firstOrCreate(['notifiable_id' => $variantId, 'notifiable_type' => ProductVariant::class, 'type' => 'stock', 'is_read' => 0],
                        ['user_id' => 1, 'title' => 'Stock Low Warning - '.$variant->sku, 'message' => 'Variant available stock reached its minimum threshold.', 'data' => ['product_id' => $productId, 'sku' => $variant->sku]]);
                }
            });
        }, 5);
    }

    public function aggregate(int $product): void
    {
        DB::transaction(function () use ($product) {
            // Current locking reads avoid a stale repeatable-read snapshot established by an outer transaction.
            DB::table('products')->where('product_id', $product)->lockForUpdate()->first();
            // Includes inactive variants: disabling a listing never destroys physical inventory.
            $total = DB::table('product_variants')->where('product_id', $product)->orderBy('variant_id')->lockForUpdate()->get(['stock'])->sum('stock');
            if ($total > 2147483647) {
                throw ValidationException::withMessages(['stock' => 'Total stock exceeds the supported inventory limit.']);
            }
            DB::table('products')->where('product_id', $product)->update(['stock' => $total]);
        }, 5);
    }
}
