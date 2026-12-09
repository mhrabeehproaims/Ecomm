<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliveryChargeRate extends Model
{
    protected $fillable = [
        'name',
        'min_distance_m',
        'max_distance_m',
        'charge_minor',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'min_distance_m' => 'integer',
            'max_distance_m' => 'integer',
            'charge_minor' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function matchesDistance(int $distanceMeters): bool
    {
        if (! $this->is_active || $distanceMeters < 0) {
            return false;
        }

        if ($this->min_distance_m === 0) {
            return $distanceMeters >= 0 && $distanceMeters <= $this->max_distance_m;
        }

        return $distanceMeters > $this->min_distance_m && $distanceMeters <= $this->max_distance_m;
    }

    public function getMinDistanceKmAttribute(): string
    {
        return self::formatKm($this->min_distance_m);
    }

    public function getMaxDistanceKmAttribute(): string
    {
        return self::formatKm($this->max_distance_m);
    }

    public function getChargeInrAttribute(): string
    {
        return number_format($this->charge_minor / 100, 2, '.', '');
    }

    public static function formatKm(int $meters): string
    {
        $km = intdiv($meters, 1000);
        $rem = $meters % 1000;
        if ($rem === 0) {
            return (string) $km;
        }

        return $km.'.'.rtrim(str_pad((string) $rem, 3, '0', STR_PAD_LEFT), '0');
    }
}
