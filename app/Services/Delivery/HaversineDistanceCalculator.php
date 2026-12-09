<?php

namespace App\Services\Delivery;

final class HaversineDistanceCalculator implements DistanceCalculator
{
    private const EARTH_RADIUS_METERS = 6371000.0;

    public function calculate(float $originLat, float $originLng, float $destLat, float $destLng, string $method = 'haversine'): DistanceResult
    {
        $lat1 = deg2rad($originLat);
        $lng1 = deg2rad($originLng);
        $lat2 = deg2rad($destLat);
        $lng2 = deg2rad($destLng);

        $dLat = $lat2 - $lat1;
        $dLng = $lng2 - $lng1;

        $a = sin($dLat / 2) ** 2 + cos($lat1) * cos($lat2) * (sin($dLng / 2) ** 2);
        $c = 2 * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));
        $meters = (int) round(self::EARTH_RADIUS_METERS * $c);

        return new DistanceResult(
            distanceMeters: $meters,
            method: 'haversine',
            isStraightLine: true,
            provider: 'haversine',
        );
    }
}
