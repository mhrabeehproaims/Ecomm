<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesReturnEvent extends Model
{
    protected $fillable = [
        'sales_return_id',
        'sales_return_item_id',
        'action',
        'request_key',
        'fingerprint',
        'actor_id',
        'summary',
        'details',
    ];

    protected $casts = [
        'details' => 'array',
    ];

    public function salesReturn()
    {
        return $this->belongsTo(SalesReturn::class, 'sales_return_id', 'return_id');
    }

    public function item()
    {
        return $this->belongsTo(SalesReturnItems::class, 'sales_return_item_id', 'return_item_id');
    }

    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id', 'id');
    }
}
