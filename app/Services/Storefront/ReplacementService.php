<?php

namespace App\Services\Storefront;

use App\Models\ProductVariant;
use App\Services\Catalogue\ProductInventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ReplacementService
{
    public function approveAndReserve(int $returnId, ?int $actorId = null, ?string $requestKey = null): array
    {
        return DB::transaction(function () use ($returnId, $actorId, $requestKey) {
            $initial = DB::table('sales_returns')->where('return_id', $returnId)->first();
            abort_unless($initial, 404, 'Return not found.');

            app(CheckoutService::class)->lockCustomer($initial->customer_id, false);
            DB::table('orders')->where('order_id', $initial->order_id)->lockForUpdate()->first();
            $return = DB::table('sales_returns')->where('return_id', $returnId)->lockForUpdate()->first();
            abort_unless($return, 404, 'Return not found.');

            return $this->reserveWithinLock($return, $actorId, $requestKey);
        }, 5);
    }

    // Caller holds customer, order and sales_return locks inside an active transaction.
    public function reserveWithinLock(object $return, ?int $actorId = null, ?string $requestKey = null, bool $promoteStatus = true): array
    {
        abort_unless($return->return_type === 'replacement', 409, 'Only replacement returns can reserve replacement inventory.');
        abort_if(
            in_array($return->status, ['rejected', 'refunded', 'replaced'], true)
                || in_array($return->exchange_status, ['cancelled', 'rejected', 'expired'], true),
            409,
            'This replacement return can no longer reserve inventory.'
        );

        $key = trim((string) ($requestKey ?: 'approve-'.$return->return_id));
        $items = DB::table('sales_return_items')
            ->where('sales_return_id', $return->return_id)
            ->orderBy('product_id')
            ->orderBy('replacement_variant_id')
            ->orderBy('return_item_id')
            ->lockForUpdate()
            ->get();
        abort_if($items->isEmpty(), 409, 'Replacement items are unavailable.');

        $existingReservations = DB::table('storefront_replacement_reservations')
            ->where('sales_return_id', $return->return_id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('sales_return_item_id');

        if ($existingReservations->count() === $items->count() && $existingReservations->every(fn ($r) => $r->state === 'reserved')) {
            return [
                'duplicate' => true,
                'return_id' => (int) $return->return_id,
                'reservations' => $existingReservations->values()->all(),
            ];
        }

        abort_if(
            $existingReservations->contains(fn ($r) => $r->state !== 'reserved'),
            409,
            'Replacement reservation for this return was already released, expired, or committed.'
        );

        $original = DB::table('storefront_checkouts')->where('order_id', $return->order_id)->first();
        abort_unless($original, 409, 'This legacy order has no verified delivery-address snapshot. An approved delivery address is required before replacement.');
        $snapshot = json_decode($original->breakdown, true);

        $orderItems = DB::table('order_items')
            ->whereIn('order_item_id', $items->pluck('order_item_id')->all())
            ->get()
            ->keyBy('order_item_id');

        $productIds = $items->pluck('product_id')->unique()->sort()->values()->all();
        $products = DB::table('products')->whereIn('product_id', $productIds)->orderBy('product_id')->lockForUpdate()->get()->keyBy('product_id');

        $variantIds = $items->flatMap(fn ($item) => array_filter([$item->variant_id, $item->replacement_variant_id]))
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->sort()
            ->values()
            ->all();
        $variants = ProductVariant::with(['colour', 'size'])
            ->whereIn('variant_id', $variantIds)
            ->orderBy('product_id')
            ->orderBy('variant_id')
            ->lockForUpdate()
            ->get()
            ->keyBy('variant_id');

        $now = now();
        $expiresAt = $now->copy()->addMinutes((int) config('storefront.exchange_reservation_minutes', config('storefront.reservation_minutes', 15)));
        $pricing = app(ExchangePricingService::class);
        $inventory = app(ProductInventoryService::class);
        $created = [];

        foreach ($items as $item) {
            if ($existingReservations->has($item->return_item_id)) {
                continue;
            }
            $product = $products->get($item->product_id);
            $origVariant = $item->variant_id ? $variants->get((int) $item->variant_id) : null;
            $targetVariantId = (int) ($item->replacement_variant_id ?? $item->variant_id);
            $replVariant = $variants->get($targetVariantId);
            abort_unless($product && $replVariant, 409, 'Replacement product or variant could not be resolved.');

            $approvedQty = (int) ($item->approved_quantity ?? $item->quantity);
            $orderItem = $orderItems->get($item->order_item_id);
            abort_unless($orderItem, 409, 'Original order item snapshot is missing.');

            $eval = $pricing->evaluate($orderItem, $product, $origVariant, $replVariant, $snapshot, $approvedQty);
            abort_unless($eval['eligible'], 409, $eval['reason'] ?? 'Selected replacement variant is ineligible for reservation.');

            $reservationId = (string) Str::uuid();
            $fingerprint = hash('sha256', json_encode([
                'return_id' => (int) $return->return_id,
                'return_item_id' => (int) $item->return_item_id,
                'replacement_variant_id' => $targetVariantId,
                'quantity' => $approvedQty,
            ]));

            DB::table('storefront_replacement_reservations')->insert([
                'id' => $reservationId,
                'sales_return_id' => $return->return_id,
                'sales_return_item_id' => $item->return_item_id,
                'customer_id' => $return->customer_id,
                'order_id' => $return->order_id,
                'product_id' => $item->product_id,
                'original_variant_id' => $item->variant_id,
                'replacement_variant_id' => $targetVariantId,
                'quantity' => $approvedQty,
                'state' => 'reserved',
                'request_key' => $key,
                'fingerprint' => $fingerprint,
                'reserved_by' => $actorId,
                'reserved_at' => $now,
                'expires_at' => $expiresAt,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $inventory->move(
                (int) $item->product_id,
                $targetVariantId,
                -$approvedQty,
                'exchange_reserve:'.$reservationId,
                'Reserved replacement stock for return #'.$return->return_id
            );
            $replVariant->stock = max(0, (int) $replVariant->stock - $approvedQty);

            DB::table('sales_return_items')->where('return_item_id', $item->return_item_id)->update([
                'replacement_variant_id' => $targetVariantId,
                'approved_quantity' => $approvedQty,
                'original_unit_minor' => $eval['original_unit_minor'],
                'original_actual_minor' => $eval['original_actual_minor'],
                'original_net_unit_minor' => $eval['original_net_unit_minor'],
                'replacement_unit_minor' => $eval['replacement_unit_minor'],
                'replacement_actual_minor' => $eval['replacement_actual_minor'],
                'price_difference_minor' => $eval['price_difference_minor'],
                'commercial_eligibility_status' => $eval['commercial_eligibility_status'],
                'original_variant_snapshot' => json_encode($eval['original_variant_snapshot']),
                'replacement_variant_snapshot' => json_encode($eval['replacement_variant_snapshot']),
                'updated_at' => $now,
            ]);

            Outbox::record('exchange.reserved:'.$reservationId, 'stock.changed', ['product_id' => (int) $item->product_id]);
            $created[] = $reservationId;
        }

        $returnUpdate = [
            'exchange_status' => 'reserved',
            'approved_at' => $return->approved_at ?? $now,
            'approved_by' => $return->approved_by ?? $actorId,
            'updated_at' => $now,
        ];
        $promoted = false;
        if ($promoteStatus && $return->status === 'requested') {
            $returnUpdate['status'] = 'accepted';
            $promoted = true;
        }
        DB::table('sales_returns')->where('return_id', $return->return_id)->update($returnUpdate);

        if ($promoted) {
            $this->logEvent($return->return_id, 'status_changed', null, $actorId, 'Status updated from requested to accepted', ['from' => 'requested', 'to' => 'accepted']);
        }
        $this->logEvent(
            $return->return_id,
            'exchange_reserved',
            $key,
            $actorId,
            'Reserved replacement inventory for '.count($created).' item(s)',
            ['reservations' => $created, 'expires_at' => $expiresAt->toIso8601String()]
        );

        return ['duplicate' => false, 'return_id' => (int) $return->return_id, 'reservations' => $created];
    }

    // Caller holds customer, order and sales_return locks inside an active transaction.
    public function releaseWithinLock(object $return, string $reason, ?int $actorId = null): int
    {
        $reservations = DB::table('storefront_replacement_reservations')
            ->where('sales_return_id', $return->return_id)
            ->orderBy('product_id')
            ->orderBy('replacement_variant_id')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $active = $reservations->where('state', 'reserved')->values();
        if ($active->isEmpty()) {
            return 0;
        }

        $productIds = $active->pluck('product_id')->unique()->sort()->values()->all();
        DB::table('products')->whereIn('product_id', $productIds)->orderBy('product_id')->lockForUpdate()->get();
        $variantIds = $active->pluck('replacement_variant_id')->unique()->sort()->values()->all();
        DB::table('product_variants')->whereIn('variant_id', $variantIds)->orderBy('product_id')->orderBy('variant_id')->lockForUpdate()->get();

        $now = now();
        $inventory = app(ProductInventoryService::class);
        foreach ($active as $res) {
            $inventory->move(
                (int) $res->product_id,
                (int) $res->replacement_variant_id,
                (int) $res->quantity,
                'exchange_release:'.$res->id,
                'Released replacement reservation #'.$res->id.' ('.$reason.')'
            );
            DB::table('storefront_replacement_reservations')->where('id', $res->id)->update([
                'state' => 'released',
                'released_at' => $now,
                'released_by' => $actorId,
                'release_reason' => $reason,
                'updated_at' => $now,
            ]);
            Outbox::record('exchange.released:'.$res->id, 'stock.changed', ['product_id' => (int) $res->product_id]);
        }

        return $active->count();
    }

    public function cancelExchange(int $returnId, ?int $actorId = null, ?string $reason = null, ?string $requestKey = null): array
    {
        return DB::transaction(function () use ($returnId, $actorId, $reason, $requestKey) {
            $initial = DB::table('sales_returns')->where('return_id', $returnId)->first();
            abort_unless($initial, 404, 'Return not found.');

            app(CheckoutService::class)->lockCustomer($initial->customer_id, false);
            DB::table('orders')->where('order_id', $initial->order_id)->lockForUpdate()->first();
            $return = DB::table('sales_returns')->where('return_id', $returnId)->lockForUpdate()->first();
            abort_unless($return, 404, 'Return not found.');

            if ($return->exchange_status === 'cancelled') {
                return ['duplicate' => true, 'return_id' => $returnId, 'status' => $return->status, 'released_count' => 0];
            }

            abort_unless($return->return_type === 'replacement', 409, 'Only replacement returns can cancel an exchange reservation.');
            abort_if($return->reissued_order_id !== null || in_array($return->status, ['replaced', 'refunded'], true), 409, 'This return has already been fulfilled and cannot be cancelled.');

            $released = $this->releaseWithinLock($return, 'cancelled', $actorId);
            $itemTotals = DB::table('sales_return_items')
                ->where('sales_return_id', $returnId)
                ->lockForUpdate()
                ->selectRaw('COALESCE(SUM(received_quantity), 0) as received_total, COALESCE(SUM(restocked_quantity), 0) as restocked_total')
                ->first();
            $received = (int) ($itemTotals->received_total ?? 0);
            $restocked = (int) ($itemTotals->restocked_total ?? 0);
            $hasObligation = $received > 0 || $restocked > 0;

            $now = now();
            $cleanReason = trim((string) ($reason ?? 'Cancelled by administrator'));
            $update = [
                'exchange_status' => 'cancelled',
                'cancelled_at' => $now,
                'cancelled_by' => $actorId,
                'cancel_reason' => $cleanReason ?: null,
                'updated_at' => $now,
            ];
            if (! $hasObligation && $return->status !== 'rejected') {
                $update['status'] = 'rejected';
                $update['rejected_at'] = $return->rejected_at ?? $now;
                $update['rejected_by'] = $return->rejected_by ?? $actorId;
            }
            if ($hasObligation) {
                $update['resolution_status'] = 'pending_commercial_review';
            }
            DB::table('sales_returns')->where('return_id', $returnId)->update($update);

            if ($hasObligation) {
                OperationalAlert::record('exchange_unresolved_obligation', 'return:'.$returnId);
            }

            $this->logEvent(
                $returnId,
                'exchange_cancelled',
                $requestKey,
                $actorId,
                'Cancelled exchange and released '.$released.' replacement reservation(s)',
                ['released_count' => $released, 'received_quantity' => $received, 'restocked_quantity' => $restocked, 'pending_commercial_review' => $hasObligation, 'reason' => $cleanReason]
            );
            Outbox::record('return.changed:'.$returnId.':cancelled', 'cache.changed', ['return_id' => $returnId]);

            return [
                'duplicate' => false,
                'return_id' => $returnId,
                'status' => $update['status'] ?? $return->status,
                'exchange_status' => 'cancelled',
                'resolution_status' => $update['resolution_status'] ?? $return->resolution_status,
                'released_count' => $released,
            ];
        }, 5);
    }

    public function releaseExpiredReservation(int $returnId, ?int $actorId = null): array
    {
        return DB::transaction(function () use ($returnId, $actorId) {
            $initial = DB::table('sales_returns')->where('return_id', $returnId)->first();
            abort_unless($initial, 404, 'Return not found.');

            app(CheckoutService::class)->lockCustomer($initial->customer_id, false);
            DB::table('orders')->where('order_id', $initial->order_id)->lockForUpdate()->first();
            $return = DB::table('sales_returns')->where('return_id', $returnId)->lockForUpdate()->first();
            abort_unless($return, 404, 'Return not found.');

            if ($return->exchange_status === 'expired') {
                return ['duplicate' => true, 'return_id' => $returnId, 'released_count' => 0];
            }

            $expiredExists = DB::table('storefront_replacement_reservations')
                ->where('sales_return_id', $returnId)
                ->where('state', 'reserved')
                ->where('expires_at', '<=', now())
                ->lockForUpdate()
                ->exists();
            if (! $expiredExists) {
                return ['duplicate' => false, 'return_id' => $returnId, 'released_count' => 0];
            }

            $released = $this->releaseWithinLock($return, 'expired', $actorId);
            $now = now();
            if ($released > 0) {
                $itemTotals = DB::table('sales_return_items')
                    ->where('sales_return_id', $returnId)
                    ->lockForUpdate()
                    ->selectRaw('COALESCE(SUM(received_quantity), 0) as received_total, COALESCE(SUM(restocked_quantity), 0) as restocked_total')
                    ->first();
                $received = (int) ($itemTotals->received_total ?? 0);
                $restocked = (int) ($itemTotals->restocked_total ?? 0);
                $hasObligation = $received > 0 || $restocked > 0;
                $returnUpdate = [
                    'exchange_status' => 'expired',
                    'updated_at' => $now,
                ];
                if ($hasObligation) {
                    $returnUpdate['resolution_status'] = 'pending_commercial_review';
                }
                DB::table('sales_returns')->where('return_id', $returnId)->update($returnUpdate);
                if ($hasObligation) {
                    OperationalAlert::record('exchange_unresolved_obligation', 'return:'.$returnId);
                }
                $this->logEvent(
                    $returnId,
                    'exchange_reservation_expired',
                    null,
                    $actorId,
                    'Released '.$released.' expired replacement reservation(s)',
                    ['released_count' => $released, 'received_quantity' => $received, 'restocked_quantity' => $restocked, 'pending_commercial_review' => $hasObligation]
                );
                Outbox::record('return.changed:'.$returnId.':expired', 'cache.changed', ['return_id' => $returnId]);
            }

            return ['duplicate' => false, 'return_id' => $returnId, 'released_count' => $released];
        }, 5);
    }

    // Called only from the reviewed admin transition or fulfill action, inside its locked transaction.
    public function create(object $return, ?int $actorId = null): int
    {
        CheckoutAccess::assertEnabled();
        abort_unless($return->return_type === 'replacement' && $return->status === 'collected', 409, 'A collected replacement request is required.');
        abort_if(in_array($return->exchange_status, ['cancelled', 'rejected', 'expired'], true), 409, 'This exchange has been cancelled, rejected, or expired.');
        if ($return->reissued_order_id) {
            return (int) $return->reissued_order_id;
        }
        $original = DB::table('storefront_checkouts')->where('order_id', $return->order_id)->first();
        abort_unless($original, 409, 'This legacy order has no verified delivery-address snapshot. An approved delivery address is required before replacement.');
        $snapshot = json_decode($original->breakdown, true);

        $items = DB::table('sales_return_items')
            ->where('sales_return_id', $return->return_id)
            ->orderBy('product_id')
            ->orderBy('variant_id')
            ->orderBy('return_item_id')
            ->lockForUpdate()
            ->get();
        abort_if($items->isEmpty(), 409, 'Replacement items are unavailable.');

        $reservations = DB::table('storefront_replacement_reservations')
            ->where('sales_return_id', $return->return_id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('sales_return_item_id');

        $isVariantExchange = (bool) ($return->is_variant_exchange ?? false)
            || $items->contains(fn ($i) => $i->replacement_variant_id !== null && (int) $i->replacement_variant_id !== (int) $i->variant_id);
        $usesReservation = $reservations->isNotEmpty();

        if ($isVariantExchange && ! config('storefront.variant_exchange_enabled', false)) {
            abort(409, 'Changing replacement variants is not supported.');
        }
        if ($isVariantExchange && ! $usesReservation) {
            abort(409, 'Replacement inventory must be reserved before fulfilling a variant exchange.');
        }

        // Enforce receipt & quality inspection preconditions for variant exchanges, reserved flows, or once disposition started.
        $dispositionStarted = $return->inspected_at !== null
            || $items->contains(fn ($i) => (int) $i->received_quantity > 0 || (int) $i->sellable_quantity > 0 || (int) $i->damaged_quantity > 0 || (int) $i->rejected_quantity > 0);
        if ($isVariantExchange || $usesReservation || $dispositionStarted) {
            foreach ($items as $item) {
                $expectedQty = (int) ($item->approved_quantity ?? $item->quantity);
                $received = (int) $item->received_quantity;
                $sellable = (int) $item->sellable_quantity;
                $damaged = (int) $item->damaged_quantity;
                $rejected = (int) $item->rejected_quantity;
                abort_if($received < $expectedQty, 409, 'All approved exchange items must be physically received before replacement fulfillment.');
                abort_if(($sellable + $damaged + $rejected) < $received, 409, 'Quality inspection must be completed before replacement fulfillment.');
                abort_if($damaged > 0 || $rejected > 0 || $sellable < $expectedQty, 409, 'Damaged or rejected returned items require commercial review before fulfilling an exchange.');
            }
        }

        $productIds = $items->pluck('product_id')->unique()->sort()->values()->all();
        $products = DB::table('products')->whereIn('product_id', $productIds)->orderBy('product_id')->lockForUpdate()->get()->keyBy('product_id');

        $variantIds = $items->flatMap(fn ($item) => array_filter([$item->variant_id, $item->replacement_variant_id]))
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->sort()
            ->values()
            ->all();
        $variants = ProductVariant::with(['colour', 'size'])
            ->whereIn('variant_id', $variantIds)
            ->orderBy('product_id')
            ->orderBy('variant_id')
            ->lockForUpdate()
            ->get()
            ->keyBy('variant_id');

        $orderItems = DB::table('order_items')
            ->whereIn('order_item_id', $items->pluck('order_item_id')->all())
            ->get()
            ->keyBy('order_item_id');

        $pricing = app(ExchangePricingService::class);
        $now = now();
        $lines = [];
        foreach ($items as $item) {
            $product = $products->get($item->product_id);
            $origVariant = $item->variant_id ? $variants->get((int) $item->variant_id) : null;
            $targetVariantId = $item->replacement_variant_id ? (int) $item->replacement_variant_id : ($item->variant_id ? (int) $item->variant_id : null);
            $replVariant = $targetVariantId ? $variants->get($targetVariantId) : null;
            $qty = (int) ($item->approved_quantity ?? $item->quantity);

            abort_if($product && $product->variant_inventory && ! $item->variant_id, 409, 'Historical variant identity is unknown; operator reconciliation is required.');
            abort_unless($product && (int) $product->status === 1, 409, 'Replacement stock is unavailable.');

            $saved = collect($snapshot['items'])->first(fn ($line) => $line['product_id'] == $item->product_id && ($line['variant_id'] ?? null) == $item->variant_id);
            abort_unless($saved, 409, 'Original product snapshot is unavailable.');

            if ($usesReservation) {
                $res = $reservations->get($item->return_item_id);
                abort_unless($res && $res->state === 'reserved' && (int) $res->replacement_variant_id === (int) $targetVariantId, 409, 'Replacement inventory reservation is missing or no longer active.');
                abort_if($now->greaterThanOrEqualTo($res->expires_at), 409, 'Replacement inventory reservation has expired. Release the expired reservation before creating a new review.');
            }

            if ($product->variant_inventory) {
                abort_unless($replVariant && (int) $replVariant->product_id === (int) $item->product_id && (bool) $replVariant->status, 409, 'Replacement stock is unavailable.');
                if (! $usesReservation && (int) $replVariant->stock < $qty) {
                    abort(409, 'Replacement stock is unavailable.');
                }
                if ($isVariantExchange) {
                    $orderItem = $orderItems->get($item->order_item_id);
                    abort_unless($orderItem, 409, 'Original order item snapshot is missing.');
                    $eval = $pricing->evaluate($orderItem, $product, $origVariant, $replVariant, $snapshot, $usesReservation ? null : $qty);
                    abort_unless($eval['eligible'], 409, $eval['reason'] ?? 'Replacement variant is no longer commercially eligible.');
                }
            } elseif (! $usesReservation && (int) $product->stock < $qty) {
                abort(409, 'Replacement stock is unavailable.');
            }

            $fulfilledLine = [
                ...$saved,
                'variant_id' => $targetVariantId,
                'sku' => $replVariant?->sku ?? ($saved['sku'] ?? null),
                'size' => $replVariant?->size?->size_name ?? ($saved['size'] ?? null),
                'colour' => $replVariant?->colour?->name ?? ($saved['colour'] ?? null),
                'quantity' => $qty,
                'unit_minor' => 0,
                'line_minor' => 0,
                'discount_minor' => 0,
                'total_minor' => 0,
                'tax_minor' => 0,
                'base_minor' => 0,
                'cart' => [],
            ];
            $lines[] = [
                'line' => $fulfilledLine,
                'reservation' => $reservations->get($item->return_item_id),
            ];
        }

        $breakdownLines = array_column($lines, 'line');
        $data = [
            ...$snapshot,
            'payment_method' => 'replacement',
            'items' => $breakdownLines,
            'subtotal_minor' => 0,
            'discount_minor' => 0,
            'tax_minor' => 0,
            'shipping_minor' => 0,
            'shipping_tax_minor' => 0,
            'total_minor' => 0,
            'coupon' => null,
        ];

        $orderId = DB::table('orders')->insertGetId([
            'reference_order_id' => $return->order_id,
            'customer_id' => $return->customer_id,
            'total_amount' => 0,
            'discount' => 0,
            'total_tax_amount' => 0,
            'status' => 'reissued',
            'payment_method' => 'replacement',
            'payment_status' => 'not_required',
            'paid_at' => null,
            'delivery_state' => $snapshot['address']['state'],
            'delivery_charge' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ], 'order_id');

        $inventory = app(ProductInventoryService::class);
        foreach ($lines as $entry) {
            $line = $entry['line'];
            $res = $entry['reservation'];
            if ($res) {
                DB::table('storefront_replacement_reservations')->where('id', $res->id)->update([
                    'state' => 'committed',
                    'committed_at' => $now,
                    'reissued_order_id' => $orderId,
                    'updated_at' => $now,
                ]);
            } else {
                $inventory->move(
                    $line['product_id'],
                    $line['variant_id'] ?? null,
                    -$line['quantity'],
                    'replacement:'.$orderId.':'.($line['variant_id'] ?? 'p'.$line['product_id']),
                    'Replacement for return #'.$return->return_id
                );
                Outbox::record('replacement.stock:'.$orderId.':'.($line['variant_id'] ?? 'p'.$line['product_id']), 'stock.changed', ['product_id' => $line['product_id']]);
            }

            DB::table('order_items')->insert([
                'order_id' => $orderId,
                'product_id' => $line['product_id'],
                'variant_id' => $line['variant_id'] ?? null,
                'variant_snapshot' => json_encode(collect($line)->except(['cart', 'return_policy'])->all()),
                'quantity' => $line['quantity'],
                'actual_price' => Money::decimal($line['actual_minor']),
                'price' => 0,
                'total' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $quoteId = (string) Str::uuid();
        DB::table('storefront_quotes')->insert([
            'id' => $quoteId,
            'customer_id' => $return->customer_id,
            'fingerprint' => hash('sha256', json_encode($data)),
            'payload' => json_encode($data),
            'expires_at' => $now,
            'consumed_order_id' => $orderId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('storefront_checkouts')->insert([
            'order_id' => $orderId,
            'customer_id' => $return->customer_id,
            'quote_id' => $quoteId,
            'idempotency_key' => (string) Str::uuid(),
            'state' => 'committed',
            'expires_at' => $now,
            'committed_at' => $now,
            'address_snapshot' => $original->address_snapshot,
            'breakdown' => json_encode($data),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $returnUpdate = ['reissued_order_id' => $orderId, 'updated_at' => $now];
        if ($isVariantExchange || $usesReservation) {
            $returnUpdate['exchange_status'] = 'fulfilled';
        }
        DB::table('sales_returns')->where('return_id', $return->return_id)->update($returnUpdate);

        DB::table('order_status_logs')->insert([
            'order_id' => $orderId,
            'status' => 'reissued',
            'remarks' => 'Replacement for approved return #'.$return->return_id,
            'changed_by' => $actorId,
            'changed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if ($isVariantExchange || $usesReservation) {
            $this->logEvent(
                $return->return_id,
                'exchange_fulfilled',
                null,
                $actorId,
                'Fulfilled replacement order #'.$orderId.' using reserved inventory',
                ['reissued_order_id' => $orderId]
            );
        }

        Outbox::record('order.created:'.$orderId, 'order.created', ['order_id' => $orderId]);
        Outbox::record('order.confirmed:'.$orderId, 'order.confirmed', ['order_id' => $orderId]);

        return $orderId;
    }

    private function logEvent(int $returnId, string $action, ?string $requestKey, ?int $actorId, string $summary, array $details): void
    {
        $now = now();
        DB::table('sales_return_events')->insert([
            'sales_return_id' => $returnId,
            'sales_return_item_id' => null,
            'action' => $action,
            'request_key' => $requestKey,
            'fingerprint' => $requestKey ? hash('sha256', json_encode($details)) : null,
            'actor_id' => $actorId,
            'summary' => $summary,
            'details' => json_encode($details),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
