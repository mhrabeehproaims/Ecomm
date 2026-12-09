<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Comment extends Model
{
    public const FIT_OPTIONS = ['runs_small', 'true_to_size', 'runs_large'];

    public const MODERATION_STATUSES = ['private', 'pending', 'published', 'rejected'];

    protected $primaryKey = 'comment_id';

    // Sensitive fields (verified_purchase, moderation_status, published_at, moderated_*, admin_reply,
    // unique_review_order_item_id) are intentionally excluded from mass assignment.
    protected $fillable = [
        'customer_id',
        'order_item_id',
        'parent_id',
        'comment',
        'rating',
        'title',
        'fit_feedback',
    ];

    protected $casts = [
        'product_id' => 'integer',
        'variant_id' => 'integer',
        'rating' => 'integer',
        'is_review' => 'boolean',
        'verified_purchase' => 'boolean',
        'published_at' => 'datetime',
        'moderated_at' => 'datetime',
        'admin_replied_at' => 'datetime',
        'moderation_history' => 'array',
    ];

    public function parent()
    {
        return $this->belongsTo(Comment::class, 'parent_id', 'comment_id');
    }

    public function replies()
    {
        return $this->hasMany(Comment::class, 'parent_id', 'comment_id')
            ->with('replies.customer:customer_id,first_name,last_name,profile_pic');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'customer_id');
    }

    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id', 'order_item_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id', 'product_id');
    }

    public function variant()
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id', 'variant_id');
    }

    public function moderator()
    {
        return $this->belongsTo(User::class, 'moderated_by', 'id');
    }

    public function adminReplier()
    {
        return $this->belongsTo(User::class, 'admin_replied_by', 'id');
    }

    public function scopePublishedReviews($query)
    {
        return $query
            ->where('is_review', true)
            ->whereNull('parent_id')
            ->where('moderation_status', 'published');
    }

    public function publicAuthorName(): string
    {
        $first = trim((string) ($this->customer?->first_name ?? ''));
        $last = trim((string) ($this->customer?->last_name ?? ''));
        if ($first === '' && $last === '') {
            return 'Verified Shopper';
        }
        if ($last === '') {
            return $first;
        }

        return trim($first.' '.mb_strtoupper(mb_substr($last, 0, 1)).'.');
    }
}
