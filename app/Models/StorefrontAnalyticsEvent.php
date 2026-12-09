<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StorefrontAnalyticsEvent extends Model
{
    protected $table = 'storefront_analytics_events';

    public $timestamps = false;

    protected $fillable = [
        'event_uuid',
        'dedupe_key',
        'session_id',
        'customer_id',
        'event_name',
        'page_path',
        'product_id',
        'variant_id',
        'order_id',
        'search_term',
        'results_count',
        'quantity',
        'referrer_domain',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'device_category',
        'metadata',
        'occurred_at',
        'created_at',
    ];

    protected $casts = [
        'metadata' => 'array',
        'occurred_at' => 'datetime',
        'created_at' => 'datetime',
        'results_count' => 'integer',
        'quantity' => 'integer',
    ];

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id', 'variant_id');
    }
}
