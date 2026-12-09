<?php

return [
    // Checkout operating mode: 'disabled' (default), 'sandbox' (isolated test DB only), 'local_cod' (explicitly authorized local COD), or 'live' (explicitly authorized).
    'checkout_enabled' => (bool) env('STOREFRONT_CHECKOUT_ENABLED', false),
    'checkout_mode' => env('STOREFRONT_CHECKOUT_MODE', (bool) env('STOREFRONT_TEST_CHECKOUT', false) ? 'sandbox' : 'disabled'),
    'live_checkout_authorized' => (bool) env('STOREFRONT_LIVE_CHECKOUT_AUTHORIZED', false),
    'test_checkout' => (bool) env('STOREFRONT_TEST_CHECKOUT', false),
    'cod_enabled' => (bool) env('STOREFRONT_COD_ENABLED', (bool) env('STOREFRONT_TEST_COD', false)),
    'razorpay_enabled' => (bool) env('STOREFRONT_RAZORPAY_ENABLED', true),
    'delivery_policy' => env('STOREFRONT_DELIVERY_POLICY', 'manual_collection'),
    'variant_exchange_enabled' => (bool) env('STOREFRONT_TEST_VARIANT_EXCHANGE', false),
    'quote_minutes' => 10,
    'reservation_minutes' => 15,
    'exchange_reservation_minutes' => (int) env('STOREFRONT_EXCHANGE_RESERVATION_MINUTES', 15),
    'origin_state' => 'kerala (KL)',
    // Explicit state => tax-inclusive shipping charge in paise; no default free shipping.
    'shipping_minor' => json_decode(env('STOREFRONT_TEST_SHIPPING_MINOR', '{}'), true) ?: [],
    'shipping_tax_basis_points' => env('STOREFRONT_TEST_SHIPPING_TAX_BPS'),
    'postal_codes' => array_values(array_filter(explode(',', env('STOREFRONT_TEST_POSTAL_CODES', '')))),
    'razorpay_key' => env('STOREFRONT_RAZORPAY_TEST_KEY', ''),
    'razorpay_secret' => env('STOREFRONT_RAZORPAY_TEST_SECRET', ''),
    'webhook_secret' => env('STOREFRONT_RAZORPAY_WEBHOOK_SECRET', ''),
    'previous_webhook_secrets' => json_decode(env('STOREFRONT_RAZORPAY_PREVIOUS_WEBHOOK_SECRETS', '[]'), true) ?: [],
    'analytics_retention_days' => (int) env('STOREFRONT_ANALYTICS_RETENTION_DAYS', 90),
    'analytics_live_window_minutes' => (int) env('STOREFRONT_ANALYTICS_LIVE_WINDOW_MINUTES', 5),
    'ga4_measurement_id' => env('NEXT_PUBLIC_GA4_MEASUREMENT_ID', ''),
];
