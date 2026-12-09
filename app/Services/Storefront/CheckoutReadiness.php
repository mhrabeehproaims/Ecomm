<?php

namespace App\Services\Storefront;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class CheckoutReadiness
{
    /**
     * Evaluate non-mutating production readiness checks for controlled live checkout.
     *
     * @return array{ready_for_live: bool, checks: array<string, bool>, blockers: list<string>}
     */
    public static function report(): array
    {
        $blockers = [];

        $appKeyOk = strlen((string) config('app.key', '')) >= 16;
        if (! $appKeyOk) {
            $blockers[] = 'APP_KEY is not configured.';
        }

        $taxOk = false;
        try {
            if (Schema::hasTable('tax_schedules') && Schema::hasTable('products')) {
                $activeTaxes = DB::table('tax_schedules')->where('status', 1)->count();
                $missingProductTax = DB::table('products')->where('status', 1)->whereNull('tax_schedule_id')->exists();
                $taxOk = $activeTaxes > 0 && ! $missingProductTax;
            }
        } catch (\Throwable) {
            $taxOk = false;
        }
        if (! $taxOk) {
            $blockers[] = 'Active GST tax_schedules must be configured and assigned to all active products.';
        }

        $manualDelivery = CheckoutAccess::isManualDelivery();

        $shippingTaxBps = config('storefront.shipping_tax_basis_points');
        $shippingTaxOk = $manualDelivery || ($shippingTaxBps !== null
            && filter_var($shippingTaxBps, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 10000]]) !== false);
        if (! $shippingTaxOk) {
            $blockers[] = 'STOREFRONT_TEST_SHIPPING_TAX_BPS (delivery GST basis points) must be configured.';
        }

        $deliveryOk = $manualDelivery;
        if (! $deliveryOk) {
            try {
                if (Schema::hasTable('delivery_settings') && Schema::hasTable('delivery_charge_rates')) {
                    $setting = DB::table('delivery_settings')->orderBy('id')->first();
                    if ($setting && (bool) $setting->is_enabled) {
                        $hasDispatch = $setting->dispatch_latitude !== null && $setting->dispatch_longitude !== null;
                        $hasRates = DB::table('delivery_charge_rates')->where('is_active', 1)->exists();
                        $deliveryOk = $hasDispatch && $hasRates;
                    }
                }
            } catch (\Throwable) {
                $deliveryOk = false;
            }
            if (! $deliveryOk) {
                $rates = config('storefront.shipping_minor', []);
                $deliveryOk = is_array($rates) && count($rates) > 0;
            }
        }
        if (! $deliveryOk) {
            $blockers[] = 'Delivery dispatch location and active distance rates (or explicit state rates) must be configured.';
        }

        $key = (string) config('storefront.razorpay_key', '');
        $secret = (string) config('storefront.razorpay_secret', '');
        $webhookSecret = (string) config('storefront.webhook_secret', '');
        $validKeyPrefix = app()->environment('production')
            ? str_starts_with($key, 'rzp_live_')
            : (str_starts_with($key, 'rzp_live_') || str_starts_with($key, 'rzp_test_'));
        $razorpayOk = $validKeyPrefix && strlen($secret) >= 8 && strlen($webhookSecret) >= 8;
        if (! $razorpayOk) {
            $blockers[] = 'Razorpay key, secret, and webhook secret must be configured (rzp_live_ required in production).';
        }

        return [
            'ready_for_live' => $blockers === [],
            'checks' => [
                'app_key' => $appKeyOk,
                'tax_schedules' => $taxOk,
                'shipping_tax' => $shippingTaxOk,
                'delivery_configured' => $deliveryOk,
                'razorpay_configured' => $razorpayOk,
                'cod_enabled' => (bool) config('storefront.cod_enabled', false),
                'variant_exchange_enabled' => (bool) config('storefront.variant_exchange_enabled', false),
            ],
            'blockers' => $blockers,
        ];
    }

    public static function passesForLive(): bool
    {
        return self::report()['ready_for_live'];
    }
}
