<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesReturnItems extends Model
{
    protected $primaryKey = 'return_item_id';

    protected $fillable = [
        'sales_return_id', 'product_id', 'order_item_id', 'variant_id', 'replacement_variant_id',
        'quantity', 'received_quantity', 'received_at', 'received_by', 'receipt_notes',
        'inspection_status', 'sellable_quantity', 'damaged_quantity', 'rejected_quantity',
        'restocked_quantity', 'inspected_at', 'inspected_by', 'inspection_notes',
        'restocked_at', 'restocked_by', 'price', 'subtotal',
        'approved_quantity', 'original_unit_minor', 'original_actual_minor', 'original_net_unit_minor',
        'replacement_unit_minor', 'replacement_actual_minor', 'price_difference_minor',
        'commercial_eligibility_status', 'original_variant_snapshot', 'replacement_variant_snapshot',
    ];

    protected $casts = [
        'received_at' => 'datetime',
        'inspected_at' => 'datetime',
        'restocked_at' => 'datetime',
        'original_variant_snapshot' => 'array',
        'replacement_variant_snapshot' => 'array',
    ];

    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id', 'order_item_id');
    }

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id', 'variant_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }

    public function salesReturn()
    {
        return $this->belongsTo(SalesReturn::class, 'sales_return_id', 'return_id');
    }

    public function receivedBy()
    {
        return $this->belongsTo(User::class, 'received_by', 'id');
    }

    public function inspectedBy()
    {
        return $this->belongsTo(User::class, 'inspected_by', 'id');
    }

    public function restockedBy()
    {
        return $this->belongsTo(User::class, 'restocked_by', 'id');
    }

    public function replacementVariant()
    {
        return $this->belongsTo(ProductVariant::class, 'replacement_variant_id', 'variant_id');
    }

    public function reservation()
    {
        return $this->hasOne(ReplacementReservation::class, 'sales_return_item_id', 'return_item_id');
    }
}
