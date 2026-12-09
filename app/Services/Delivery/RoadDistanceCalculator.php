<?php

namespace App\Services\Delivery;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

final class RoadDistanceCalculator implements DistanceCalculator
{
    public function __construct(
        private readonly HaversineDistanceCalculator $haversine,
    ) {}

    public function calculate(float $originLat, float $originLng, float $destLat, float $destLng, string $method = 'haversine'): DistanceResult
    {
        if ($method === 'haversine') {
            return $this->haversine->calculate($originLat, $originLng, $destLat, $destLng, 'haversine');
        }

        if ($method === 'osrm') {
            return $this->viaOsrm($originLat, $originLng, $destLat, $destLng);
        }

        if ($method === 'google_routes') {
            return $this->viaGoogleRoutes($originLat, $originLng, $destLat, $destLng);
        }

        throw ValidationException::withMessages([
            'delivery' => 'Unsupported distance calculation method configured.',
        ]);
    }

    private function viaOsrm(float $originLat, float $originLng, float $destLat, float $destLng): DistanceResult
    {
        $baseUrl = rtrim((string) config('delivery.osrm_url', ''), '/');
        if ($baseUrl === '') {
            throw ValidationException::withMessages([
                'delivery' => 'Road distance routing (OSRM) is not configured on the server.',
            ]);
        }

        $cacheKey = sprintf('delivery:route:osrm:%.6f,%.6f:%.6f,%.6f', $originLat, $originLng, $destLat, $destLng);
        $ttl = max(30, (int) config('delivery.route_cache_ttl_seconds', 900));
        $cached = Cache::get($cacheKey);
        if (is_int($cached) && $cached >= 0) {
            return new DistanceResult($cached, 'osrm', false, 'osrm');
        }

        $timeout = max(1, (int) config('delivery.provider_timeout_seconds', 5));
        try {
            $response = Http::timeout($timeout)
                ->acceptJson()
                ->get(sprintf('%s/route/v1/driving/%.6f,%.6f;%.6f,%.6f', $baseUrl, $originLng, $originLat, $destLng, $destLat), [
                    'overview' => 'false',
                    'alternatives' => 'false',
                ]);
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'delivery' => 'Road distance calculation is temporarily unavailable. Please try again shortly.',
            ]);
        }

        $distance = $response->successful() ? data_get($response->json(), 'routes.0.distance') : null;
        if (! is_numeric($distance) || (float) $distance < 0) {
            throw ValidationException::withMessages([
                'delivery' => 'Road distance could not be calculated for this delivery location.',
            ]);
        }

        $meters = (int) round((float) $distance);
        Cache::put($cacheKey, $meters, $ttl);

        return new DistanceResult($meters, 'osrm', false, 'osrm');
    }

    private function viaGoogleRoutes(float $originLat, float $originLng, float $destLat, float $destLng): DistanceResult
    {
        $apiKey = (string) config('delivery.google_routes_api_key', '');
        if ($apiKey === '') {
            throw ValidationException::withMessages([
                'delivery' => 'Google Routes API key is not configured on the server.',
            ]);
        }

        $cacheKey = sprintf('delivery:route:google_routes:%.6f,%.6f:%.6f,%.6f', $originLat, $originLng, $destLat, $destLng);
        $ttl = max(30, (int) config('delivery.route_cache_ttl_seconds', 900));
        $cached = Cache::get($cacheKey);
        if (is_int($cached) && $cached >= 0) {
            return new DistanceResult($cached, 'google_routes', false, 'google_routes');
        }

        $timeout = max(1, (int) config('delivery.provider_timeout_seconds', 5));
        try {
            $response = Http::timeout($timeout)
                ->withHeaders([
                    'X-Goog-Api-Key' => $apiKey,
                    'X-Goog-FieldMask' => 'routes.distanceMeters',
                ])
                ->post('https://routes.googleapis.com/directions/v2:computeRoutes', [
                    'origin' => ['location' => ['latLng' => ['latitude' => $originLat, 'longitude' => $originLng]]],
                    'destination' => ['location' => ['latLng' => ['latitude' => $destLat, 'longitude' => $destLng]]],
                    'travelMode' => 'DRIVE',
                ]);
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'delivery' => 'Road distance calculation is temporarily unavailable. Please try again shortly.',
            ]);
        }

        $distance = $response->successful() ? data_get($response->json(), 'routes.0.distanceMeters') : null;
        if (! is_numeric($distance) || (int) $distance < 0) {
            throw ValidationException::withMessages([
                'delivery' => 'Road distance could not be calculated for this delivery location.',
            ]);
        }

        $meters = (int) round((float) $distance);
        Cache::put($cacheKey, $meters, $ttl);

        return new DistanceResult($meters, 'google_routes', false, 'google_routes');
    }
}
