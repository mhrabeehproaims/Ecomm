<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

class OrderHistoryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {

        if (array_key_exists('_checkout_checked', $this->resource->getAttributes())) {
            $checkout = $this->resource->getAttribute('_prefetched_checkout');
        } else {
            $secure = \Illuminate\Support\Facades\Schema::hasTable('storefront_checkouts');
            $checkout = $secure ? \Illuminate\Support\Facades\DB::table('storefront_checkouts')->where('order_id', $this->order_id)->first() : null;
        }

        return [
            'created_at' => $this->created_at,
            'checkout_state' => $checkout?->state,
            'reservation_expires_at' => $checkout?->expires_at,
            'address_snapshot' => $checkout ? json_decode($checkout->address_snapshot, true) : null,
            'quote' => $checkout ? json_decode($checkout->breakdown, true) : null,
            'order_id' => $this->order_id,
            'customer_id' => $this->customer_id,
            'total_amount' => $this->total_amount,
            'discount' => $this->discount,
            'total_tax_amount' => $this->total_tax_amount,
            'delivery_charge' => $this->delivery_charge,
            'delivery_method' => $this->delivery_method,
            'status' => $this->status,
            'payment_method' => $this->payment_method,
            'payment_status' => $this->payment_status,
            'paid_at' => $this->paid_at,
            'invoice' => $this->invoice ? route('download.invoice', basename($this->invoice->invoice_number.'.pdf')) : '',
            'items' => $this->items->map(function ($item) {
                $returnItem = $item->returned;
                $return = $returnItem?->salesReturn;
                $reviewState = $item->getAttribute('_prefetched_review_state')
                    ?? app(\App\Services\Reviews\ProductReviewService::class)->forCustomerOrderItem((int) $this->customer_id, (int) $item->order_item_id);

                return [
                    'order_item_id' => $item->order_item_id,
                    'order_id' => $item->order_id,
                    'product_id' => encrypt($item->product_id),
                    'product_name' => $item->purchased_name,
                    'variant_id' => $item->variant_id, 'sku' => $item->variant_snapshot['sku'] ?? null, 'size' => $item->variant_snapshot['size'] ?? null, 'colour' => $item->variant_snapshot['colour'] ?? null, 'style_code' => $item->variant_snapshot['style_code'] ?? null,
                    'category_return_days' => $item->product?->category?->return_days ?? '',
                    'sub_category_return_days' => $item->product?->subCategory?->return_days ?? '',
                    'quantity' => $item->quantity,
                    'price' => $item->price,
                    'total' => $item->total,
                    'amount_wo_tax' => $item->amount_wo_tax,
                    'primary_image' => $item->product?->primaryImage?->image_path ?? null,
                    'is_returned' => $returnItem !== null,
                    'return_status' => $return?->status
                        ? Str::headline($return->status)
                        : '',
                    'review_eligibility' => [
                        'eligible' => (bool) ($reviewState['eligible'] ?? false),
                        'reason' => $reviewState['reason'] ?? 'not_delivered',
                        'has_review' => (bool) ($reviewState['has_review'] ?? false),
                    ],
                    'review' => $reviewState['review'] ?? null,
                    // Customer-safe progress only; internal receipt/inspection notes, restocked counts, and staff IDs remain private.
                    'return_progress' => $returnItem && $return ? [
                        'status' => $return->status,
                        'return_type' => $return->return_type,
                        'requested_quantity' => (int) $returnItem->quantity,
                        'received_quantity' => (int) $returnItem->received_quantity,
                        'inspection_status' => $returnItem->inspection_status ?? 'pending_inspection',
                        'is_variant_exchange' => (bool) ($return->is_variant_exchange ?? false),
                        'exchange_status' => $return->exchange_status,
                        'reissued_order_id' => $return->reissued_order_id ? (int) $return->reissued_order_id : null,
                        'replacement_variant_id' => $returnItem->replacement_variant_id ? (int) $returnItem->replacement_variant_id : null,
                        'replacement_sku' => $returnItem->replacement_variant_snapshot['sku'] ?? $returnItem->replacementVariant?->sku ?? null,
                        'replacement_size' => $returnItem->replacement_variant_snapshot['size'] ?? $returnItem->replacementVariant?->size?->size_name ?? null,
                        'replacement_colour' => $returnItem->replacement_variant_snapshot['colour'] ?? $returnItem->replacementVariant?->colour?->name ?? null,
                        'reservation_state' => $returnItem->reservation?->state,
                        'reservation_expires_at' => $returnItem->reservation?->expires_at?->toIso8601String(),
                    ] : null,
                ];
            }),
        ];
    }
}
