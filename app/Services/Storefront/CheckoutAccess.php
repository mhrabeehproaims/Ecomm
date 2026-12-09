<?php

namespace App\Services\Storefront;

final class CheckoutAccess
{
    public const MODE_DISABLED = 'disabled';

    public const MODE_SANDBOX = 'sandbox';

    public const MODE_LOCAL_COD = 'local_cod';

    public const MODE_LIVE = 'live';

    public const DELIVERY_MANUAL = 'manual_collection';

    public const DELIVERY_AUTOMATIC = 'automatic';

    public static function safeTestDatabase(): bool
    {
        if (! app()->environment(['local', 'testing'])) {
            return false;
        }
        $driver = config('database.default');
        if ($driver === 'sqlite') {
            $database = config('database.connections.sqlite.database');
            if ($database === ':memory:') {
                return app()->environment('testing');
            }
            $root = realpath(storage_path('framework/testing'));
            $path = realpath($database ?? '');

            return $root && $path && str_starts_with(strtolower($path), strtolower($root.DIRECTORY_SEPARATOR));
        }

        return $driver === 'mysql' && in_array(config('database.connections.mysql.host'), ['127.0.0.1', 'localhost'], true)
            && (int) config('database.connections.mysql.port') === 3339
            && preg_match('/^vanthara_checkout_test(?:_\d{14})?$/D', config('database.connections.mysql.database', '')) === 1;
    }

    public static function mode(): string
    {
        $storefront = config('storefront');
        if (! is_array($storefront)) {
            return self::MODE_DISABLED;
        }

        $configured = (string) ($storefront['checkout_mode'] ?? self::MODE_DISABLED);
        $testFlag = $storefront['test_checkout'] ?? false;

        // Explicit live mode requires explicit secondary authorization and passing readiness checks.
        if ($configured === self::MODE_LIVE) {
            if (($storefront['live_checkout_authorized'] ?? false) !== true) {
                return self::MODE_DISABLED;
            }

            return CheckoutReadiness::passesForLive() ? self::MODE_LIVE : self::MODE_DISABLED;
        }

        // Preserve existing test overrides where test_checkout === false disables sandbox.
        if ($configured === self::MODE_SANDBOX || $testFlag === true) {
            if ($testFlag === false && $configured !== self::MODE_SANDBOX) {
                return self::MODE_DISABLED;
            }
            if ($configured === self::MODE_SANDBOX && $testFlag === false && env('STOREFRONT_CHECKOUT_MODE') !== self::MODE_SANDBOX) {
                return self::MODE_DISABLED;
            }

            return self::safeTestDatabase() ? self::MODE_SANDBOX : self::MODE_DISABLED;
        }

        // Explicitly authorized local COD-only checkout (never permitted in production).
        if (app()->environment(['local', 'testing'])
            && ($storefront['checkout_enabled'] ?? false) === true
            && ($storefront['cod_enabled'] ?? false) === true) {
            return self::MODE_LOCAL_COD;
        }

        return self::MODE_DISABLED;
    }

    public static function enabled(): bool
    {
        return in_array(self::mode(), [self::MODE_SANDBOX, self::MODE_LOCAL_COD, self::MODE_LIVE], true);
    }

    public static function isSandbox(): bool
    {
        return self::mode() === self::MODE_SANDBOX;
    }

    public static function isLocalCod(): bool
    {
        return self::mode() === self::MODE_LOCAL_COD;
    }

    public static function isLive(): bool
    {
        return self::mode() === self::MODE_LIVE;
    }

    public static function codEnabled(): bool
    {
        return self::enabled() && (bool) config('storefront.cod_enabled', false);
    }

    public static function razorpayEnabled(): bool
    {
        if (! self::enabled() || self::isLocalCod()) {
            return false;
        }

        return (bool) config('storefront.razorpay_enabled', true);
    }

    /**
     * @return list<'cod'|'online'>
     */
    public static function availablePaymentMethods(): array
    {
        $methods = [];
        if (self::codEnabled()) {
            $methods[] = 'cod';
        }
        if (self::razorpayEnabled()) {
            $methods[] = 'online';
        }

        return $methods;
    }

    public static function assertRazorpayCheckoutEnabled(): void
    {
        self::assertEnabled();
        abort_unless(self::razorpayEnabled(), 503, 'Online Razorpay payments are temporarily disabled.');
    }

    public static function deliveryPolicy(): string
    {
        return config('storefront.delivery_policy', self::DELIVERY_MANUAL) === self::DELIVERY_AUTOMATIC
            ? self::DELIVERY_AUTOMATIC
            : self::DELIVERY_MANUAL;
    }

    public static function isManualDelivery(): bool
    {
        return self::deliveryPolicy() === self::DELIVERY_MANUAL;
    }

    public static function cleanupEnabled(): bool
    {
        if (self::isLive() || self::isLocalCod()) {
            return true;
        }

        if (! self::safeTestDatabase()) {
            return false;
        }
        if (self::isSandbox()) {
            return true;
        }

        try {
            $db = \Illuminate\Support\Facades\DB::class;
            $schema = \Illuminate\Support\Facades\Schema::class;

            return ($schema::hasTable('storefront_checkouts') && $db::table('storefront_checkouts')->where('state', 'reserved')->exists())
                || ($schema::hasTable('storefront_replacement_reservations') && $db::table('storefront_replacement_reservations')->where('state', 'reserved')->exists())
                || ($schema::hasTable('storefront_outbox') && $db::table('storefront_outbox')->whereIn('state', ['pending', 'processing'])->exists())
                || ($schema::hasTable('storefront_webhook_events') && $db::table('storefront_webhook_events')->whereNull('processed_at')->exists())
                || ($schema::hasTable('storefront_refunds') && $db::table('storefront_refunds')->whereNotIn('state', ['processed'])->exists());
        } catch (\Throwable) {
            return false;
        }
    }

    public static function assertEnabled(): void
    {
        abort_unless(self::enabled(), 503, 'Checkout and payments are disabled. Production activation has not been approved.');
    }

    public static function assertCleanupEnabled(): void
    {
        abort_unless(self::cleanupEnabled(), 503, 'Cleanup is unavailable outside permitted databases or without active obligations.');
    }

    public static function assertGateway(): void
    {
        self::assertEnabled();
        $key = (string) config('storefront.razorpay_key', '');
        $secret = (string) config('storefront.razorpay_secret', '');

        if (self::isLive()) {
            $validKey = app()->environment('production')
                ? str_starts_with($key, 'rzp_live_')
                : (str_starts_with($key, 'rzp_live_') || str_starts_with($key, 'rzp_test_'));
            abort_unless(
                $validKey && strlen($secret) >= 8,
                503,
                'Razorpay live credentials are not configured. No payment was initiated.'
            );

            return;
        }

        abort_unless(
            str_starts_with($key, 'rzp_test_') && strlen($secret) >= 8,
            503,
            'Razorpay test credentials are not configured. No payment was initiated.'
        );
    }
}
