<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OfferZone extends Model
{
    protected $fillable = [
        'offer_type',
        'title',
        'description',
        'discount_from',
        'discount_type',
        'discount_value',

        'category_ids',
        'subcategory_ids',
        'brand_ids',

        'applicable_product_ids',
        'product_details',

        'buy_qty',
        'get_qty',
        'free_shipping',
        'start_date',
        'end_date',
        'status',
    ];

    protected $casts = [
        'category_ids' => 'array',
        'subcategory_ids' => 'array',
        'brand_ids' => 'array',
        'applicable_product_ids' => 'array',
        'product_details' => 'array',
        'start_date' => 'datetime',
        'end_date' => 'datetime',
    ];

    public static function preloadForProducts(iterable $products): void
    {
        $items = collect($products)->filter(fn ($p) => $p instanceof Product)->values();
        if ($items->isEmpty()) {
            return;
        }
        $now = now();
        $activeOffers = self::where('status', 1)
            ->where('start_date', '<=', $now)
            ->where('end_date', '>=', $now)
            ->get();

        foreach ($items as $product) {
            $id = (string) $product->product_id;
            $match = $activeOffers->first(function (self $offer) use ($id) {
                $ids = array_map('strval', (array) ($offer->applicable_product_ids ?? []));

                return in_array($id, $ids, true);
            });
            $product->setResolvedOffer($match);
        }
    }

    public function isActive(): bool
    {
        $now = now();
        if ($this->status != 1) {
            return false;
        }
        if ($this->start_date && $now->lt($this->start_date)) {
            return false;
        }
        if ($this->end_date && $now->gt($this->end_date)) {
            return false;
        }

        return true;
    }
}
