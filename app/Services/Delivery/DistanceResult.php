<?php

namespace App\Services\Delivery;

final readonly class DistanceResult
{
    public function __construct(
        public int $distanceMeters,
        public string $method,
        public bool $isStraightLine,
        public string $provider,
    ) {}
}
