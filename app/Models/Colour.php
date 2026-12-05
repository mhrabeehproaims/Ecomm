<?php

namespace App\Models;

class Colour extends ClothingMaster
{
    protected $table = 'clothing_masters';

    protected static function booted(): void
    {
        static::addGlobalScope('colour', fn ($q) => $q->where('kind', 'colours'));
        static::creating(fn ($model) => $model->kind = 'colours');
    }
}
