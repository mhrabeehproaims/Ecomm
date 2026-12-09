<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrderHistoryResource;
use App\Models\DeliveryChargeRate;
use App\Models\DeliverySetting;
use App\Models\Order;
use App\Services\Storefront\CheckoutAccess;
use App\Services\Storefront\CheckoutPricing;
use App\Services\Storefront\CheckoutService;
use App\Services\Storefront\ReturnService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class StorefrontCheckoutController extends Controller
{
    public function capabilities()
    {
        $mode = CheckoutAccess::mode();
        $razorpayEnabled = CheckoutAccess::razorpayEnabled();
        $codEnabled = CheckoutAccess::codEnabled();
        $availableMethods = CheckoutAccess::availablePaymentMethods();
        $key = (string) config('storefront.razorpay_key', '');
        $secret = (string) config('storefront.razorpay_secret', '');
        $paymentTestConfigured = $razorpayEnabled && str_starts_with($key, 'rzp_test_') && strlen($secret) >= 8;
        $paymentConfigured = $razorpayEnabled && ($mode === CheckoutAccess::MODE_LIVE
            ? ((app()->environment('production') ? str_starts_with($key, 'rzp_live_') : (str_starts_with($key, 'rzp_live_') || $paymentTestConfigured)) && strlen($secret) >= 8)
            : $paymentTestConfigured);

        return response()->json([
            'checkoutEnabled' => CheckoutAccess::enabled(),
            'checkoutMode' => $mode,
            'testMode' => $mode !== CheckoutAccess::MODE_LIVE,
            'paymentTestConfigured' => $paymentTestConfigured,
            'paymentConfigured' => $paymentConfigured,
            'codEnabled' => $codEnabled,
            'razorpayEnabled' => $razorpayEnabled,
            'availablePaymentMethods' => $availableMethods,
            'defaultPaymentMethod' => $availableMethods[0] ?? null,
            'variantExchangeEnabled' => CheckoutAccess::enabled() && (bool) config('storefront.variant_exchange_enabled', false),
        ]);
    }

    public function deliveryCharges()
    {
        $distanceEnabled = false;
        $rates = [];

        if (Schema::hasTable('delivery_settings') && Schema::hasTable('delivery_charge_rates')) {
            $setting = DeliverySetting::query()->orderBy('id')->first();
            $distanceEnabled = (bool) ($setting?->is_enabled ?? false);
            $rates = DeliveryChargeRate::query()
                ->where('is_active', true)
                ->orderBy('min_distance_m')
                ->get()
                ->map(fn (DeliveryChargeRate $rate) => [
                    'name' => $rate->name,
                    'min_distance_km' => DeliveryChargeRate::formatKm($rate->min_distance_m),
                    'max_distance_km' => DeliveryChargeRate::formatKm($rate->max_distance_m),
                    'charge_minor' => (int) $rate->charge_minor,
                ])
                ->values()
                ->all();
        }

        $stateRates = config('storefront.shipping_minor', []);
        if (! is_array($stateRates)) {
            $stateRates = [];
        }

        return response()->json([
            'status' => 'success',
            'distance_enabled' => $distanceEnabled,
            'rates' => $rates,
            'state_rates' => $stateRates,
        ]);
    }

    public function preview(Request $request, CheckoutPricing $pricing)
    {
        $data = $request->validate([
            'address_id' => 'required|integer|min:1',
            'coupon_code' => 'nullable|string|max:100',
            'payment_method' => 'nullable|in:cod,online',
        ]);
        $requested = $data['payment_method'] ?? null;
        $method = ($requested === 'cod' || (! CheckoutAccess::razorpayEnabled() && config('storefront.cod_enabled')))
            && config('storefront.cod_enabled')
            ? 'cod'
            : 'online';
        $preview = $pricing->calculate(
            $request->user()->customer_id,
            (int) $data['address_id'],
            $data['coupon_code'] ?? '',
            $method,
            false
        );

        return response()->json([
            'status' => 'success',
            'transactional' => false,
            'checkout_mode' => CheckoutAccess::mode(),
            'preview' => $preview,
        ]);
    }

    public function quote(Request $request, CheckoutService $service)
    {
        CheckoutAccess::assertEnabled();
        $data = $request->validate(['address_id' => 'required|integer|min:1', 'coupon_code' => 'nullable|string|max:100', 'payment_method' => 'required|in:cod,online']);
        $quote = $service->quote($request->user()->customer_id, $data['address_id'], $data['coupon_code'] ?? '', $data['payment_method']);
        app(\App\Services\Analytics\StorefrontEventTracker::class)->recordServerEvent(
            'begin_checkout',
            $request->user()->customer_id,
            $request->header('X-Vanthara-Session'),
            null,
            null,
            null,
            null,
            null,
            '/checkout'
        );

        return response()->json(['status' => 'success', 'quote' => $quote]);
    }

    public function place(Request $request, CheckoutService $service)
    {
        CheckoutAccess::assertEnabled();
        $request->merge(['idempotency_key' => $request->header('Idempotency-Key') ?? $request->input('idempotency_key')]);
        $data = $request->validate(['quote_id' => 'required|uuid', 'idempotency_key' => 'required|uuid']);

        $order = $service->place($request->user()->customer_id, $data['quote_id'], $data['idempotency_key']);
        $message = ($order['payment_method'] ?? null) === 'cod'
            ? 'Order placed successfully. Pay cash on delivery.'
            : 'Order recorded. Online payment is pending until capture is verified.';

        return response()->json([
            'status' => 'success',
            'message' => $message,
            'order' => $order,
        ], 201);
    }

    public function coupon(Request $request, CheckoutPricing $pricing)
    {
        $data = $request->validate(['coupon_code' => 'required|string|max:100']);
        $result = DB::transaction(function () use ($request, $data, $pricing) {
            app(CheckoutService::class)->lockCustomer($request->user()->customer_id);

            return $pricing->calculate($request->user()->customer_id, null, $data['coupon_code'], 'online', true);
        }, 5);

        return response()->json(['status' => 'success', 'message' => 'Coupon is valid. Delivery is quoted at checkout.', 'coupon_code' => $data['coupon_code'],
            'subtotal_minor' => $result['subtotal_minor'], 'discount_minor' => $result['discount_minor'], 'product_total_minor' => $result['subtotal_minor'] - $result['discount_minor']]);
    }

    public function history(Request $request)
    {
        $orders = Order::disableCache()->with([
            'items.product.primaryImage',
            'items.product.category',
            'items.product.subCategory',
            'items.returned.salesReturn',
            'items.returned.replacementVariant.colour',
            'items.returned.replacementVariant.size',
            'items.returned.reservation',
            'invoice',
        ])->where('customer_id', $request->user()->customer_id)->latest()->get();

        $hasCheckouts = $orders->isNotEmpty() && \Illuminate\Support\Facades\Schema::hasTable('storefront_checkouts');
        $checkouts = $hasCheckouts
            ? DB::table('storefront_checkouts')->whereIn('order_id', $orders->pluck('order_id')->all())->get()->keyBy('order_id')
            : collect();
        $orders->each(function ($order) use ($checkouts) {
            $order->setAttribute('_checkout_checked', true);
            $order->setAttribute('_prefetched_checkout', $checkouts->get($order->order_id));
        });
        app(\App\Services\Reviews\ProductReviewService::class)->attachReviewStateToOrders($orders);

        return response()->json(['status' => 'success', 'data' => OrderHistoryResource::collection($orders), 'product_image_path' => url('/storage').'/']);
    }

    public function detail(Request $request, int $order, CheckoutService $service)
    {
        return response()->json(['status' => 'success', 'order' => $service->order($request->user()->customer_id, $order)]);
    }

    public function cancel(Request $request, int $order, CheckoutService $service)
    {
        CheckoutAccess::assertEnabled();
        $service->release($request->user()->customer_id, $order);

        return response()->json(['status' => 'success', 'message' => 'Reservation cancelled. Any late captured payment will require refund reconciliation.']);
    }

    public function eligibility(Request $request, int $order, ReturnService $service)
    {
        return response()->json(['status' => 'success', 'eligibility' => $service->eligibility($request->user()->customer_id, $order)]);
    }

    public function tracking(Request $request, int $order)
    {
        $record = DB::table('orders')->where('order_id', $order)->where('customer_id', $request->user()->customer_id)->first();
        abort_unless($record, 404, 'Order not found.');

        return response()->json(['status' => 'success', 'tracking' => ['order_status' => $record->status, 'tracking_number' => $record->delivery_tracking_id,
            'carrier_integration' => null, 'tracking_url' => null,
            'events' => DB::table('order_status_logs')->where('order_id', $order)->orderBy('log_id')->get(['status', 'changed_at'])
                ->map(fn ($event) => ['status' => $event->status, 'changed_at' => \Carbon\Carbon::parse($event->changed_at)->toIso8601String()])]]);
    }
}
