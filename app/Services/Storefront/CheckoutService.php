<?php

namespace App\Services\Storefront;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CheckoutService
{
    public function quote(int $customer, int $address, string $coupon, string $method): array
    {
        CheckoutAccess::assertEnabled();
        $payload = DB::transaction(function () use ($customer, $address, $coupon, $method) {
            $this->lockCustomer($customer);

            return app(CheckoutPricing::class)->calculate($customer, $address, $coupon, $method, true);
        }, 5);
        $id = (string) Str::uuid();
        $expires = now()->addMinutes(config('storefront.quote_minutes'));
        DB::table('storefront_quotes')->insert(['id' => $id, 'customer_id' => $customer, 'payload' => json_encode($payload),
            'fingerprint' => $this->fingerprint($payload), 'expires_at' => $expires, 'created_at' => now(), 'updated_at' => now()]);

        return ['quote_id' => $id, 'expires_at' => $expires->toIso8601String(), ...$payload];
    }

    public function place(int $customer, string $quoteId, string $key): array
    {
        CheckoutAccess::assertEnabled();

        return DB::transaction(function () use ($customer, $quoteId, $key) {
            $this->lockCustomer($customer);
            $previous = DB::table('storefront_checkouts')->where('customer_id', $customer)->where('idempotency_key', $key)->first();
            if ($previous) {
                abort_unless($previous->quote_id === $quoteId, 409, 'This submission key belongs to a different quote.');

                return $this->order($customer, $previous->order_id);
            }
            $quote = DB::table('storefront_quotes')->where('customer_id', $customer)->where('id', $quoteId)->lockForUpdate()->first();
            abort_unless($quote, 404, 'Quote not found.');
            if ($quote->consumed_order_id) {
                return $this->order($customer, $quote->consumed_order_id);
            }
            abort_if(now()->greaterThanOrEqualTo($quote->expires_at), 409, 'This quote expired. Review a new quote before ordering.');
            $pending = DB::table('storefront_checkouts')->where('customer_id', $customer)->where('state', 'reserved')->first();
            abort_if($pending, 409, 'An unpaid order is already reserved. Open your order history to pay or cancel it.');
            $old = json_decode($quote->payload, true, flags: JSON_THROW_ON_ERROR);
            $fresh = app(CheckoutPricing::class)->calculate($customer, $old['address']['address_id'], $old['coupon']['code'] ?? '', $old['payment_method'], true);
            abort_unless(hash_equals($quote->fingerprint, $this->fingerprint($fresh)), 409, 'Your bag, address, prices or delivery quote changed. Review a new quote.');
            $now = now();
            $deliverySnapshot = $fresh['delivery'] ?? null;
            $deliveryMethod = $deliverySnapshot['method'] ?? (($fresh['delivery_policy'] ?? null) === CheckoutAccess::DELIVERY_MANUAL ? CheckoutAccess::DELIVERY_MANUAL : null);
            $orderId = DB::table('orders')->insertGetId(['customer_id' => $customer, 'total_amount' => Money::decimal($fresh['total_minor']),
                'discount' => Money::decimal($fresh['discount_minor']), 'total_tax_amount' => Money::decimal($fresh['tax_minor']),
                'status' => 'ordered', 'payment_method' => $fresh['payment_method'], 'payment_status' => 'unpaid', 'paid_at' => null,
                'delivery_state' => $fresh['address']['state'], 'delivery_charge' => Money::decimal($fresh['shipping_minor']),
                'delivery_distance_m' => $deliverySnapshot['distance_m'] ?? null,
                'delivery_method' => $deliveryMethod,
                'delivery_rate_id' => $deliverySnapshot['rate_id'] ?? null,
                'delivery_rate_name' => $deliverySnapshot['rate_name'] ?? null,
                'coupon_id' => $fresh['coupon']['id'] ?? null, 'coupon_code' => $fresh['coupon']['code'] ?? null,
                'coupon_discount' => $fresh['coupon']['value'] ?? null, 'coupon_discount_type' => $fresh['coupon']['type'] ?? null,
                'created_at' => $now, 'updated_at' => $now], 'order_id');
            foreach ($fresh['items'] as $line) {
                app(\App\Services\Catalogue\ProductInventoryService::class)->move($line['product_id'], $line['variant_id'] ?? null, -$line['quantity'],
                    'reserve:'.$orderId.':'.($line['variant_id'] ?? 'p'.$line['product_id']), 'Reserved for storefront order #'.$orderId);
                $local = $fresh['address']['state'] === config('storefront.origin_state');
                $cgst = $local && $line['tax_basis_points'] > 0 ? Money::ratio($line['tax_minor'], $line['cgst_basis_points'], $line['tax_basis_points']) : 0;
                DB::table('order_items')->insert(['order_id' => $orderId, 'product_id' => $line['product_id'], 'variant_id' => $line['variant_id'] ?? null, 'variant_snapshot' => json_encode(collect($line)->except(['cart', 'return_policy'])->all()), 'quantity' => $line['quantity'],
                    'actual_price' => Money::decimal($line['actual_minor']), 'price' => Money::decimal(Money::ratio($line['total_minor'], 1, $line['quantity'])),
                    'discountPerUnit' => Money::decimal(Money::ratio($line['discount_minor'], 1, $line['quantity'])),
                    'total' => Money::decimal($line['total_minor']), 'tax_percent' => Money::decimal($line['tax_basis_points']),
                    'cgst_percent' => Money::decimal($line['cgst_basis_points']), 'sgst_percent' => Money::decimal($line['sgst_basis_points']),
                    'igst_percent' => Money::decimal($line['igst_basis_points']),
                    'amount_wo_tax' => Money::decimal($line['base_minor']), 'cgst_amount' => Money::decimal($cgst),
                    'sgst_amount' => Money::decimal($local ? $line['tax_minor'] - $cgst : 0), 'igst_amount' => Money::decimal($local ? 0 : $line['tax_minor']),
                    'offer_applied' => $line['unit_minor'] < $line['actual_minor'], 'created_at' => $now, 'updated_at' => $now]);
                Outbox::record('stock:'.$orderId.':'.($line['variant_id'] ?? 'p'.$line['product_id']).':reserved', 'stock.changed', ['product_id' => $line['product_id']]);
            }
            DB::table('storefront_checkouts')->insert(['order_id' => $orderId, 'customer_id' => $customer, 'quote_id' => $quoteId,
                'idempotency_key' => $key, 'state' => 'reserved', 'expires_at' => now()->addMinutes(config('storefront.reservation_minutes')),
                'address_snapshot' => json_encode($fresh['address']), 'breakdown' => json_encode($fresh), 'coupon_id' => $fresh['coupon']['id'] ?? null,
                'created_at' => $now, 'updated_at' => $now]);
            DB::table('storefront_quotes')->where('id', $quoteId)->update(['consumed_order_id' => $orderId, 'updated_at' => $now]);
            DB::table('order_status_logs')->insert(['order_id' => $orderId, 'status' => 'ordered', 'changed_by' => null,
                'remarks' => 'Storefront order created', 'changed_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
            if ($fresh['payment_method'] === 'cod') {
                $this->commit($orderId);
            }
            Outbox::record('order.created:'.$orderId, 'order.created', ['order_id' => $orderId]);

            return $this->order($customer, $orderId);
        }, 5);
    }

    public function lockCustomer(int $customer, bool $active = true): void
    {
        $user = DB::table('customers')->where('customer_id', $customer)->lockForUpdate()->first();
        abort_unless($user && (! $active || (int) $user->status === 1), 403, 'This account is inactive.');
    }

    public function order(int $customer, int $orderId): array
    {
        $order = DB::table('orders')->where('customer_id', $customer)->where('order_id', $orderId)->first();
        abort_unless($order, 404, 'Order not found.');
        $checkout = DB::table('storefront_checkouts')->where('order_id', $orderId)->first();

        return [...(array) $order, 'checkout_state' => $checkout?->state,
            'address_snapshot' => $checkout ? json_decode($checkout->address_snapshot, true) : null,
            'quote' => $checkout ? json_decode($checkout->breakdown, true) : null, 'reservation_expires_at' => $checkout?->expires_at];
    }

    // Caller holds the checkout/order locks and an enclosing transaction.
    public function commit(int $orderId): void
    {
        $checkout = DB::table('storefront_checkouts')->where('order_id', $orderId)->lockForUpdate()->first();
        if (! $checkout || $checkout->state !== 'reserved') {
            return;
        }
        $data = json_decode($checkout->breakdown, true);
        if ($data['coupon']) {
            DB::table('coupon_usages')->insert(['coupon_id' => $data['coupon']['id'], 'customer_id' => $checkout->customer_id, 'order_id' => $orderId,
                'discount_amount' => intdiv($data['discount_minor'], 100), 'discount_amount_minor' => $data['discount_minor'],
                'discount_type' => $data['coupon']['type'], 'usage_count' => 1, 'used_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ($data['items'] as $line) {
            foreach ($line['cart'] as $entry) {
                $cart = DB::table('carts')->where('cart_id', $entry['id'])->where('user_id', $checkout->customer_id)->where('product_id', $line['product_id'])->where('variant_id', $line['variant_id'] ?? null)->lockForUpdate()->first();
                if (! $cart) {
                    continue;
                }
                if ($cart->quantity <= $entry['quantity']) {
                    DB::table('carts')->where('cart_id', $cart->cart_id)->delete();
                } else {
                    DB::table('carts')->where('cart_id', $cart->cart_id)->decrement('quantity', $entry['quantity']);
                }
            }
        }
        DB::table('storefront_checkouts')->where('order_id', $orderId)->update(['state' => 'committed', 'committed_at' => now(), 'updated_at' => now()]);
        $orderRow = DB::table('orders')->where('order_id', $orderId)->first(['payment_method', 'total_amount']);
        \App\Models\Notification::firstOrCreate(
            [
                'type' => 'order',
                'notifiable_type' => \App\Models\Order::class,
                'notifiable_id' => $orderId,
            ],
            [
                'title' => 'New Order #VAN'.str_pad((string) $orderId, 7, '0', STR_PAD_LEFT),
                'message' => sprintf(
                    'Storefront %s order placed (₹%s).',
                    strtoupper((string) ($orderRow?->payment_method ?? 'COD')),
                    number_format((float) ($orderRow?->total_amount ?? 0), 2)
                ),
                'data' => [
                    'order_id' => $orderId,
                    'payment_method' => $orderRow?->payment_method,
                    'total_amount' => $orderRow?->total_amount,
                ],
                'is_read' => false,
            ]
        );
        Outbox::record('order.confirmed:'.$orderId, 'order.confirmed', ['order_id' => $orderId]);
        $customerId = (int) $checkout->customer_id;
        DB::afterCommit(function () use ($orderId, $customerId) {
            \Illuminate\Support\Facades\Cache::forget('notification_count');
            \Illuminate\Support\Facades\Cache::forget('unread_notification');
            app(\App\Services\Analytics\StorefrontEventTracker::class)->recordServerEvent(
                'purchase',
                $customerId,
                null,
                null,
                null,
                $orderId,
                null,
                'purchase:order:'.$orderId,
                '/orders/'.$orderId
            );
        });
    }

    public function cancelCommittedCod(int $customer, int $orderId, ?int $actorId = null): void
    {
        DB::transaction(function () use ($customer, $orderId, $actorId) {
            $this->lockCustomer($customer, false);
            $order = DB::table('orders')->where('customer_id', $customer)->where('order_id', $orderId)->lockForUpdate()->first();
            $checkout = DB::table('storefront_checkouts')->where('order_id', $orderId)->lockForUpdate()->first();
            abort_unless($order && $checkout, 404, 'Order not found.');
            if ($checkout->state === 'released' && $order->status === 'rejected') {
                return;
            }
            abort_unless(
                $checkout->state === 'committed'
                && $order->payment_method === 'cod'
                && $order->payment_status === 'unpaid'
                && $order->reference_order_id === null,
                409,
                'A committed order requires the reviewed cancellation/refund workflow; changing status cannot settle money or restock items.'
            );
            $delivered = $order->status === 'delivered'
                || DB::table('order_status_logs')->where('order_id', $orderId)->where('status', 'delivered')->exists();
            abort_if($delivered, 409, 'Delivered orders cannot be rejected; use the Returns & Exchanges workflow instead.');

            $hasActiveReturns = DB::table('sales_returns')
                ->where('order_id', $orderId)
                ->whereNotIn('status', ['rejected', 'cancelled'])
                ->exists();
            abort_if($hasActiveReturns, 409, 'Orders with active return requests cannot be rejected.');

            $ledger = FinancialLedger::balance($orderId);
            abort_if(
                $ledger['received_minor'] > 0 || $ledger['net_received_minor'] !== 0,
                409,
                'A committed order with recorded payment or collection requires the reviewed cancellation/refund workflow.'
            );

            $data = json_decode($checkout->breakdown, true);
            $items = collect($data['items'] ?? [])
                ->sortBy(fn (array $line) => sprintf('%010d:%010d', (int) $line['product_id'], (int) ($line['variant_id'] ?? 0)))
                ->values();

            foreach ($items as $line) {
                app(\App\Services\Catalogue\ProductInventoryService::class)->move(
                    (int) $line['product_id'],
                    isset($line['variant_id']) ? (int) $line['variant_id'] : null,
                    (int) $line['quantity'],
                    'release:'.$orderId.':'.($line['variant_id'] ?? 'p'.$line['product_id']),
                    'Committed COD order #'.$orderId.' rejected by admin'
                );
                Outbox::record(
                    'stock:'.$orderId.':'.($line['variant_id'] ?? 'p'.$line['product_id']).':released',
                    'stock.changed',
                    ['product_id' => $line['product_id']]
                );
            }

            $now = now();
            DB::table('coupon_usages')->where('order_id', $orderId)->delete();
            DB::table('storefront_checkouts')->where('order_id', $orderId)->update([
                'state' => 'released',
                'released_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('orders')->where('order_id', $orderId)->update([
                'status' => 'rejected',
                'payment_status' => 'cancelled',
                'updated_at' => $now,
            ]);
            DB::table('order_status_logs')->insert([
                'order_id' => $orderId,
                'status' => 'rejected',
                'changed_by' => $actorId,
                'remarks' => 'Order rejected by admin; inventory restored and unpaid COD cancelled',
                'changed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            Outbox::record('order.released:'.$orderId, 'cache.changed', ['order_id' => $orderId]);
        }, 5);
    }

    public function release(int $customer, int $orderId, bool $expired = false): void
    {
        DB::transaction(function () use ($customer, $orderId, $expired) {
            $this->lockCustomer($customer, false);
            $order = DB::table('orders')->where('customer_id', $customer)->where('order_id', $orderId)->lockForUpdate()->first();
            $checkout = DB::table('storefront_checkouts')->where('order_id', $orderId)->lockForUpdate()->first();
            abort_unless($order && $checkout, 404, 'Order not found.');
            if ($checkout->state === 'released') {
                return;
            }
            abort_unless($checkout->state === 'reserved' && $order->payment_status !== 'paid', 409, 'This order cannot be cancelled.');
            if ($expired && now()->lessThan($checkout->expires_at)) {
                return;
            }
            $data = json_decode($checkout->breakdown, true);
            foreach ($data['items'] as $line) {
                app(\App\Services\Catalogue\ProductInventoryService::class)->move($line['product_id'], $line['variant_id'] ?? null, $line['quantity'],
                    'release:'.$orderId.':'.($line['variant_id'] ?? 'p'.$line['product_id']), 'Reservation released for order #'.$orderId);
                Outbox::record('stock:'.$orderId.':'.($line['variant_id'] ?? 'p'.$line['product_id']).':released', 'stock.changed', ['product_id' => $line['product_id']]);
            }
            DB::table('storefront_checkouts')->where('order_id', $orderId)->update(['state' => 'released', 'released_at' => now(), 'updated_at' => now()]);
            DB::table('orders')->where('order_id', $orderId)->update(['status' => 'rejected', 'payment_status' => $expired ? 'expired' : 'cancelled', 'updated_at' => now()]);
            Outbox::record('order.released:'.$orderId, 'cache.changed', ['order_id' => $orderId]);
        }, 5);
    }

    private function stockLog(int $order, int $product, int $quantity, string $status, string $reason): void
    {
        DB::table('stock_management')->insert(['product_id' => $product, 'quantity' => $quantity, 'stock_status' => $status,
            'notes' => $reason.' for storefront order #'.$order, 'created_at' => now(), 'updated_at' => now()]);
        Outbox::record('stock:'.$order.':'.$product.':'.$status, 'stock.changed', ['product_id' => $product]);
    }

    private function fingerprint(array $payload): string
    {
        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }
}
