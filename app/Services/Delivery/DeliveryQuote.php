<?php

namespace App\Services\Delivery;

use App\Models\DeliveryChargeRate;

final readonly class DeliveryQuote
{
    public function __construct(
        public int $chargeMinor,
        public int $distanceMeters,
        public string $method,
        public bool $isStraightLine,
        public string $provider,
        public int $rateId,
        public string $rateName,
        public int $minDistanceMeters,
        public int $maxDistanceMeters,
        public array $dispatchSnapshot,
        public array $addressCoordinates,
    ) {}

    public function toArray(): array
    {
        return [
            'charge_minor' => $this->chargeMinor,
            'distance_m' => $this->distanceMeters,
            'distance_km' => DeliveryChargeRate::formatKm($this->distanceMeters),
            'method' => $this->method,
            'is_straight_line' => $this->isStraightLine,
            'provider' => $this->provider,
            'rate_id' => $this->rateId,
            'rate_name' => $this->rateName,
            'min_distance_m' => $this->minDistanceMeters,
            'max_distance_m' => $this->maxDistanceMeters,
            'min_distance_km' => DeliveryChargeRate::formatKm($this->minDistanceMeters),
            'max_distance_km' => DeliveryChargeRate::formatKm($this->maxDistanceMeters),
            'dispatch' => $this->dispatchSnapshot,
            'address_coordinates' => $this->addressCoordinates,
        ];
    }
}
