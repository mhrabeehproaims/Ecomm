<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductVariant extends Model
{
    protected $primaryKey = 'variant_id';

    protected $guarded = ['variant_id', 'colour_key', 'size_key'];

    protected $casts = ['status' => 'boolean', 'stock' => 'integer', 'minimum_stock' => 'integer'];

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }

    public function colour()
    {
        return $this->belongsTo(Colour::class, 'colour_id');
    }

    public function size()
    {
        return $this->belongsTo(Size::class, 'size_id', 'size_id');
    }

    public function orderItems()
    {
        return $this->hasMany(OrderItem::class, 'variant_id', 'variant_id');
    }

    public function movements()
    {
        return $this->hasMany(StockManagement::class, 'variant_id', 'variant_id');
    }
}
