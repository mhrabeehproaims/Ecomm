<?php

namespace App\Http\Controllers;

use App\Mail\OrderReissuedMail;
use App\Mail\ReturnAcceptMail;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusLog;
use App\Models\Product;
use App\Models\SalesReturn;
use App\Models\SalesReturnItems;
use App\Models\StockManagement;
use App\Services\Storefront\ExchangePricingService;
use App\Services\Storefront\ReplacementService;
use App\Services\Storefront\ReturnDispositionService;
use App\Services\Storefront\ReturnService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SalesReturnController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $returns = SalesReturn::with('customer', 'items', 'order', 'reforder')->withCount('items')->latest()->paginate(10);

        return view('SalesReturn.returns', compact('returns'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request) {}

    /**
     * Display the specified resource.
     */
    public function show($id)
    {
        try {
            $returnId = is_numeric($id) ? (int) $id : (int) decrypt($id);
        } catch (\Throwable) {
            abort(404);
        }

        $return_details = SalesReturn::disableCache()
            ->with([
                'customer', 'order', 'reforder', 'items.orderItem', 'items.product.primaryImage',
                'items.variant.colour', 'items.variant.size', 'items.replacementVariant.colour',
                'items.replacementVariant.size', 'items.reservation', 'reservations',
                'events.actor', 'approvedBy', 'receivedBy', 'inspectedBy', 'rejectedBy', 'cancelledBy',
            ])
            ->where('return_id', $returnId)
            ->firstOrFail();

        $isStorefrontReturn = DB::table('storefront_return_requests')->where('return_id', $returnId)->exists();
        $deliveryEvidenceAt = collect([
            DB::table('order_status_logs')->where('order_id', $return_details->order_id)->where('status', 'delivered')->min('changed_at'),
            DB::table('delivery_followups')->where('order_id', $return_details->order_id)->where('delivery_status', 'delivered')->min('created_at'),
        ])->filter()->sort()->first();

        $exchangeDiagnostics = [];
        if ($return_details->return_type === 'replacement' && $isStorefrontReturn) {
            $checkout = DB::table('storefront_checkouts')->where('order_id', $return_details->order_id)->first();
            $breakdown = $checkout ? json_decode($checkout->breakdown, true) : null;
            $pricing = app(ExchangePricingService::class);
            foreach ($return_details->items as $item) {
                $repl = $item->replacementVariant ?? $item->variant;
                if ($item->product && $item->orderItem && $repl) {
                    $exchangeDiagnostics[$item->return_item_id] = $pricing->evaluate(
                        $item->orderItem,
                        $item->product,
                        $item->variant,
                        $repl,
                        $breakdown,
                        (int) ($item->approved_quantity ?? $item->quantity)
                    );
                }
            }
        }

        return view('SalesReturn.return-details', compact('return_details', 'isStorefrontReturn', 'deliveryEvidenceAt', 'exchangeDiagnostics'));
    }

    public function recordReceipt($id, Request $request, ReturnDispositionService $service)
    {
        $data = $request->validate([
            'request_key' => 'required|string|max:120',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.return_item_id' => 'required|integer|min:1',
            'items.*.quantity' => 'required|integer|min:0|max:10000',
        ]);

        $result = $service->recordReceipt((int) $id, (int) auth('web')->id(), $data);
        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'result' => $result]);
        }

        return back()->with('message', $result['duplicate'] ? 'Receipt was already recorded for this request.' : 'Physical return receipt recorded.');
    }

    public function recordInspection($id, Request $request, ReturnDispositionService $service)
    {
        $data = $request->validate([
            'request_key' => 'required|string|max:120',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.return_item_id' => 'required|integer|min:1',
            'items.*.sellable_quantity' => 'required|integer|min:0|max:10000',
            'items.*.damaged_quantity' => 'required|integer|min:0|max:10000',
            'items.*.rejected_quantity' => 'required|integer|min:0|max:10000',
        ]);

        $result = $service->recordInspection((int) $id, (int) auth('web')->id(), $data);
        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'result' => $result]);
        }

        return back()->with('message', $result['duplicate'] ? 'Inspection was already recorded for this request.' : 'Quality inspection recorded.');
    }

    public function restock($id, Request $request, ReturnDispositionService $service)
    {
        $data = $request->validate([
            'request_key' => 'required|string|max:120',
            'notes' => 'nullable|string|max:1000',
            'items' => 'required|array|min:1',
            'items.*.return_item_id' => 'required|integer|min:1',
            'items.*.quantity' => 'required|integer|min:0|max:10000',
        ]);

        $result = $service->restockSellable((int) $id, (int) auth('web')->id(), $data);
        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'result' => $result]);
        }

        return back()->with('message', $result['duplicate'] ? 'Sellable restock was already recorded for this request.' : 'Sellable returned stock added to variant inventory.');
    }

    public function reserveExchange($id, Request $request, ReplacementService $service)
    {
        $data = $request->validate(['request_key' => 'nullable|string|max:120']);
        $result = $service->approveAndReserve((int) $id, (int) auth('web')->id(), $data['request_key'] ?? null);
        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'result' => $result]);
        }

        return back()->with('message', $result['duplicate'] ? 'Replacement inventory was already reserved.' : 'Exchange approved and replacement variant stock reserved.');
    }

    public function fulfillExchange($id, Request $request, ReturnService $returns)
    {
        $returns->transition((int) $id, 'replaced', (int) auth('web')->id());
        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'message' => 'Replacement order created from reserved inventory.']);
        }

        return back()->with('message', 'Replacement order fulfilled using reserved inventory.');
    }

    public function cancelExchange($id, Request $request, ReplacementService $service)
    {
        $data = $request->validate([
            'request_key' => 'nullable|string|max:120',
            'reason' => 'nullable|string|max:500',
        ]);
        $result = $service->cancelExchange((int) $id, (int) auth('web')->id(), $data['reason'] ?? null, $data['request_key'] ?? null);
        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'result' => $result]);
        }

        return back()->with('message', $result['duplicate'] ? 'This exchange was already cancelled.' : 'Exchange cancelled and active reservation released.');
    }

    public function releaseExpiredExchange($id, Request $request, ReplacementService $service)
    {
        $result = $service->releaseExpiredReservation((int) $id, (int) auth('web')->id());
        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'result' => $result]);
        }

        return back()->with('message', $result['released_count'] > 0 ? 'Expired replacement reservation released.' : 'No expired reservation required release.');
    }

    public function recordDeliveryEvidence($id, Request $request)
    {
        $data = $request->validate([
            'tracking_id' => 'required|string|max:100',
            'status' => 'required|in:despatched,ontransist,delivered',
        ]);

        $actorId = (int) auth('web')->id();
        DB::transaction(function () use ($id, $data, $actorId) {
            $return = DB::table('sales_returns')->where('return_id', (int) $id)->lockForUpdate()->first();
            abort_unless($return && $return->reissued_order_id, 409, 'Replacement order must be fulfilled before recording replacement delivery evidence.');
            $order = DB::table('orders')->where('order_id', $return->reissued_order_id)->lockForUpdate()->first();
            abort_unless($order && $order->payment_method === 'replacement', 409, 'Linked replacement order not found.');

            $now = now();
            DB::table('orders')->where('order_id', $order->order_id)->update([
                'delivery_tracking_id' => $data['tracking_id'],
                'status' => $data['status'],
                'updated_at' => $now,
            ]);
            DB::table('order_status_logs')->insert([
                'order_id' => $order->order_id,
                'status' => $data['status'],
                'remarks' => 'Replacement tracking '.$data['tracking_id'],
                'changed_by' => $actorId,
                'changed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('sales_return_events')->insert([
                'sales_return_id' => (int) $id,
                'sales_return_item_id' => null,
                'action' => 'replacement_delivery_recorded',
                'request_key' => null,
                'fingerprint' => null,
                'actor_id' => $actorId,
                'summary' => 'Recorded replacement delivery update ('.$data['status'].')',
                'details' => json_encode(['reissued_order_id' => (int) $order->order_id, 'status' => $data['status'], 'tracking_id' => $data['tracking_id']]),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }, 5);

        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'message' => 'Replacement delivery evidence recorded.']);
        }

        return back()->with('message', 'Replacement delivery evidence recorded.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(SalesReturn $salesReturn)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, SalesReturn $salesReturn)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(SalesReturn $salesReturn)
    {
        //
    }

    //     public function update_status($id, Request $request)
    //     {
    //         $request->validate([
    //             'status' => 'required|in:requested,accepted,rejected,picked_up,collected,refunded,replaced'
    //         ]);

    //         $status = $request->status;
    //         $salesReturn = SalesReturn::with(['order', 'items.product'])->findOrFail($id);

    //         // ✅ Update main return record status
    //         $salesReturn->update(['status' => $status]);

    //         // 🧾 Handle Refund Logic
    //         if ($status == "refunded") {
    //             foreach ($salesReturn->items as $item) {
    //                 $product = $item->product;

    //                 $product->increment('stock', $item->quantity);

    //                 StockManagement::create([
    //                     'product_id'   => $product->product_id,
    //                     'quantity'     => $item->quantity,
    //                     'stock_status' => 'in_stock',
    //                     'notes'        => 'Product returned from sales',
    //                 ]);
    //             }
    //         }

    //         // 🔄 Handle Replace (Re-Issue) Logic
    //         if ($status == "replaced") {
    //             $originalOrder = $salesReturn->order;
    //             $user = $originalOrder->customer;

    //             DB::beginTransaction();
    //             try {
    //                 // ✅ Step 1: Create new re-issued order
    //                 $newOrder = Order::create([
    //                     'customer_id'        => $user->customer_id,
    //                     'reference_order_id' => $originalOrder->order_id,
    //                     'total_tax_amount'   => 0,
    //                     'discount'           => 0,
    //                     'total_amount'       => 0,
    //                     'status'             => 'reissued',
    //                     'payment_status'     => 'unpaid',
    //                     'paid_at'            => now(),
    //                 ]);

    //                 // ✅ Step 2: Add reissued products to order_items
    //                 foreach ($salesReturn->items as $item) {
    //                     $product = $item->product;
    //                     $price = $product->special_price;

    //                     OrderItem::create([
    //                         'order_id'       => $newOrder->order_id,
    //                         'product_id'     => $product->product_id,
    //                         'quantity'       => $item->quantity,
    //                         'price'          => $price,
    //                         'total'          => $price * $item->quantity,
    //                         'tax_percent'    => $product->taxSchedule->tax_percentage ?? 0,
    //                         'cgst_percent'   => $product->taxSchedule->cgst ?? 0,
    //                         'sgst_percent'   => $product->taxSchedule->sgst ?? 0,
    //                         'igst_percent'   => $product->taxSchedule->igst ?? 0,
    //                         'amount_wo_tax'  => $price,
    //                         'cgst_amount'    => 0,
    //                         'sgst_amount'    => 0,
    //                         'igst_amount'    => 0,
    //                     ]);

    //                     // ✅ Step 3: Reduce stock for replaced product
    //                     // $product->decrement('stock', $item->quantity);

    //                     // StockManagement::create([
    //                     //     'product_id'   => $product->product_id,
    //                     //     'quantity'     => $item->quantity,
    //                     //     'stock_status' => 'out_stock',
    //                     //     'notes'        => 'Product reissued as replacement',
    //                     // ]);
    //                 }

    //                 // ✅ Step 4: Link reissued order to sales_return
    //                 $salesReturn->update([
    //                     'reissued_order_id' => $newOrder->order_id,
    //                 ]);

    //                 OrderStatusLog::create([
    //                     'order_id'   => $newOrder->order_id,
    //                     'status'     => 'Reissued',
    //                     'changed_by' => 1, //Admin
    //                     'remarks'    => 'Status updated by admin',
    //                 ]);

    //                 DB::commit();

    //                 // Send mail or notification
    //                 if (filled($user->email)) {
    //                     Mail::to($user->email)->send(new OrderReissuedMail($newOrder, $originalOrder));
    //                 }
    //             } catch (\Exception $e) {
    //                 DB::rollBack();
    //                 return response()->json([
    //                     'status' => 'error',
    //                     'message' => 'Reissue failed: ' . $e->getMessage(),
    //                 ], 500);
    //             }
    //         }

    //         return response()->json([
    //             'status' => 'success',
    //             'status2' => $status,
    //         ]);
    //     }

    public function update_status($id, Request $request)
    {
        $abilityMap = [
            'requested' => 'approve-returns',
            'accepted' => 'approve-returns',
            'rejected' => 'approve-returns',
            'picked_up' => 'receive-returns',
            'collected' => 'receive-returns',
            'refunded' => 'process-refunds',
            'replaced' => 'fulfill-exchanges',
        ];
        // Preserve legacy returns; new storefront requests use strict, idempotent transitions.
        if (\Illuminate\Support\Facades\Schema::hasTable('storefront_return_requests')
            && DB::table('storefront_return_requests')->where('return_id', $id)->exists()) {
            $data = $request->validate(['status' => 'required|in:requested,accepted,rejected,picked_up,collected,refunded,replaced']);
            if (auth('web')->check()) {
                \Illuminate\Support\Facades\Gate::authorize($abilityMap[$data['status']]);
            }
            app(ReturnService::class)->transition((int) $id, $data['status'], auth('web')->id());

            return response()->json(['status' => 'success', 'status2' => $data['status'], 'message' => 'Return status updated.']);
        }
        if (auth('web')->check()) {
            $requested = (string) $request->input('status', 'accepted');
            \Illuminate\Support\Facades\Gate::authorize($abilityMap[$requested] ?? 'approve-returns');
        }
        abort_if(DB::table('sales_return_items')->where('sales_return_id', $id)->whereIn('product_id', DB::table('products')->where('variant_inventory', 1)->select('product_id'))->exists(), 409, 'Legacy variant identity requires reconciliation before inventory or financial changes.');
        $request->validate([
            'status' => 'required|in:requested,accepted,rejected,picked_up,collected,refunded,replaced',
        ]);

        $status = $request->status;
        DB::beginTransaction();

        try {
            $salesReturn = SalesReturn::disableCache()->with(['order.customer', 'items.product.taxSchedule'])->lockForUpdate()->findOrFail($id);
            $products = DB::table('products')->whereIn('product_id', $salesReturn->items->pluck('product_id')->unique()->all())
                ->orderBy('product_id')->lockForUpdate()->get();
            if ($products->contains(fn ($product) => $product->variant_inventory)) {
                DB::rollBack();

                return response()->json(['status' => 'error', 'message' => 'Legacy variant identity requires reconciliation before inventory or financial changes.'], 409);
            }
            if (in_array($salesReturn->status, ['refunded', 'replaced'], true)) {
                DB::rollBack();

                return response()->json(['status' => 'error', 'message' => 'This legacy return is already complete and requires reconciliation.'], 409);
            }
            if ($status === 'replaced') {
                DB::rollBack();

                return response()->json(['status' => 'error', 'message' => 'Legacy replacement requires reviewed financial terms and historical delivery evidence.'], 409);
            }
            $salesReturn->update(['status' => $status]);
            $originalOrder = $salesReturn->order;
            $user = $originalOrder->customer;
            if ($status === 'accepted') {
                $item = SalesReturnItems::where('sales_return_id', $id)->first();
                if (filled($user->email)) {
                    Mail::to($user->email)->send(new ReturnAcceptMail($user, $item));
                }
                OrderStatusLog::create([
                    'order_id' => $originalOrder->order_id,
                    'status' => 'accepted',
                    'changed_by' => 1,
                    'remarks' => 'Return Accepted',
                ]);
            } elseif ($status === 'refunded') {
                foreach ($salesReturn->items as $item) {
                    $product = $item->product;

                    $product->increment('stock', $item->quantity);

                    StockManagement::create([
                        'product_id' => $product->product_id,
                        'quantity' => $item->quantity,
                        'stock_status' => 'refunded',
                        'notes' => 'Refunded product returned from sales return ID: '.$salesReturn->return_id,
                    ]);
                }

                OrderStatusLog::create([
                    'order_id' => $originalOrder->order_id,
                    'status' => 'refunded',
                    'changed_by' => 1,
                    'remarks' => 'Amount Refunded',
                ]);
            } else {
                OrderStatusLog::create([
                    'order_id' => $originalOrder->order_id,
                    'status' => 'delivered',
                    'changed_by' => 1,
                    'remarks' => '',
                ]);
            }

            DB::commit();

            return response()->json([
                'status' => 'success',
                'status2' => $status,
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();

            return response()->json([
                'status' => 'error',
                'message' => 'Action failed: '.$e->getMessage(),
            ], 500);
        }
    }

    public function reverseTaxCalc($tax_percentage, $total_amount)
    {
        // Method: 1
        // $base = ($total_amount*100)/(100+$tax_percentage);
        // $tax = $total_amount - $base;

        // Method: 2
        $base = $total_amount / (1 + ($tax_percentage / 100));
        $tax = $total_amount - $base;

        return [
            'base_price' => round($base, 2),
            'tax_amount' => round($tax, 2),
        ];
    }
}
