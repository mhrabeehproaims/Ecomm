<?php

namespace App\Services\Delivery;

interface DistanceCalculator
{
    public function calculate(float $originLat, float $originLng, float $destLat, float $destLng, string $method = 'haversine'): DistanceResult;
}
