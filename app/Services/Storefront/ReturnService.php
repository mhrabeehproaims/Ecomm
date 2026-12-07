<?php

namespace App\Services\Storefront;

use App\Models\ProductVariant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ReturnService
{
    public function policy(int $product): array
    {
        $p = DB::table('products')->where('product_id', $product)->first();
        if (! $p) {
            return ['refund' => 0, 'replacement' => 0];
        }
        $category = DB::table('categories')->where('categ_id', $p->category_id)->value('return_days');
        $subcategory = $p->sub_category_id ? DB::table('sub_categories')->where('subCat_id', $p->sub_category_id)->value('return_days') : null;
        $windows = array_filter([$category, $subcategory], fn ($v) => $v !== null);
        $result = [];
        foreach (['refund', 'replacement'] as $type) {
            $types = $type === 'refund' ? ['refund', 'refund_or_exchange'] : ['exchange', 'refund_or_exchange'];
            $policies = DB::table('return_policies')->where('is_active', 1)->whereIn('return_type', $types)->pluck('return_days')->all();
            $result[$type] = $policies ? max(0, min([...$policies, ...$windows])) : 0;
        }

        return $result;
    }

    public function eligibility(int $customer, int $orderId): array
    {
        $order = DB::table('orders')->where('order_id', $orderId)->where('customer_id', $customer)->first();
        abort_unless($order, 404, 'Order not found.');
        // Use the first recorded delivery, never extend the window with a repeated status update.
        $firstDelivery = DB::table('order_status_logs')->where('order_id', $orderId)->where('status', 'delivered')->min('changed_at');
        $firstFollowup = DB::table('delivery_followups')->where('order_id', $orderId)->where('delivery_status', 'delivered')->min('created_at');
        $dates = array_filter([$firstDelivery, $firstFollowup]);
        sort($dates);
        $date = $dates[0] ?? null;
        $checkout = DB::table('storefront_checkouts')->where('order_id', $orderId)->first();
        $breakdown = $checkout ? json_decode($checkout->breakdown, true) : null;
        $snapshot = $breakdown['items'] ?? [];
        $exchangeEnabled = (bool) config('storefront.variant_exchange_enabled', false);
        $pricing = app(ExchangePricingService::class);
        $items = [];
        foreach (DB::table('order_items')->where('order_id', $orderId)->get() as $item) {
            $used = DB::table('sales_return_items as i')->join('sales_returns as r', 'r.return_id', '=', 'i.sales_return_id')
                ->where('i.order_item_id', $item->order_item_id)->where('r.status', '!=', 'rejected')->sum('i.quantity');
            $saved = collect($snapshot)->first(fn ($line) => $line['product_id'] == $item->product_id && ($line['variant_id'] ?? null) == $item->variant_id);
            $policy = $saved['return_policy'] ?? $this->policy($item->product_id);
            $types = [];
            $deadlines = [];
            foreach ($policy as $type => $days) {
                $deadline = $date ? CarbonImmutable::parse($date)->addDays((int) $days) : null;
                $deadlines[$type] = $deadline?->toIso8601String();
                if ($order->status === 'delivered' && in_array($order->payment_status, ['paid', 'partially_refunded']) && $date && $days > 0
                    && now()->greaterThanOrEqualTo($date) && now()->lessThanOrEqualTo($deadline) && $used < $item->quantity) {
                    $types[] = $type;
                }
            }

            $exchangeOptions = null;
            if (in_array('replacement', $types, true) && $item->variant_id) {
                $product = DB::table('products')->where('product_id', $item->product_id)->first();
                if ($product && (bool) $product->variant_inventory) {
                    $candidates = ProductVariant::with(['colour', 'size'])
                        ->where('product_id', $item->product_id)
                        ->where('status', 1)
                        ->orderBy('variant_id')
                        ->get();
                    $origVariant = $candidates->firstWhere('variant_id', (int) $item->variant_id)
                        ?? ProductVariant::with(['colour', 'size'])->where('variant_id', (int) $item->variant_id)->first();

                    $variantList = $candidates->map(function (ProductVariant $candidate) use ($item, $product, $origVariant, $breakdown, $pricing) {
                        $eval = $pricing->evaluate($item, $product, $origVariant, $candidate, $breakdown, 1);

                        return [
                            'variant_id' => (int) $candidate->variant_id,
                            'sku' => $candidate->sku,
                            'colour_id' => $candidate->colour_id ? (int) $candidate->colour_id : null,
                            'colour' => $candidate->colour?->name,
                            'hex' => $candidate->colour?->hex,
                            'swatch_image' => $candidate->colour?->swatch_image,
                            'size_id' => $candidate->size_id ? (int) $candidate->size_id : null,
                            'size' => $candidate->size?->size_name,
                            'stock' => min(99, (int) $candidate->stock),
                            'available' => (int) $candidate->stock > 0,
                            'is_same_variant' => (int) $candidate->variant_id === (int) $item->variant_id,
                            'eligible' => (bool) $eval['eligible'],
                            'eligibility_status' => $eval['commercial_eligibility_status'],
                            'price_difference_minor' => (int) $eval['price_difference_minor'],
                            'reason' => $eval['reason'],
                        ];
                    })->values()->all();

                    $exchangeOptions = [
                        'variant_exchange_enabled' => $exchangeEnabled,
                        'original_variant_id' => (int) $item->variant_id,
                        'variants' => $variantList,
                    ];
                }
            }

            $items[] = [
                'order_item_id' => $item->order_item_id,
                'remaining_quantity' => max(0, (int) ($item->quantity - $used)),
                'allowed_types' => $types,
                'deadlines' => $deadlines,
                'eligible' => count($types) > 0,
                'exchange_options' => $exchangeOptions,
            ];
        }

        return ['order_id' => $orderId, 'delivered_at' => $date, 'variant_exchange_enabled' => $exchangeEnabled, 'items' => $items];
    }

    public function request(int $customer, array $data): int
    {
        return DB::transaction(function () use ($customer, $data) {
            app(CheckoutService::class)->lockCustomer($customer);
            $order = DB::table('orders')->where('customer_id', $customer)->where('order_id', $data['order_id'])->lockForUpdate()->first();
            abort_unless($order, 404, 'Order not found.');
            $fingerprint = hash('sha256', json_encode($data));
            $key = $data['request_key'] ?? (string) Str::uuid();
            $old = DB::table('storefront_return_requests')->where('customer_id', $customer)->where('request_key', $key)->first();
            if ($old) {
                abort_unless(hash_equals($old->fingerprint, $fingerprint), 409, 'This return submission key was already used.');

                return $old->return_id;
            }
            $eligibility = collect($this->eligibility($customer, $order->order_id)['items'])->keyBy('order_item_id');
            $checkout = DB::table('storefront_checkouts')->where('order_id', $order->order_id)->first();
            $checkoutBreakdown = $checkout ? json_decode($checkout->breakdown, true) : null;
            $pricing = app(ExchangePricingService::class);

            $lines = [];
            $seen = [];
            $total = 0;
            $hasVariantExchange = false;

            foreach ($data['items'] as $line) {
                $query = DB::table('order_items')->where('order_id', $order->order_id)->where('product_id', $line['product_id']);
                if (! empty($line['order_item_id'])) {
                    $query->where('order_item_id', $line['order_item_id']);
                } elseif ((clone $query)->count() !== 1) {
                    throw ValidationException::withMessages(['items' => 'Select a specific purchased order item.']);
                }
                $item = $query->lockForUpdate()->first();
                abort_unless($item, 404, 'Order item not found.');
                $rule = $eligibility[$item->order_item_id];
                if (isset($seen[$item->order_item_id]) || ! $rule['eligible'] || ! in_array($data['return_type'], $rule['allowed_types']) || $line['quantity'] > $rule['remaining_quantity']) {
                    throw ValidationException::withMessages(['items' => 'Return quantity, delivery/payment status or policy deadline does not permit this request.']);
                }
                $requestedReplacementId = ! empty($line['replacement_variant_id']) ? (int) $line['replacement_variant_id'] : null;
                if ($data['return_type'] === 'refund' && $requestedReplacementId !== null) {
                    throw ValidationException::withMessages(['items' => 'Replacement variants can only be selected on replacement requests.']);
                }

                $seen[$item->order_item_id] = true;
                $already = (int) $item->quantity - $rule['remaining_quantity'];
                // Allocate from the purchased line total, avoiding rounded per-unit over-refunds.
                $minor = Money::minor($item->total);
                $amount = Money::ratio($minor, $already + $line['quantity'], $item->quantity) - Money::ratio($minor, $already, $item->quantity);
                $total += $amount;

                $replacementVariantId = $data['return_type'] === 'replacement' ? ($requestedReplacementId ?? $item->variant_id) : null;
                $itemExtra = [
                    'approved_quantity' => null,
                    'original_unit_minor' => null,
                    'original_actual_minor' => null,
                    'original_net_unit_minor' => null,
                    'replacement_unit_minor' => null,
                    'replacement_actual_minor' => null,
                    'price_difference_minor' => 0,
                    'commercial_eligibility_status' => null,
                    'original_variant_snapshot' => null,
                    'replacement_variant_snapshot' => null,
                ];

                if ($data['return_type'] === 'replacement' && $requestedReplacementId !== null) {
                    $product = DB::table('products')->where('product_id', $item->product_id)->lockForUpdate()->first();
                    abort_unless($product && (bool) $product->variant_inventory, 422, 'Replacement variant selection requires a variant-enabled product.');
                    $variantIds = array_values(array_unique(array_filter([(int) $item->variant_id, $requestedReplacementId])));
                    sort($variantIds, SORT_NUMERIC);
                    $lockedVariants = ProductVariant::with(['colour', 'size'])
                        ->whereIn('variant_id', $variantIds)
                        ->orderBy('product_id')
                        ->orderBy('variant_id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('variant_id');
                    $origVariant = $item->variant_id ? $lockedVariants->get((int) $item->variant_id) : null;
                    $replVariant = $lockedVariants->get($requestedReplacementId);
                    if (! $replVariant) {
                        throw ValidationException::withMessages(['items' => 'Selected replacement variant was not found.']);
                    }
                    $eval = $pricing->evaluate($item, $product, $origVariant, $replVariant, $checkoutBreakdown, (int) $line['quantity']);
                    if (! $eval['eligible']) {
                        throw ValidationException::withMessages(['items' => $eval['reason'] ?? 'Selected replacement variant is ineligible.']);
                    }
                    if ($eval['is_variant_exchange']) {
                        $hasVariantExchange = true;
                    }
                    $itemExtra = [
                        'approved_quantity' => (int) $line['quantity'],
                        'original_unit_minor' => $eval['original_unit_minor'],
                        'original_actual_minor' => $eval['original_actual_minor'],
                        'original_net_unit_minor' => $eval['original_net_unit_minor'],
                        'replacement_unit_minor' => $eval['replacement_unit_minor'],
                        'replacement_actual_minor' => $eval['replacement_actual_minor'],
                        'price_difference_minor' => $eval['price_difference_minor'],
                        'commercial_eligibility_status' => $eval['commercial_eligibility_status'],
                        'original_variant_snapshot' => json_encode($eval['original_variant_snapshot']),
                        'replacement_variant_snapshot' => json_encode($eval['replacement_variant_snapshot']),
                    ];
                } elseif ($data['return_type'] === 'replacement' && $item->variant_id) {
                    $origVariant = ProductVariant::with(['colour', 'size'])->where('variant_id', (int) $item->variant_id)->first();
                    $itemExtra['commercial_eligibility_status'] = 'same_variant';
                    $itemExtra['approved_quantity'] = (int) $line['quantity'];
                    if ($origVariant) {
                        $itemExtra['original_variant_snapshot'] = json_encode([
                            'variant_id' => (int) $origVariant->variant_id,
                            'sku' => $origVariant->sku,
                            'size' => $origVariant->size?->size_name,
                            'colour' => $origVariant->colour?->name,
                        ]);
                        $itemExtra['replacement_variant_snapshot'] = $itemExtra['original_variant_snapshot'];
                    }
                }

                $lines[] = [
                    'product_id' => $item->product_id,
                    'order_item_id' => $item->order_item_id,
                    'variant_id' => $item->variant_id,
                    'replacement_variant_id' => $replacementVariantId,
                    'quantity' => $line['quantity'],
                    'price' => Money::decimal(Money::ratio($amount, 1, $line['quantity'])),
                    'subtotal' => Money::decimal($amount),
                    ...$itemExtra,
                ];
            }
            $now = now();
            $id = DB::table('sales_returns')->insertGetId([
                'order_id' => $order->order_id,
                'customer_id' => $customer,
                'return_date' => $now,
                'status' => 'requested',
                'total_amount' => Money::decimal($total),
                'return_type' => $data['return_type'],
                'is_variant_exchange' => $hasVariantExchange,
                'exchange_status' => $hasVariantExchange ? 'requested' : null,
                'return_reason' => $data['return_reason'],
                'product_condition' => $data['product_condition'],
                'notes' => $data['remarks'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ], 'return_id');
            foreach ($lines as $line) {
                DB::table('sales_return_items')->insert([...$line, 'sales_return_id' => $id, 'created_at' => $now, 'updated_at' => $now]);
            }
            DB::table('storefront_return_requests')->insert([
                'return_id' => $id,
                'customer_id' => $customer,
                'request_key' => $key,
                'fingerprint' => $fingerprint,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('sales_return_events')->insert([
                'sales_return_id' => $id,
                'sales_return_item_id' => null,
                'action' => 'return_requested',
                'request_key' => $key,
                'fingerprint' => $fingerprint,
                'actor_id' => null,
                'summary' => $hasVariantExchange ? 'Variant exchange request submitted by customer' : 'Return request submitted by customer',
                'details' => json_encode(['return_type' => $data['return_type'], 'is_variant_exchange' => $hasVariantExchange, 'item_count' => count($lines)]),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            Outbox::record('return.created:'.$id, 'return.created', ['return_id' => $id]);

            return $id;
        }, 5);
    }

    public function transition(int $id, string $target, ?int $actorId = null): void
    {
        DB::transaction(function () use ($id, $target, $actorId) {
            $initial = DB::table('sales_returns')->where('return_id', $id)->first();
            abort_unless($initial, 404, 'Return not found.');
            app(CheckoutService::class)->lockCustomer($initial->customer_id, false);
            DB::table('orders')->where('order_id', $initial->order_id)->lockForUpdate()->first();
            $return = DB::table('sales_returns')->where('return_id', $id)->lockForUpdate()->first();
            abort_unless($return, 404, 'Return not found.');
            if ($return->status === $target) {
                return;
            }
            $allowed = ['requested' => ['accepted', 'rejected'], 'accepted' => ['picked_up', 'rejected'], 'picked_up' => ['collected'], 'collected' => ['refunded', 'replaced']];
            abort_unless(in_array($target, $allowed[$return->status] ?? []), 409, 'This return status transition is not allowed.');
            abort_if(
                in_array($return->exchange_status, ['cancelled', 'expired'], true) && $target !== 'refunded',
                409,
                'This cancelled or expired exchange cannot advance along the exchange workflow.'
            );

            $replacementService = app(ReplacementService::class);
            if ($target === 'rejected') {
                $received = (int) DB::table('sales_return_items')->where('sales_return_id', $id)->lockForUpdate()->sum('received_quantity');
                abort_if($received > 0, 409, 'Physically received items must be inspected rather than rejecting the return.');
                if ($return->return_type === 'replacement') {
                    $replacementService->releaseWithinLock($return, 'rejected', $actorId);
                }
            }
            if ($target === 'collected' && $return->is_variant_exchange) {
                $incompleteReceipt = DB::table('sales_return_items')
                    ->where('sales_return_id', $id)
                    ->lockForUpdate()
                    ->get()
                    ->contains(fn ($item) => (int) $item->received_quantity < (int) ($item->approved_quantity ?? $item->quantity));
                abort_if($incompleteReceipt, 409, 'Variant exchanges require recording physical receipt for all approved items before marking collected.');
            }
            if ($target === 'refunded') {
                abort_unless(DB::table('storefront_refunds')->where('return_id', $id)->where('state', 'processed')->exists(), 409, 'A verified processed refund is required. Use the test refund/reconciliation workflow.');
            }
            if ($target === 'accepted' && $return->return_type === 'replacement' && $return->is_variant_exchange) {
                $replacementService->reserveWithinLock($return, $actorId, 'transition-accept-'.$id, false);
            }
            if ($target === 'replaced') {
                if (! $return->reissued_order_id) {
                    $return->reissued_order_id = $replacementService->create($return, $actorId);
                }
                abort_unless(DB::table('orders')->where('order_id', $return->reissued_order_id)
                    ->where('customer_id', $return->customer_id)->where('reference_order_id', $return->order_id)->where('status', '!=', 'rejected')->exists(), 409, 'A real linked replacement order is required.');
            }
            $now = now();
            $update = ['status' => $target, 'updated_at' => $now];
            if ($target === 'accepted' && ! $return->approved_at) {
                $update['approved_at'] = $now;
                $update['approved_by'] = $actorId;
            }
            if ($target === 'rejected') {
                $update['rejected_at'] = $return->rejected_at ?? $now;
                $update['rejected_by'] = $return->rejected_by ?? $actorId;
                if ($return->is_variant_exchange || $return->exchange_status === 'reserved') {
                    $update['exchange_status'] = 'rejected';
                }
            }
            if ($target === 'collected' && ! $return->received_at) {
                $update['received_at'] = $now;
                $update['received_by'] = $actorId;
            }
            DB::table('sales_returns')->where('return_id', $id)->update($update);
            DB::table('sales_return_events')->insert([
                'sales_return_id' => $id,
                'sales_return_item_id' => null,
                'action' => 'status_changed',
                'request_key' => null,
                'fingerprint' => null,
                'actor_id' => $actorId,
                'summary' => 'Status updated from '.$return->status.' to '.$target,
                'details' => json_encode(['from' => $return->status, 'to' => $target]),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            Outbox::record('return.changed:'.$id.':'.$target, 'cache.changed', ['return_id' => $id]);
            // Returned stock is never restocked automatically; replacement stock is checked separately.
        }, 5);
    }
}
