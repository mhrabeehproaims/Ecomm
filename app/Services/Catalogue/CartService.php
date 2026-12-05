<?php

namespace App\Services\Catalogue;

use App\Models\Cart;
use App\Models\Product;
use App\Services\Storefront\CheckoutService;
use App\Services\Storefront\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CartService
{
    public function mutate(int $customer, int $productId, ?int $variantId, string $action, int $quantity = 0, ?int $cartId = null): ?Cart
    {
        return DB::transaction(function () use ($customer, $productId, $variantId, $action, $quantity, $cartId) {
            app(CheckoutService::class)->lockCustomer($customer);
            $product = Product::whereKey($productId)->lockForUpdate()->firstOrFail();
            if ($cartId) {
                $owned = Cart::where('user_id', $customer)->whereKey($cartId)->where('product_id', $productId)->firstOrFail();
                if ($variantId !== null && $owned->variant_id !== $variantId) {
                    abort(404);
                }
                $variantId = $owned->variant_id;
            }
            $variant = app(ProductVariantService::class)->resolve($product, $variantId, true, $action !== 'remove');
            $entries = Cart::where('user_id', $customer)->where('product_id', $productId)->where('variant_id', $variant?->variant_id)->where('quantity', '>', 0)->orderBy('cart_id')->lockForUpdate()->get();
            if ($action === 'remove') {
                abort_if($entries->isEmpty(), 404, 'Item not found in cart.');
                Cart::whereIn('cart_id', $entries->pluck('cart_id'))->delete();

                return null;
            }
            if ($action !== 'add' && $entries->isEmpty()) {
                abort(404, 'Item not found in cart.');
            }
            $count = $action === 'add' ? $entries->sum('quantity') + $quantity : $quantity;
            if ((int) $product->status !== 1 || $count < 1 || $count > min(99, $variant?->stock ?? $product->stock)) {
                throw ValidationException::withMessages(['quantity' => 'Insufficient available stock.']);
            }
            $cart = $entries->first() ?? new Cart(['user_id' => $customer, 'product_id' => $productId, 'variant_id' => $variant?->variant_id, 'quantity' => 0]);
            $cart->quantity = $count;
            $cart->price = Money::decimal(app(ProductPricingService::class)->price($product, $variant)['unit_minor']);
            $cart->save();
            Cart::whereIn('cart_id', $entries->skip(1)->pluck('cart_id'))->delete();

            return $cart;
        }, 5);
    }
}
