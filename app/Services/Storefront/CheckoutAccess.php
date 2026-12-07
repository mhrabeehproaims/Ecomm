<?php

namespace App\Services\Storefront;

final class CheckoutAccess
{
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

    public static function enabled(): bool
    {
        return self::safeTestDatabase() && config('storefront.test_checkout') === true;
    }

    public static function cleanupEnabled(): bool
    {
        if (! self::safeTestDatabase()) {
            return false;
        }
        if (config('storefront.test_checkout') === true) {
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
        abort_unless(str_starts_with(config('storefront.razorpay_key', ''), 'rzp_test_') && strlen(config('storefront.razorpay_secret', '')) >= 8,
            503, 'Razorpay test credentials are not configured. No payment was initiated.');
    }
}
