<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReplacementReservation extends Model
{
    protected $table = 'storefront_replacement_reservations';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id', 'sales_return_id', 'sales_return_item_id', 'customer_id', 'order_id',
        'product_id', 'original_variant_id', 'replacement_variant_id', 'quantity',
        'state', 'request_key', 'fingerprint', 'reserved_by', 'reserved_at',
        'expires_at', 'next_expiry_attempt_at', 'committed_at', 'released_at', 'released_by', 'release_reason',
        'reissued_order_id',
    ];

    protected $casts = [
        'reserved_at' => 'datetime',
        'expires_at' => 'datetime',
        'next_expiry_attempt_at' => 'datetime',
        'committed_at' => 'datetime',
        'released_at' => 'datetime',
    ];

    public function salesReturn()
    {
        return $this->belongsTo(SalesReturn::class, 'sales_return_id', 'return_id');
    }

    public function returnItem()
    {
        return $this->belongsTo(SalesReturnItems::class, 'sales_return_item_id', 'return_item_id');
    }

    public function replacementVariant()
    {
        return $this->belongsTo(ProductVariant::class, 'replacement_variant_id', 'variant_id');
    }

    public function reservedBy()
    {
        return $this->belongsTo(User::class, 'reserved_by', 'id');
    }

    public function releasedBy()
    {
        return $this->belongsTo(User::class, 'released_by', 'id');
    }
}
