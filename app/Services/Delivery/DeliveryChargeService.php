<?php

namespace App\Services\Delivery;

use App\Models\DeliveryChargeRate;
use App\Models\DeliverySetting;
use App\Services\Storefront\CatalogInvalidation;
use App\Services\Storefront\Money;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class DeliveryChargeService
{
    public const SETTINGS_CACHE_KEY = 'delivery:settings:active';

    public function __construct(
        private readonly DistanceCalculator $calculator,
        private readonly CatalogInvalidation $invalidation,
    ) {}

    public function isDistanceDeliveryEnabled(): bool
    {
        if (! Schema::hasTable('delivery_settings')) {
            return false;
        }

        return (bool) ($this->currentSettings()?->is_enabled ?? false);
    }

    public function currentSettings(): ?DeliverySetting
    {
        if (! Schema::hasTable('delivery_settings')) {
            return null;
        }

        return DeliverySetting::query()->orderBy('id')->first();
    }

    public function getOrCreateSettings(): DeliverySetting
    {
        $existing = $this->currentSettings();
        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () {
            $existing = DeliverySetting::query()->orderBy('id')->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }

            try {
                return DeliverySetting::create([
                    'is_enabled' => false,
                    'calculation_method' => config('delivery.default_method', 'haversine'),
                ]);
            } catch (QueryException) {
                return DeliverySetting::query()->orderBy('id')->firstOrFail();
            }
        }, 5);
    }

    public function updateSettings(array $data): DeliverySetting
    {
        $this->getOrCreateSettings();

        $setting = DB::transaction(function () use ($data) {
            $setting = DeliverySetting::query()->orderBy('id')->lockForUpdate()->firstOrFail();
            $enabled = (bool) ($data['is_enabled'] ?? false);
            $lat = array_key_exists('dispatch_latitude', $data) && $data['dispatch_latitude'] !== null && $data['dispatch_latitude'] !== ''
                ? round((float) $data['dispatch_latitude'], 7)
                : null;
            $lng = array_key_exists('dispatch_longitude', $data) && $data['dispatch_longitude'] !== null && $data['dispatch_longitude'] !== ''
                ? round((float) $data['dispatch_longitude'], 7)
                : null;

            if ($enabled && ($lat === null || $lng === null)) {
                throw ValidationException::withMessages([
                    'dispatch_latitude' => 'Dispatch latitude and longitude are required when distance-based delivery calculation is enabled.',
                ]);
            }

            $setting->update([
                'is_enabled' => $enabled,
                'calculation_method' => $data['calculation_method'] ?? 'haversine',
                'dispatch_name' => trim((string) ($data['dispatch_name'] ?? '')) ?: null,
                'dispatch_address' => trim((string) ($data['dispatch_address'] ?? '')) ?: null,
                'dispatch_latitude' => $lat,
                'dispatch_longitude' => $lng,
            ]);

            return $setting->fresh();
        }, 5);

        $this->invalidateCache();

        return $setting;
    }

    public function createRate(array $data): DeliveryChargeRate
    {
        $this->getOrCreateSettings();

        $rate = DB::transaction(function () use ($data) {
            DeliverySetting::query()->orderBy('id')->lockForUpdate()->first();

            $minMeters = self::kmToMeters((string) $data['min_distance_km']);
            $maxMeters = self::kmToMeters((string) $data['max_distance_km']);
            $chargeMinor = Money::minor($data['charge_inr']);
            $active = (bool) ($data['is_active'] ?? true);

            $this->assertValidRange($minMeters, $maxMeters, $chargeMinor);
            if ($active) {
                $this->assertNoActiveOverlap($minMeters, $maxMeters, null);
            }

            return DeliveryChargeRate::create([
                'name' => trim((string) $data['name']),
                'min_distance_m' => $minMeters,
                'max_distance_m' => $maxMeters,
                'charge_minor' => $chargeMinor,
                'is_active' => $active,
            ]);
        }, 5);

        $this->invalidateCache();

        return $rate;
    }

    public function updateRate(DeliveryChargeRate $rate, array $data): DeliveryChargeRate
    {
        $this->getOrCreateSettings();

        $updated = DB::transaction(function () use ($rate, $data) {
            DeliverySetting::query()->orderBy('id')->lockForUpdate()->first();
            $locked = DeliveryChargeRate::query()->whereKey($rate->id)->lockForUpdate()->firstOrFail();

            $minMeters = self::kmToMeters((string) $data['min_distance_km']);
            $maxMeters = self::kmToMeters((string) $data['max_distance_km']);
            $chargeMinor = Money::minor($data['charge_inr']);
            $active = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : $locked->is_active;

            $this->assertValidRange($minMeters, $maxMeters, $chargeMinor);
            if ($active) {
                $this->assertNoActiveOverlap($minMeters, $maxMeters, $locked->id);
            }

            $locked->update([
                'name' => trim((string) $data['name']),
                'min_distance_m' => $minMeters,
                'max_distance_m' => $maxMeters,
                'charge_minor' => $chargeMinor,
                'is_active' => $active,
            ]);

            return $locked->fresh();
        }, 5);

        $this->invalidateCache();

        return $updated;
    }

    public function toggleRateStatus(DeliveryChargeRate $rate): DeliveryChargeRate
    {
        $this->getOrCreateSettings();

        $updated = DB::transaction(function () use ($rate) {
            DeliverySetting::query()->orderBy('id')->lockForUpdate()->first();
            $locked = DeliveryChargeRate::query()->whereKey($rate->id)->lockForUpdate()->firstOrFail();
            $targetStatus = ! $locked->is_active;

            if ($targetStatus) {
                $this->assertNoActiveOverlap($locked->min_distance_m, $locked->max_distance_m, $locked->id);
            }

            $locked->update(['is_active' => $targetStatus]);

            return $locked->fresh();
        }, 5);

        $this->invalidateCache();

        return $updated;
    }

    public function deleteRate(DeliveryChargeRate $rate): void
    {
        $this->getOrCreateSettings();

        DB::transaction(function () use ($rate) {
            DeliverySetting::query()->orderBy('id')->lockForUpdate()->first();
            $locked = DeliveryChargeRate::query()->whereKey($rate->id)->lockForUpdate()->firstOrFail();
            $locked->delete();
        }, 5);

        $this->invalidateCache();
    }

    public function quoteForAddress(object $address, bool $lock = false): DeliveryQuote
    {
        $settingQuery = DeliverySetting::query()->orderBy('id');
        $setting = ($lock ? $settingQuery->lockForUpdate() : $settingQuery)->first();

        if (! $setting || ! $setting->is_enabled) {
            throw ValidationException::withMessages([
                'delivery' => 'Distance-based delivery calculation is currently disabled.',
            ]);
        }

        if (! $setting->hasDispatchCoordinates()) {
            throw ValidationException::withMessages([
                'delivery' => 'Store dispatch coordinates have not been configured.',
            ]);
        }

        $lat = isset($address->latitude) && $address->latitude !== null ? (float) $address->latitude : null;
        $lng = isset($address->longitude) && $address->longitude !== null ? (float) $address->longitude : null;
        if ($lat === null || $lng === null || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            throw ValidationException::withMessages([
                'address_id' => 'Please confirm valid map coordinates for your selected delivery address before checkout.',
            ]);
        }

        $distance = $this->calculator->calculate(
            (float) $setting->dispatch_latitude,
            (float) $setting->dispatch_longitude,
            $lat,
            $lng,
            $setting->calculation_method ?: 'haversine'
        );

        $ratesQuery = DeliveryChargeRate::query()
            ->where('is_active', true)
            ->orderBy('min_distance_m')
            ->orderBy('max_distance_m');
        $rates = ($lock ? $ratesQuery->lockForUpdate() : $ratesQuery)->get();

        $matched = $rates->first(fn (DeliveryChargeRate $rate) => $rate->matchesDistance($distance->distanceMeters));
        if (! $matched) {
            $km = DeliveryChargeRate::formatKm($distance->distanceMeters);
            throw ValidationException::withMessages([
                'address_id' => "Delivery is unavailable for this address ({$km} km from dispatch, outside configured delivery coverage).",
            ]);
        }

        return new DeliveryQuote(
            chargeMinor: $matched->charge_minor,
            distanceMeters: $distance->distanceMeters,
            method: $distance->method,
            isStraightLine: $distance->isStraightLine,
            provider: $distance->provider,
            rateId: $matched->id,
            rateName: $matched->name,
            minDistanceMeters: $matched->min_distance_m,
            maxDistanceMeters: $matched->max_distance_m,
            dispatchSnapshot: [
                'name' => $setting->dispatch_name,
                'address' => $setting->dispatch_address,
                'latitude' => $setting->dispatch_latitude,
                'longitude' => $setting->dispatch_longitude,
            ],
            addressCoordinates: [
                'latitude' => $lat,
                'longitude' => $lng,
                'location_source' => $address->location_source ?? null,
            ],
        );
    }

    /**
     * @return list<array{from_km: string, to_km: string}>
     */
    public function coverageGaps(?Collection $activeRates = null): array
    {
        $rates = ($activeRates ?? DeliveryChargeRate::query()->where('is_active', true)->orderBy('min_distance_m')->get())
            ->sortBy('min_distance_m')
            ->values();

        if ($rates->isEmpty()) {
            return [];
        }

        $gaps = [];
        $cursor = 0;
        foreach ($rates as $rate) {
            if ($rate->min_distance_m > $cursor) {
                $gaps[] = [
                    'from_km' => DeliveryChargeRate::formatKm($cursor),
                    'to_km' => DeliveryChargeRate::formatKm($rate->min_distance_m),
                ];
            }
            $cursor = max($cursor, $rate->max_distance_m);
        }

        return $gaps;
    }

    public static function kmToMeters(string|int|float $value): int
    {
        $raw = trim((string) $value);
        if (! preg_match('/^\d+(?:\.\d{1,3})?$/D', $raw)) {
            throw ValidationException::withMessages([
                'min_distance_km' => 'Distances must be non-negative numbers with at most 3 decimal places (1 metre precision).',
            ]);
        }

        [$whole, $frac] = array_pad(explode('.', $raw, 2), 2, '');
        $fracPadded = str_pad($frac, 3, '0');

        return ((int) $whole * 1000) + (int) $fracPadded;
    }

    private function assertValidRange(int $minMeters, int $maxMeters, int $chargeMinor): void
    {
        $maxAllowedMeters = (int) config('delivery.max_rate_distance_km', 10000) * 1000;
        if ($minMeters < 0) {
            throw ValidationException::withMessages(['min_distance_km' => 'Minimum distance cannot be negative.']);
        }
        if ($maxMeters <= $minMeters) {
            throw ValidationException::withMessages(['max_distance_km' => 'Maximum distance must be strictly greater than minimum distance.']);
        }
        if ($maxMeters > $maxAllowedMeters) {
            throw ValidationException::withMessages(['max_distance_km' => 'Maximum distance exceeds supported configuration limits.']);
        }
        if ($chargeMinor < 0) {
            throw ValidationException::withMessages(['charge_inr' => 'Delivery charge cannot be negative.']);
        }
    }

    private function assertNoActiveOverlap(int $minMeters, int $maxMeters, ?int $ignoreId): void
    {
        $active = DeliveryChargeRate::query()
            ->where('is_active', true)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->lockForUpdate()
            ->get();

        foreach ($active as $existing) {
            $bothStartAtZero = $minMeters === 0 && $existing->min_distance_m === 0;
            $intervalsOverlap = $minMeters < $existing->max_distance_m && $existing->min_distance_m < $maxMeters;
            if ($bothStartAtZero || $intervalsOverlap) {
                throw ValidationException::withMessages([
                    'min_distance_km' => sprintf(
                        'Range overlaps with active rule "%s" (%s – %s km).',
                        $existing->name,
                        $existing->min_distance_km,
                        $existing->max_distance_km
                    ),
                ]);
            }
        }
    }

    private function invalidateCache(): void
    {
        Cache::forget(self::SETTINGS_CACHE_KEY);
        $this->invalidation->changed();
    }
}
