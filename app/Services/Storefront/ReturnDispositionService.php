<?php

namespace App\Services\Storefront;

use App\Services\Catalogue\ProductInventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReturnDispositionService
{
    public function recordReceipt(int $returnId, int $adminId, array $data): array
    {
        $requestKey = trim((string) ($data['request_key'] ?? ''));
        abort_if($requestKey === '', 422, 'A request key is required.');
        $requestedLines = $this->normalizeQuantities($data['items'] ?? [], 'quantity');
        if ($requestedLines === []) {
            throw ValidationException::withMessages(['items' => 'Enter a received quantity greater than zero for at least one item.']);
        }
        $notes = isset($data['notes']) ? trim((string) $data['notes']) : null;
        $notes = $notes === '' ? null : $notes;

        return $this->withinReturnLock($returnId, 'receipt_recorded', $requestKey, ['items' => $requestedLines, 'notes' => $notes], function (object $return, string $fingerprint) use ($returnId, $adminId, $requestKey, $requestedLines, $notes) {
            abort_unless(in_array($return->status, ['accepted', 'picked_up', 'collected'], true), 409, 'Only accepted, picked up, or collected returns can record physical receipt.');

            $items = DB::table('sales_return_items')
                ->where('sales_return_id', $returnId)
                ->orderBy('return_item_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('return_item_id');

            $orderItems = DB::table('order_items')
                ->whereIn('order_item_id', $items->pluck('order_item_id')->all())
                ->get()
                ->keyBy('order_item_id');

            $now = now();
            $recorded = [];
            foreach ($requestedLines as $returnItemId => $delta) {
                $item = $items->get($returnItemId);
                if (! $item) {
                    throw ValidationException::withMessages(['items' => 'Return item #'.$returnItemId.' does not belong to this return.']);
                }
                $approvedQty = (int) $item->quantity;
                $newReceived = (int) $item->received_quantity + $delta;
                if ($newReceived > $approvedQty) {
                    throw ValidationException::withMessages(['items' => 'Received quantity ('.$newReceived.') cannot exceed approved return quantity ('.$approvedQty.').']);
                }
                $combinedNotes = $this->appendNote($item->receipt_notes, $notes);
                DB::table('sales_return_items')->where('return_item_id', $returnItemId)->update([
                    'received_quantity' => $newReceived,
                    'received_at' => $now,
                    'received_by' => $adminId,
                    'receipt_notes' => $combinedNotes,
                    'updated_at' => $now,
                ]);
                $item->received_quantity = $newReceived;
                $orderItem = $orderItems->get($item->order_item_id);
                $snapshot = $orderItem && $orderItem->variant_snapshot ? json_decode($orderItem->variant_snapshot, true) : [];
                $recorded[] = [
                    'return_item_id' => $returnItemId,
                    'order_id' => (int) $return->order_id,
                    'order_item_id' => (int) $item->order_item_id,
                    'variant_id' => $item->variant_id ? (int) $item->variant_id : null,
                    'sku' => $snapshot['sku'] ?? null,
                    'size' => $snapshot['size'] ?? null,
                    'colour' => $snapshot['colour'] ?? null,
                    'requested_quantity' => $approvedQty,
                    'received_delta' => $delta,
                    'received_quantity' => $newReceived,
                    'notes' => $notes,
                ];
            }

            $allReceived = $items->every(fn ($item) => (int) $item->received_quantity >= (int) $item->quantity);
            $returnUpdate = ['received_at' => $return->received_at ?? $now, 'received_by' => $adminId, 'updated_at' => $now];
            $promotedToCollected = false;
            if ($allReceived && in_array($return->status, ['accepted', 'picked_up'], true)) {
                $returnUpdate['status'] = 'collected';
                $promotedToCollected = true;
            }
            if ($return->return_type === 'replacement' && in_array($return->exchange_status, ['cancelled', 'expired'], true)) {
                $returnUpdate['resolution_status'] = 'pending_commercial_review';
                OperationalAlert::record('exchange_unresolved_obligation', 'return:'.$returnId);
            }
            DB::table('sales_returns')->where('return_id', $returnId)->update($returnUpdate);

            if ($promotedToCollected) {
                $this->logEvent($returnId, null, 'status_changed', null, null, $adminId, 'Status updated from '.$return->status.' to collected after full physical receipt', [
                    'from' => $return->status,
                    'to' => 'collected',
                ]);
            }

            $eventId = $this->logEvent(
                $returnId,
                count($recorded) === 1 ? $recorded[0]['return_item_id'] : null,
                'receipt_recorded',
                $requestKey,
                $fingerprint,
                $adminId,
                'Recorded physical receipt for '.count($recorded).' return item(s)',
                ['items' => $recorded, 'all_received' => $allReceived]
            );

            return ['duplicate' => false, 'return_id' => $returnId, 'event_id' => $eventId, 'status' => $returnUpdate['status'] ?? $return->status, 'items' => $recorded];
        });
    }

    public function recordInspection(int $returnId, int $adminId, array $data): array
    {
        $requestKey = trim((string) ($data['request_key'] ?? ''));
        abort_if($requestKey === '', 422, 'A request key is required.');

        $lines = [];
        foreach ($data['items'] ?? [] as $row) {
            $id = (int) ($row['return_item_id'] ?? 0);
            $sellable = (int) ($row['sellable_quantity'] ?? 0);
            $damaged = (int) ($row['damaged_quantity'] ?? 0);
            $rejected = (int) ($row['rejected_quantity'] ?? 0);
            if ($id < 1 || $sellable < 0 || $damaged < 0 || $rejected < 0) {
                throw ValidationException::withMessages(['items' => 'Inspection quantities must be non-negative integers.']);
            }
            if (($sellable + $damaged + $rejected) === 0) {
                continue;
            }
            $lines[$id] = [
                'sellable_quantity' => ($lines[$id]['sellable_quantity'] ?? 0) + $sellable,
                'damaged_quantity' => ($lines[$id]['damaged_quantity'] ?? 0) + $damaged,
                'rejected_quantity' => ($lines[$id]['rejected_quantity'] ?? 0) + $rejected,
            ];
        }
        if ($lines === []) {
            throw ValidationException::withMessages(['items' => 'Specify at least one sellable, damaged, or rejected quantity to inspect.']);
        }
        ksort($lines, SORT_NUMERIC);
        $notes = isset($data['notes']) ? trim((string) $data['notes']) : null;
        $notes = $notes === '' ? null : $notes;

        return $this->withinReturnLock($returnId, 'inspection_recorded', $requestKey, ['items' => $lines, 'notes' => $notes], function (object $return, string $fingerprint) use ($returnId, $adminId, $requestKey, $lines, $notes) {
            abort_unless(in_array($return->status, ['accepted', 'picked_up', 'collected', 'refunded', 'replaced'], true), 409, 'Only accepted, received, or settled returns can be inspected.');

            $items = DB::table('sales_return_items')
                ->where('sales_return_id', $returnId)
                ->orderBy('return_item_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('return_item_id');

            $now = now();
            $inspected = [];
            foreach ($lines as $returnItemId => $counts) {
                $item = $items->get($returnItemId);
                if (! $item) {
                    throw ValidationException::withMessages(['items' => 'Return item #'.$returnItemId.' does not belong to this return.']);
                }
                $receivedQty = (int) $item->received_quantity;
                if ($receivedQty < 1) {
                    throw ValidationException::withMessages(['items' => 'Return item #'.$returnItemId.' has not been physically received yet.']);
                }
                $newSellable = (int) $item->sellable_quantity + $counts['sellable_quantity'];
                $newDamaged = (int) $item->damaged_quantity + $counts['damaged_quantity'];
                $newRejected = (int) $item->rejected_quantity + $counts['rejected_quantity'];
                $totalInspected = $newSellable + $newDamaged + $newRejected;

                if ($newSellable < (int) $item->restocked_quantity) {
                    throw ValidationException::withMessages(['items' => 'Inspected sellable quantity cannot be reduced below already restocked quantity ('.(int) $item->restocked_quantity.').']);
                }
                if ($totalInspected > $receivedQty) {
                    throw ValidationException::withMessages(['items' => 'Inspected quantities ('.$totalInspected.') cannot exceed physically received quantity ('.$receivedQty.').']);
                }

                $itemStatus = $this->resolveItemInspectionStatus($receivedQty, $newSellable, $newDamaged, $newRejected);
                $combinedNotes = $this->appendNote($item->inspection_notes, $notes);

                DB::table('sales_return_items')->where('return_item_id', $returnItemId)->update([
                    'sellable_quantity' => $newSellable,
                    'damaged_quantity' => $newDamaged,
                    'rejected_quantity' => $newRejected,
                    'inspection_status' => $itemStatus,
                    'inspected_at' => $now,
                    'inspected_by' => $adminId,
                    'inspection_notes' => $combinedNotes,
                    'updated_at' => $now,
                ]);
                $item->sellable_quantity = $newSellable;
                $item->damaged_quantity = $newDamaged;
                $item->rejected_quantity = $newRejected;
                $item->inspection_status = $itemStatus;

                $inspected[] = [
                    'return_item_id' => $returnItemId,
                    'received_quantity' => $receivedQty,
                    'sellable_quantity' => $newSellable,
                    'damaged_quantity' => $newDamaged,
                    'rejected_quantity' => $newRejected,
                    'inspection_status' => $itemStatus,
                    'notes' => $notes,
                ];
            }

            $overallStatus = $this->resolveReturnInspectionStatus($items->all());
            $returnUpdate = [
                'inspection_status' => $overallStatus,
                'inspected_at' => $now,
                'inspected_by' => $adminId,
                'updated_at' => $now,
            ];
            if ($return->return_type === 'replacement' && $items->contains(fn ($i) => (int) $i->damaged_quantity > 0 || (int) $i->rejected_quantity > 0)) {
                $returnUpdate['resolution_status'] = 'pending_commercial_review';
                OperationalAlert::record('exchange_unresolved_obligation', 'return:'.$returnId);
            }
            DB::table('sales_returns')->where('return_id', $returnId)->update($returnUpdate);

            $eventId = $this->logEvent(
                $returnId,
                count($inspected) === 1 ? $inspected[0]['return_item_id'] : null,
                'inspection_recorded',
                $requestKey,
                $fingerprint,
                $adminId,
                'Recorded quality inspection ('.$overallStatus.') for '.count($inspected).' return item(s)',
                ['inspection_status' => $overallStatus, 'items' => $inspected]
            );

            return ['duplicate' => false, 'return_id' => $returnId, 'event_id' => $eventId, 'inspection_status' => $overallStatus, 'items' => $inspected];
        });
    }

    public function restockSellable(int $returnId, int $adminId, array $data): array
    {
        $requestKey = trim((string) ($data['request_key'] ?? ''));
        abort_if($requestKey === '', 422, 'A request key is required.');
        $requestedLines = $this->normalizeQuantities($data['items'] ?? [], 'quantity');
        if ($requestedLines === []) {
            throw ValidationException::withMessages(['items' => 'Specify a restock quantity greater than zero for at least one sellable item.']);
        }
        $notes = isset($data['notes']) ? trim((string) $data['notes']) : null;
        $notes = $notes === '' ? null : $notes;

        return $this->withinReturnLock($returnId, 'variant_restocked', $requestKey, ['items' => $requestedLines, 'notes' => $notes], function (object $return, string $fingerprint) use ($returnId, $adminId, $requestKey, $requestedLines, $notes) {
            abort_unless(in_array($return->status, ['accepted', 'picked_up', 'collected', 'refunded', 'replaced'], true), 409, 'Only accepted, received, or settled returns can restock inspected items.');

            $items = DB::table('sales_return_items')
                ->where('sales_return_id', $returnId)
                ->orderBy('product_id')
                ->orderBy('variant_id')
                ->orderBy('return_item_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('return_item_id');

            $targets = [];
            foreach ($requestedLines as $returnItemId => $delta) {
                $item = $items->get($returnItemId);
                if (! $item) {
                    throw ValidationException::withMessages(['items' => 'Return item #'.$returnItemId.' does not belong to this return.']);
                }
                $remainingSellable = (int) $item->sellable_quantity - (int) $item->restocked_quantity;
                if ($delta > $remainingSellable) {
                    throw ValidationException::withMessages(['items' => 'Restock quantity ('.$delta.') exceeds remaining inspected sellable quantity ('.$remainingSellable.') for return item #'.$returnItemId.'.']);
                }
                $targets[] = ['item' => $item, 'delta' => $delta];
            }

            // Preserve deterministic lock ordering: products ascending, then variants ascending.
            usort($targets, fn ($a, $b) => [(int) $a['item']->product_id, (int) ($a['item']->variant_id ?? 0), (int) $a['item']->return_item_id]
                <=> [(int) $b['item']->product_id, (int) ($b['item']->variant_id ?? 0), (int) $b['item']->return_item_id]);

            $now = now();
            $restocked = [];
            $inventory = app(ProductInventoryService::class);
            foreach ($targets as ['item' => $item, 'delta' => $delta]) {
                $product = DB::table('products')->where('product_id', $item->product_id)->lockForUpdate()->first();
                abort_unless($product && (bool) $product->variant_inventory && $item->variant_id !== null, 409, 'Historical variant identity is missing or unmapped; manual reconciliation is required.');

                $variant = DB::table('product_variants')->where('product_id', $item->product_id)->where('variant_id', $item->variant_id)->lockForUpdate()->first();
                abort_unless($variant, 409, 'Purchased variant record no longer exists; manual reconciliation is required.');

                $movementKey = 'return_restock:'.$item->return_item_id.':'.$requestKey;
                $reason = 'Approved sellable return restock for return #'.$returnId.' item #'.$item->return_item_id.($notes ? ' — '.$notes : '');
                $inventory->move((int) $item->product_id, (int) $item->variant_id, $delta, $movementKey, $reason);

                $newRestocked = (int) $item->restocked_quantity + $delta;
                DB::table('sales_return_items')->where('return_item_id', $item->return_item_id)->update([
                    'restocked_quantity' => $newRestocked,
                    'restocked_at' => $now,
                    'restocked_by' => $adminId,
                    'updated_at' => $now,
                ]);
                Outbox::record('return.restock:'.$item->return_item_id.':'.$requestKey, 'stock.changed', ['product_id' => (int) $item->product_id]);

                $restocked[] = [
                    'return_item_id' => (int) $item->return_item_id,
                    'product_id' => (int) $item->product_id,
                    'variant_id' => (int) $item->variant_id,
                    'sku' => $variant->sku,
                    'variant_active' => (bool) $variant->status,
                    'restocked_delta' => $delta,
                    'restocked_quantity' => $newRestocked,
                    'movement_key' => $movementKey,
                ];
            }

            $eventId = $this->logEvent(
                $returnId,
                count($restocked) === 1 ? $restocked[0]['return_item_id'] : null,
                'variant_restocked',
                $requestKey,
                $fingerprint,
                $adminId,
                'Restocked '.collect($restocked)->sum('restocked_delta').' sellable unit(s) into variant inventory',
                ['items' => $restocked, 'notes' => $notes]
            );

            return ['duplicate' => false, 'return_id' => $returnId, 'event_id' => $eventId, 'items' => $restocked];
        });
    }

    private function withinReturnLock(int $returnId, string $action, string $requestKey, array $payload, callable $callback): array
    {
        $initial = DB::table('sales_returns')->where('return_id', $returnId)->first();
        abort_unless($initial, 404, 'Return not found.');
        abort_unless(DB::table('storefront_return_requests')->where('return_id', $returnId)->exists(), 409, 'Legacy return requires manual reconciliation before receipt, inspection, or restocking.');

        $fingerprint = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($returnId, $initial, $action, $requestKey, $fingerprint, $callback) {
            app(CheckoutService::class)->lockCustomer((int) $initial->customer_id, false);
            DB::table('orders')->where('order_id', $initial->order_id)->lockForUpdate()->first();
            $return = DB::table('sales_returns')->where('return_id', $returnId)->lockForUpdate()->first();
            abort_unless($return, 404, 'Return not found.');

            $existing = DB::table('sales_return_events')
                ->where('sales_return_id', $returnId)
                ->where('action', $action)
                ->where('request_key', $requestKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                abort_unless(hash_equals((string) $existing->fingerprint, $fingerprint), 409, 'This return action key was already used with different details.');

                return ['duplicate' => true, 'return_id' => $returnId, 'event_id' => $existing->id];
            }

            return $callback($return, $fingerprint);
        }, 5);
    }

    private function normalizeQuantities(array $rows, string $field): array
    {
        $normalized = [];
        foreach ($rows as $row) {
            $id = (int) ($row['return_item_id'] ?? 0);
            $qty = (int) ($row[$field] ?? 0);
            if ($id < 1 || $qty < 0) {
                throw ValidationException::withMessages(['items' => 'Return quantities must be non-negative integers.']);
            }
            if ($qty > 0) {
                $normalized[$id] = ($normalized[$id] ?? 0) + $qty;
            }
        }
        ksort($normalized, SORT_NUMERIC);

        return $normalized;
    }

    private function resolveItemInspectionStatus(int $received, int $sellable, int $damaged, int $rejected): string
    {
        $inspected = $sellable + $damaged + $rejected;
        if ($inspected === 0) {
            return 'pending_inspection';
        }
        if ($inspected < $received) {
            return 'partial';
        }
        $nonZero = ($sellable > 0 ? 1 : 0) + ($damaged > 0 ? 1 : 0) + ($rejected > 0 ? 1 : 0);
        if ($nonZero > 1) {
            return 'mixed';
        }

        return $sellable > 0 ? 'sellable' : ($damaged > 0 ? 'damaged' : 'rejected');
    }

    private function resolveReturnInspectionStatus(array $items): string
    {
        $anyInspected = false;
        $allCompleted = count($items) > 0;
        foreach ($items as $item) {
            $inspected = (int) $item->sellable_quantity + (int) $item->damaged_quantity + (int) $item->rejected_quantity;
            if ($inspected > 0) {
                $anyInspected = true;
            }
            if ((int) $item->received_quantity < (int) $item->quantity || $inspected < (int) $item->received_quantity) {
                $allCompleted = false;
            }
        }
        if ($allCompleted) {
            return 'completed';
        }

        return $anyInspected ? 'partial' : 'pending_inspection';
    }

    private function appendNote(?string $existing, ?string $incoming): ?string
    {
        if ($incoming === null) {
            return $existing;
        }

        return $existing ? $existing."\n".$incoming : $incoming;
    }

    private function logEvent(int $returnId, ?int $itemId, string $action, ?string $requestKey, ?string $fingerprint, ?int $actorId, string $summary, array $details = []): int
    {
        $now = now();

        return (int) DB::table('sales_return_events')->insertGetId([
            'sales_return_id' => $returnId,
            'sales_return_item_id' => $itemId,
            'action' => $action,
            'request_key' => $requestKey,
            'fingerprint' => $fingerprint,
            'actor_id' => $actorId,
            'summary' => $summary,
            'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
