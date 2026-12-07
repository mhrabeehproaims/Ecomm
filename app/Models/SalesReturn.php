<?php

namespace App\Models;

use GeneaLabs\LaravelModelCaching\Traits\Cachable;
use Illuminate\Database\Eloquent\Model;

class SalesReturn extends Model
{
    use Cachable;
    protected $primaryKey = 'return_id';

    protected $fillable = [
        'reissued_order_id', 'order_id', 'customer_id', 'status', 'return_date',
        'total_amount', 'notes', 'return_reason', 'product_condition', 'reject_reason',
        'return_type', 'is_variant_exchange', 'exchange_status', 'resolution_status', 'approved_at', 'approved_by',
        'received_at', 'received_by', 'inspected_at', 'inspected_by', 'inspection_status',
        'rejected_at', 'rejected_by', 'cancelled_at', 'cancelled_by', 'cancel_reason',
    ];

    protected $casts = [
        'return_date' => 'datetime',
        'is_variant_exchange' => 'boolean',
        'approved_at' => 'datetime',
        'received_at' => 'datetime',
        'inspected_at' => 'datetime',
        'rejected_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function items()
    {
        return $this->hasMany(SalesReturnItems::class, 'sales_return_id', 'return_id');
    }

    public function events()
    {
        return $this->hasMany(SalesReturnEvent::class, 'sales_return_id', 'return_id')->orderBy('id');
    }

    public function order()
    {
        return $this->belongsTo(Order::class, 'order_id', 'order_id');
    }

    public function reforder()
    {
        return $this->belongsTo(Order::class, 'reissued_order_id', 'order_id');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'customer_id');
    }

    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by', 'id');
    }

    public function receivedBy()
    {
        return $this->belongsTo(User::class, 'received_by', 'id');
    }

    public function inspectedBy()
    {
        return $this->belongsTo(User::class, 'inspected_by', 'id');
    }

    public function reservations()
    {
        return $this->hasMany(ReplacementReservation::class, 'sales_return_id', 'return_id')->orderBy('created_at');
    }

    public function rejectedBy()
    {
        return $this->belongsTo(User::class, 'rejected_by', 'id');
    }

    public function cancelledBy()
    {
        return $this->belongsTo(User::class, 'cancelled_by', 'id');
    }
}
