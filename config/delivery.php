<?php

return [
    'default_method' => env('DELIVERY_CALCULATION_METHOD', 'haversine'),
    'osrm_url' => env('DELIVERY_OSRM_URL', ''),
    'google_routes_api_key' => env('DELIVERY_GOOGLE_ROUTES_API_KEY', ''),
    'geocoder_url' => env('DELIVERY_GEOCODER_URL', ''),
    'provider_timeout_seconds' => (int) env('DELIVERY_PROVIDER_TIMEOUT_SECONDS', 5),
    'route_cache_ttl_seconds' => (int) env('DELIVERY_ROUTE_CACHE_TTL_SECONDS', 900),
    'max_rate_distance_km' => 10000,
    'max_charge_inr' => 1000000,
];
