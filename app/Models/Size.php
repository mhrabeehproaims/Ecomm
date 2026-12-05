<?php

namespace App\Models;

use GeneaLabs\LaravelModelCaching\Traits\Cachable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Size extends Model
{
    use Cachable;

    protected $primaryKey = "size_id";
    protected $fillable = ['size_name', 'status', 'size_group_id', 'code', 'display_order'];

    public function sizeGroup() { return $this->belongsTo(ClothingMaster::class, 'size_group_id'); }
    public function variants() { return $this->hasMany(ProductVariant::class, 'size_id', 'size_id'); }

    public function getStatusTextAttribute()
    {
        return $this->status === 0 ? 'Inactive' : 'Active';
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 1);
    }
     public function products()
    {
        return $this->hasMany(Product::class, 'size_id', 'size_id');
    }
}
