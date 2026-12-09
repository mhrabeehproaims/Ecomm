<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StorefrontAnalyticsSession extends Model
{
    protected $table = 'storefront_analytics_sessions';

    protected $primaryKey = 'session_id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'session_id',
        'customer_id',
        'started_at',
        'last_active_at',
        'entry_path',
        'last_path',
        'referrer_domain',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'device_category',
        'is_bot',
        'page_views_count',
        'events_count',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'last_active_at' => 'datetime',
        'is_bot' => 'boolean',
        'page_views_count' => 'integer',
        'events_count' => 'integer',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'customer_id');
    }
}
