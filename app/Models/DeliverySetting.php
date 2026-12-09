<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DeliverySetting extends Model
{
    protected $fillable = [
        'is_enabled',
        'calculation_method',
        'dispatch_name',
        'dispatch_address',
        'dispatch_latitude',
        'dispatch_longitude',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'dispatch_latitude' => 'float',
            'dispatch_longitude' => 'float',
        ];
    }

    public function hasDispatchCoordinates(): bool
    {
        return $this->dispatch_latitude !== null
            && $this->dispatch_longitude !== null
            && $this->dispatch_latitude >= -90
            && $this->dispatch_latitude <= 90
            && $this->dispatch_longitude >= -180
            && $this->dispatch_longitude <= 180;
    }
}
