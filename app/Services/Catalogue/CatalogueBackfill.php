<?php

namespace App\Services\Catalogue;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CatalogueBackfill
{
    public function report(): array
    {
        $drift = DB::table('products as p')->where('p.variant_inventory', true)
            ->whereRaw('p.stock != (SELECT COALESCE(SUM(v.stock),0) FROM product_variants v WHERE v.product_id = p.product_id)')->count();

        return ['products' => DB::table('products')->count(), 'awaiting_cutover' => DB::table('products')->where('variant_inventory', false)->count(),
            'parent_available' => (int) DB::table('products')->sum('stock'), 'variant_available' => (int) DB::table('product_variants')->sum('stock'), 'aggregate_mismatches' => $drift,
            'negative_legacy_stock' => DB::table('products')->where('stock', '<', 0)->count(),
            'legacy_reservations' => DB::table('storefront_checkouts')->where('state', 'reserved')->whereIn('order_id', DB::table('order_items')->whereNull('variant_id')->select('order_id'))->count(),
            'legacy_pending_orders' => DB::table('orders as o')->where('payment_status', 'unpaid')->whereIn('status', ['ordered', 'processing'])->whereNotIn('order_id', DB::table('storefront_checkouts')->select('order_id'))->count(),
            'unmapped_cart_options' => DB::table('carts')->whereNull('variant_id')->whereNotNull('options')->whereNotIn('options', ['', 'null', '[]', '{}'])->count(),
            'historical_order_items_without_variant' => DB::table('order_items')->whereNull('variant_id')->count()];
    }

    public function apply(): array
    {
        if (! app()->environment('testing') && ! app()->isDownForMaintenance()) {
            throw new \RuntimeException('Cutover requires maintenance mode and stopped checkout/queue workers. Run the dry-run report first.');
        }
        $report = $this->report();
        foreach (['legacy_reservations', 'legacy_pending_orders', 'negative_legacy_stock', 'unmapped_cart_options', 'aggregate_mismatches'] as $key) {
            if ($report[$key]) {
                throw new \RuntimeException('Cutover blocked: '.$key.' = '.$report[$key].'. Reconcile without deleting records.');
            }
        }
        DB::transaction(function () {
            foreach (Product::orderBy('product_id')->lockForUpdate()->get() as $product) {
                if (! $product->public_id) {
                    $product->public_id = (string) Str::uuid();
                }
                if (! $product->style_code) {
                    $product->style_code = 'LEGACY-'.$product->product_id;
                }
                if (! $product->slug) {
                    $product->slug = Str::slug($product->product_name).'-'.$product->product_id;
                }
                if ($product->product_highlights === null) {
                    $product->product_highlights = $product->health_benefit;
                }
                if (! $product->variant_inventory) {
                    if ($product->variants()->exists()) {
                        throw new \RuntimeException('Unmigrated product already has variants: '.$product->product_id);
                    }
                    $variant = ProductVariant::create(['product_id' => $product->product_id, 'size_id' => $product->size_id, 'colour_id' => null,
                        'sku' => 'LEGACY-'.$product->product_id.'-DEFAULT', 'stock' => $product->stock, 'minimum_stock' => max(0, $product->minimum_stock), 'status' => true]);
                    // This is a transfer of the source of truth, not another opening-stock movement.
                    $carts = DB::table('carts')->where('product_id', $product->product_id)->whereNull('variant_id')->orderBy('cart_id')->lockForUpdate()->get();
                    foreach ($carts->groupBy(fn ($c) => $c->user_id ? 'u:'.$c->user_id : 's:'.$c->session_id) as $entries) {
                        $first = $entries->first();
                        DB::table('carts')->where('cart_id', $first->cart_id)->update(['variant_id' => $variant->variant_id, 'quantity' => $entries->sum('quantity')]);
                        // Retain duplicate legacy line rows for audit with zero quantity; exclude from checkout.
                        // No cart or financial record is deleted by the backfill.
                        DB::table('carts')->whereIn('cart_id', $entries->skip(1)->pluck('cart_id'))->update(['quantity' => 0]);
                    }
                    $product->variant_inventory = true;
                }
                $product->saveQuietly();
            }
            app(\App\Services\Storefront\CatalogInvalidation::class)->changed();
        });

        return $this->report();
    }
}
