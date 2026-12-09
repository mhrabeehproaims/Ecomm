<?php

namespace App\Services\Reviews;

use App\Models\Comment;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\Storefront\CatalogInvalidation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class ProductReviewService
{
    public const POLICY_REJECTION_REASONS = [
        'abusive_language' => 'Abusive, hateful, or harassing language',
        'spam_or_promotional' => 'Spam, advertising, or promotional links',
        'personal_info' => 'Contains private phone, email, or address details',
        'off_topic' => 'Completely unrelated to the garment or customer experience',
        'policy_violation' => 'Other safety or community-guideline violation (not negative rating)',
    ];

    public const FIT_LABELS = [
        'runs_small' => 'Runs small',
        'true_to_size' => 'True to size',
        'runs_large' => 'Runs large',
    ];

    public static function hasReviewSchema(): bool
    {
        if (! Schema::hasTable('comments')) {
            return false;
        }
        $cols = Schema::getColumnListing('comments');

        return in_array('is_review', $cols, true) && in_array('moderation_status', $cols, true);
    }

    /**
     * Batch-attach server-authoritative review eligibility & existing review summaries
     * to a collection of Order models (zero N+1 queries).
     */
    public function attachReviewStateToOrders(Collection $orders): void
    {
        if ($orders->isEmpty()) {
            return;
        }

        $itemIds = $orders->flatMap(fn ($order) => $order->items?->pluck('order_item_id') ?? collect())
            ->filter()
            ->map('intval')
            ->values()
            ->all();

        $deliveredCandidateIds = $orders
            ->filter(fn ($order) => $order->status === 'delivered' && $order->reference_order_id === null)
            ->pluck('order_id')
            ->filter()
            ->map('intval')
            ->values()
            ->all();

        $deliveredOrderIds = [];
        if ($deliveredCandidateIds !== []) {
            $logDelivered = DB::table('order_status_logs')
                ->whereIn('order_id', $deliveredCandidateIds)
                ->where('status', 'delivered')
                ->pluck('order_id')
                ->map('intval')
                ->all();
            $followupDelivered = DB::table('delivery_followups')
                ->whereIn('order_id', $deliveredCandidateIds)
                ->where('delivery_status', 'delivered')
                ->pluck('order_id')
                ->map('intval')
                ->all();
            $deliveredOrderIds = array_fill_keys([...$logDelivered, ...$followupDelivered], true);
        }

        $reviewsByItem = collect();
        if ($itemIds !== [] && self::hasReviewSchema()) {
            $reviewsByItem = Comment::query()
                ->whereIn('order_item_id', $itemIds)
                ->where('is_review', true)
                ->whereNull('parent_id')
                ->get()
                ->keyBy('order_item_id');
        }

        foreach ($orders as $order) {
            $checkout = $order->getAttribute('_prefetched_checkout');
            $hasDelivery = isset($deliveredOrderIds[(int) $order->order_id]);
            foreach ($order->items ?? [] as $item) {
                $existing = $reviewsByItem->get($item->order_item_id);
                $state = $this->evaluateOrderItemEligibility(
                    $item,
                    $order,
                    $checkout,
                    $hasDelivery,
                    $existing
                );
                $item->setAttribute('_prefetched_review_state', $state);
            }
        }
    }

    public function forCustomerOrderItem(int $customerId, int $orderItemId): array
    {
        $item = OrderItem::with(['order', 'product:product_id,product_name,status'])->find($orderItemId);
        abort_unless($item && $item->order && (int) $item->order->customer_id === $customerId, 403, 'Unauthorized.');

        $checkout = Schema::hasTable('storefront_checkouts')
            ? DB::table('storefront_checkouts')->where('order_id', $item->order->order_id)->first()
            : null;
        $hasDelivery = $this->orderHasDeliveryEvidence((int) $item->order->order_id);
        $existing = self::hasReviewSchema()
            ? Comment::with('orderItem:order_item_id,variant_snapshot')
                ->where('order_item_id', $orderItemId)
                ->where('is_review', true)
                ->whereNull('parent_id')
                ->first()
            : null;

        return $this->evaluateOrderItemEligibility($item, $item->order, $checkout, $hasDelivery, $existing);
    }

    public function evaluateOrderItemEligibility(
        OrderItem $item,
        ?Order $order,
        ?object $checkout,
        bool $hasDeliveryEvidence,
        ?Comment $existingReview = null
    ): array {
        $snapshot = is_array($item->variant_snapshot) ? $item->variant_snapshot : [];
        $baseReview = $existingReview ? $this->serializeOwnerReview($existingReview, $snapshot) : null;

        if ($existingReview !== null) {
            return [
                'eligible' => false,
                'reason' => 'already_reviewed',
                'has_review' => true,
                'review' => $baseReview,
            ];
        }

        if (! $order || ! $item->product_id) {
            return [
                'eligible' => false,
                'reason' => 'unavailable_product',
                'has_review' => false,
                'review' => null,
            ];
        }

        if ($order->reference_order_id !== null) {
            return [
                'eligible' => false,
                'reason' => 'replacement_order',
                'has_review' => false,
                'review' => null,
            ];
        }

        if (
            $order->status === 'rejected'
            || in_array((string) $order->payment_status, ['cancelled', 'expired', 'failed'], true)
            || ($checkout && ($checkout->state ?? null) === 'released')
        ) {
            return [
                'eligible' => false,
                'reason' => 'cancelled_or_failed',
                'has_review' => false,
                'review' => null,
            ];
        }

        if ($order->status !== 'delivered' || ! $hasDeliveryEvidence) {
            return [
                'eligible' => false,
                'reason' => 'not_delivered',
                'has_review' => false,
                'review' => null,
            ];
        }

        $isPaidOrRefundedAfterDelivery = in_array((string) $order->payment_status, ['paid', 'partially_refunded', 'refunded'], true);
        $isCommittedCodDelivered = $order->payment_method === 'cod' && (! $checkout || ($checkout->state ?? null) === 'committed');

        if (! $isPaidOrRefundedAfterDelivery && ! $isCommittedCodDelivered) {
            return [
                'eligible' => false,
                'reason' => 'unpaid',
                'has_review' => false,
                'review' => null,
            ];
        }

        $productExists = $item->relationLoaded('product')
            ? $item->product !== null
            : DB::table('products')->where('product_id', $item->product_id)->exists();

        if (! $productExists) {
            return [
                'eligible' => false,
                'reason' => 'unavailable_product',
                'has_review' => false,
                'review' => null,
            ];
        }

        return [
            'eligible' => true,
            'reason' => 'eligible',
            'has_review' => false,
            'review' => null,
        ];
    }

    public function submit(Customer $customer, int $orderItemId, array $input): Comment
    {
        if (! self::hasReviewSchema()) {
            abort(503, 'Product review schema migration is pending.');
        }

        $submittedProductId = $this->resolveOptionalClientProductId($input);
        $submittedVariantId = isset($input['variant_id']) && $input['variant_id'] !== null && $input['variant_id'] !== ''
            ? (int) $input['variant_id']
            : null;

        try {
            $review = DB::transaction(function () use ($customer, $orderItemId, $input, $submittedProductId, $submittedVariantId) {
                DB::table('customers')->where('customer_id', $customer->customer_id)->lockForUpdate()->first();

                $itemRow = DB::table('order_items')->where('order_item_id', $orderItemId)->lockForUpdate()->first();
                abort_unless($itemRow, 404, 'Order item not found.');

                $order = Order::disableCache()->where('order_id', $itemRow->order_id)->first();
                abort_unless($order && (int) $order->customer_id === (int) $customer->customer_id, 403, 'You can only review items from your own orders.');

                if ($submittedProductId !== null && (int) $itemRow->product_id !== $submittedProductId) {
                    throw ValidationException::withMessages([
                        'product_ref' => ['Selected product does not match the purchased order item.'],
                    ]);
                }

                if ($submittedVariantId !== null && (int) ($itemRow->variant_id ?? 0) !== $submittedVariantId) {
                    throw ValidationException::withMessages([
                        'variant_id' => ['Selected variant does not match the purchased order item.'],
                    ]);
                }

                $checkout = Schema::hasTable('storefront_checkouts')
                    ? DB::table('storefront_checkouts')->where('order_id', $order->order_id)->first()
                    : null;
                $hasDelivery = $this->orderHasDeliveryEvidence((int) $order->order_id);
                $existing = Comment::where('order_item_id', $orderItemId)
                    ->where('is_review', true)
                    ->whereNull('parent_id')
                    ->lockForUpdate()
                    ->first();

                $itemModel = OrderItem::findOrFail($orderItemId);
                $eligibility = $this->evaluateOrderItemEligibility($itemModel, $order, $checkout, $hasDelivery, $existing);

                if ($eligibility['has_review'] || $eligibility['reason'] === 'already_reviewed') {
                    abort(409, 'You have already submitted a review for this order item.');
                }

                if (! $eligibility['eligible']) {
                    $message = match ($eligibility['reason']) {
                        'replacement_order' => 'Replacement orders cannot submit a duplicate review; please review the original purchase.',
                        'cancelled_or_failed' => 'Cancelled or failed orders are not eligible for verified reviews.',
                        'not_delivered' => 'Only delivered items with confirmed delivery can be reviewed.',
                        'unpaid' => 'Payment confirmation is required before reviewing this order.',
                        default => 'This order item is not eligible for a review.',
                    };
                    abort(422, $message);
                }

                $review = new Comment;
                $review->customer_id = (int) $customer->customer_id;
                $review->order_item_id = (int) $orderItemId;
                $review->product_id = (int) $itemRow->product_id;
                $review->variant_id = $itemRow->variant_id ? (int) $itemRow->variant_id : null;
                $review->unique_review_order_item_id = (int) $orderItemId;
                $review->parent_id = null;
                $review->is_review = true;
                $review->rating = (int) $input['rating'];
                $review->title = isset($input['title']) && trim((string) $input['title']) !== ''
                    ? trim((string) $input['title'])
                    : null;
                $review->comment = trim((string) $input['comment']);
                $review->fit_feedback = $input['fit_feedback'] ?? null;
                // Strictly server-derived verification & initial moderation status.
                $review->verified_purchase = true;
                $review->moderation_status = 'pending';
                $review->published_at = null;
                $review->moderation_history = [[
                    'action' => 'submitted',
                    'status' => 'pending',
                    'actor_type' => 'customer',
                    'actor_id' => (int) $customer->customer_id,
                    'at' => CarbonImmutable::now('Asia/Kolkata')->toIso8601String(),
                ]];
                $review->save();

                return $review->fresh(['orderItem:order_item_id,variant_snapshot', 'customer:customer_id,first_name,last_name']);
            }, 5);
        } catch (QueryException $e) {
            if ($this->isUniqueViolation($e)) {
                abort(409, 'You have already submitted a review for this order item.');
            }
            throw $e;
        }

        $this->invalidateReviewCaches();

        return $review;
    }

    public function updateCustomerReview(Customer $customer, int $reviewId, array $input): Comment
    {
        if (! self::hasReviewSchema()) {
            abort(503, 'Product review schema migration is pending.');
        }

        $review = DB::transaction(function () use ($customer, $reviewId, $input) {
            $review = Comment::lockForUpdate()->find($reviewId);
            abort_unless($review && $review->is_review && $review->parent_id === null, 404, 'Review not found.');
            abort_unless((int) $review->customer_id === (int) $customer->customer_id, 403, 'You can only edit your own reviews.');

            $history = is_array($review->moderation_history) ? $review->moderation_history : [];
            $history[] = [
                'action' => 'customer_edited',
                'previous_status' => $review->moderation_status,
                'status' => 'pending',
                'actor_type' => 'customer',
                'actor_id' => (int) $customer->customer_id,
                'at' => CarbonImmutable::now('Asia/Kolkata')->toIso8601String(),
            ];

            $review->rating = (int) $input['rating'];
            $review->title = isset($input['title']) && trim((string) $input['title']) !== ''
                ? trim((string) $input['title'])
                : null;
            $review->comment = trim((string) $input['comment']);
            $review->fit_feedback = $input['fit_feedback'] ?? null;
            // Re-queue edited content for moderation so public text always reflects reviewed copy.
            $review->moderation_status = 'pending';
            $review->published_at = null;
            $review->moderation_reason = null;
            $review->moderation_history = $history;
            $review->save();

            return $review->fresh(['orderItem:order_item_id,variant_snapshot', 'customer:customer_id,first_name,last_name']);
        }, 5);

        $this->invalidateReviewCaches();

        return $review;
    }

    public function moderate(User $admin, int $reviewId, string $decision, ?string $reasonKey = null, ?string $notes = null): Comment
    {
        $review = DB::transaction(function () use ($admin, $reviewId, $decision, $reasonKey, $notes) {
            $review = Comment::lockForUpdate()->find($reviewId);
            abort_unless($review && $review->is_review && $review->parent_id === null, 404, 'Review not found.');

            $now = CarbonImmutable::now('Asia/Kolkata');
            $history = is_array($review->moderation_history) ? $review->moderation_history : [];

            if ($decision === 'publish') {
                $review->moderation_status = 'published';
                $review->published_at = $review->published_at ?? $now;
                $review->moderation_reason = null;
            } elseif ($decision === 'reject') {
                $reasonLabel = self::POLICY_REJECTION_REASONS[$reasonKey ?? ''] ?? null;
                if (! $reasonLabel) {
                    throw ValidationException::withMessages([
                        'reason' => ['Select a valid content-policy reason. Reviews cannot be rejected solely for a negative rating.'],
                    ]);
                }
                $detail = trim((string) ($notes ?? ''));
                $review->moderation_status = 'rejected';
                $review->published_at = null;
                $review->moderation_reason = $detail !== '' ? $reasonLabel.' — '.$detail : $reasonLabel;
            } else {
                abort(422, 'Unsupported moderation decision.');
            }

            $review->moderated_by = (int) $admin->id;
            $review->moderated_at = $now;
            $history[] = [
                'action' => $decision === 'publish' ? 'published' : 'rejected',
                'status' => $review->moderation_status,
                'actor_type' => 'admin',
                'actor_id' => (int) $admin->id,
                'actor_name' => $admin->name,
                'reason' => $review->moderation_reason,
                'at' => $now->toIso8601String(),
            ];
            $review->moderation_history = $history;
            $review->save();

            return $review->fresh();
        }, 5);

        $this->invalidateReviewCaches();

        return $review;
    }

    public function reply(User $admin, int $reviewId, string $replyText): Comment
    {
        $review = DB::transaction(function () use ($admin, $reviewId, $replyText) {
            $review = Comment::lockForUpdate()->find($reviewId);
            abort_unless($review && $review->is_review && $review->parent_id === null, 404, 'Review not found.');

            $now = CarbonImmutable::now('Asia/Kolkata');
            $clean = trim($replyText);
            $history = is_array($review->moderation_history) ? $review->moderation_history : [];
            $history[] = [
                'action' => $clean === '' ? 'reply_removed' : 'admin_replied',
                'actor_type' => 'admin',
                'actor_id' => (int) $admin->id,
                'actor_name' => $admin->name,
                'at' => $now->toIso8601String(),
            ];

            $review->admin_reply = $clean === '' ? null : $clean;
            $review->admin_replied_by = $clean === '' ? null : (int) $admin->id;
            $review->admin_replied_at = $clean === '' ? null : $now;
            $review->moderation_history = $history;
            $review->save();

            return $review->fresh();
        }, 5);

        $this->invalidateReviewCaches();

        return $review;
    }

    private function invalidateReviewCaches(): void
    {
        app(CatalogInvalidation::class)->changed();
        try {
            Cache::forever('analytics:reviews_version', (int) Cache::get('analytics:reviews_version', 0) + 1);
        } catch (\Throwable) {
            // Review mutations must not fail if cache store is unavailable.
        }
    }

    public function preloadSummariesForProducts(EloquentCollection|Collection $products): void
    {
        if ($products->isEmpty()) {
            return;
        }

        $ids = $products->pluck('product_id')->filter()->map('intval')->unique()->values()->all();
        $summaries = $this->summariesForProductIds($ids);

        foreach ($products as $product) {
            $product->setAttribute('_rating_summary', $summaries[(int) $product->product_id] ?? $this->emptySummary());
        }
    }

    public function summariesForProductIds(array $productIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if ($ids === [] || ! self::hasReviewSchema()) {
            return [];
        }

        $rows = DB::table('comments')
            ->selectRaw('product_id, rating, fit_feedback, COUNT(*) as total')
            ->whereIn('product_id', $ids)
            ->where('is_review', true)
            ->whereNull('parent_id')
            ->where('moderation_status', 'published')
            ->whereNotNull('rating')
            ->groupBy('product_id', 'rating', 'fit_feedback')
            ->get();

        $acc = [];
        foreach ($rows as $row) {
            $pid = (int) $row->product_id;
            if (! isset($acc[$pid])) {
                $acc[$pid] = [
                    'sum' => 0,
                    'count' => 0,
                    'distribution' => ['5' => 0, '4' => 0, '3' => 0, '2' => 0, '1' => 0],
                    'fit' => ['runs_small' => 0, 'true_to_size' => 0, 'runs_large' => 0, 'total' => 0],
                ];
            }
            $rating = (int) $row->rating;
            $cnt = (int) $row->total;
            if ($rating >= 1 && $rating <= 5) {
                $acc[$pid]['sum'] += $rating * $cnt;
                $acc[$pid]['count'] += $cnt;
                $acc[$pid]['distribution'][(string) $rating] += $cnt;
            }
            if (is_string($row->fit_feedback) && isset($acc[$pid]['fit'][$row->fit_feedback])) {
                $acc[$pid]['fit'][$row->fit_feedback] += $cnt;
                $acc[$pid]['fit']['total'] += $cnt;
            }
        }

        $out = [];
        foreach ($ids as $pid) {
            if (! isset($acc[$pid]) || $acc[$pid]['count'] === 0) {
                $out[$pid] = $this->emptySummary();

                continue;
            }
            $entry = $acc[$pid];
            $out[$pid] = [
                'average_rating' => round($entry['sum'] / $entry['count'], 1),
                'review_count' => $entry['count'],
                'distribution' => (object) $entry['distribution'],
                'fit_breakdown' => $entry['fit'],
            ];
        }

        return $out;
    }

    public function publicProductReviews(int $productId, array $params = []): array
    {
        $summary = $this->summariesForProductIds([$productId])[$productId] ?? $this->emptySummary();

        if (! self::hasReviewSchema()) {
            return [
                'summary' => $summary,
                'reviews' => [],
                'pagination' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 6, 'total' => 0],
            ];
        }

        $sort = in_array($params['sort'] ?? '', ['recent', 'highest', 'lowest'], true) ? $params['sort'] : 'recent';
        $ratingFilter = isset($params['rating']) && (int) $params['rating'] >= 1 && (int) $params['rating'] <= 5
            ? (int) $params['rating']
            : null;
        $perPage = max(1, min(20, (int) ($params['per_page'] ?? 6)));
        $page = max(1, (int) ($params['page'] ?? 1));

        $query = Comment::query()
            ->publishedReviews()
            ->where('product_id', $productId)
            ->with([
                'customer:customer_id,first_name,last_name',
                'orderItem:order_item_id,variant_snapshot',
            ]);

        if ($ratingFilter !== null) {
            $query->where('rating', $ratingFilter);
        }

        match ($sort) {
            'highest' => $query->orderByDesc('rating')->orderByDesc('published_at')->orderByDesc('comment_id'),
            'lowest' => $query->orderBy('rating')->orderByDesc('published_at')->orderByDesc('comment_id'),
            default => $query->orderByDesc('published_at')->orderByDesc('comment_id'),
        };

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        return [
            'summary' => $summary,
            'reviews' => $paginator->getCollection()->map(fn (Comment $review) => $this->serializePublicReview($review))->values()->all(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }

    public function emptySummary(): array
    {
        return [
            'average_rating' => null,
            'review_count' => 0,
            'distribution' => (object) ['5' => 0, '4' => 0, '3' => 0, '2' => 0, '1' => 0],
            'fit_breakdown' => ['runs_small' => 0, 'true_to_size' => 0, 'runs_large' => 0, 'total' => 0],
        ];
    }

    public function serializePublicReview(Comment $review): array
    {
        $snapshot = is_array($review->orderItem?->variant_snapshot) ? $review->orderItem->variant_snapshot : [];

        return [
            'review_id' => (int) $review->comment_id,
            'rating' => (int) $review->rating,
            'title' => $review->title,
            'comment' => $review->comment,
            'fit_feedback' => $review->fit_feedback,
            'fit_label' => $review->fit_feedback ? (self::FIT_LABELS[$review->fit_feedback] ?? null) : null,
            'verified_purchase' => (bool) $review->verified_purchase,
            'author_name' => $review->publicAuthorName(),
            'purchased_size' => $snapshot['size'] ?? null,
            'purchased_colour' => $snapshot['colour'] ?? null,
            'admin_reply' => $review->admin_reply,
            'admin_replied_at' => $review->admin_replied_at?->toIso8601String(),
            'published_at' => ($review->published_at ?? $review->created_at)?->toIso8601String(),
        ];
    }

    public function serializeOwnerReview(Comment $review, array $snapshot = []): array
    {
        $snap = $snapshot !== [] ? $snapshot : (is_array($review->orderItem?->variant_snapshot) ? $review->orderItem->variant_snapshot : []);

        return [
            'review_id' => (int) $review->comment_id,
            'order_item_id' => (int) $review->order_item_id,
            'rating' => (int) $review->rating,
            'title' => $review->title,
            'comment' => $review->comment,
            'fit_feedback' => $review->fit_feedback,
            'fit_label' => $review->fit_feedback ? (self::FIT_LABELS[$review->fit_feedback] ?? null) : null,
            'verified_purchase' => (bool) $review->verified_purchase,
            'moderation_status' => $review->moderation_status,
            'moderation_status_label' => match ($review->moderation_status) {
                'published' => 'Published',
                'rejected' => 'Not published',
                default => 'Pending moderation',
            },
            'moderation_reason' => $review->moderation_status === 'rejected' ? $review->moderation_reason : null,
            'admin_reply' => $review->admin_reply,
            'admin_replied_at' => $review->admin_replied_at?->toIso8601String(),
            'purchased_size' => $snap['size'] ?? null,
            'purchased_colour' => $snap['colour'] ?? null,
            'purchased_sku' => $snap['sku'] ?? null,
            'published_at' => $review->published_at?->toIso8601String(),
            'created_at' => $review->created_at?->toIso8601String(),
            'updated_at' => $review->updated_at?->toIso8601String(),
            'editable' => true,
        ];
    }

    private function orderHasDeliveryEvidence(int $orderId): bool
    {
        if (DB::table('order_status_logs')->where('order_id', $orderId)->where('status', 'delivered')->exists()) {
            return true;
        }

        return Schema::hasTable('delivery_followups')
            && DB::table('delivery_followups')->where('order_id', $orderId)->where('delivery_status', 'delivered')->exists();
    }

    private function resolveOptionalClientProductId(array $input): ?int
    {
        if (isset($input['product_id']) && $input['product_id'] !== '' && $input['product_id'] !== null) {
            if (is_numeric($input['product_id'])) {
                return (int) $input['product_id'];
            }
            if (is_string($input['product_id'])) {
                try {
                    $decrypted = decrypt($input['product_id']);
                    if (is_numeric($decrypted)) {
                        return (int) $decrypted;
                    }
                } catch (\Throwable) {
                    throw ValidationException::withMessages(['product_id' => ['Invalid product reference.']]);
                }
            }
        }

        if (isset($input['product_ref']) && is_string($input['product_ref']) && trim($input['product_ref']) !== '') {
            if (is_numeric($input['product_ref'])) {
                return (int) $input['product_ref'];
            }
            try {
                $decrypted = decrypt($input['product_ref']);
                if (is_numeric($decrypted)) {
                    return (int) $decrypted;
                }
            } catch (\Throwable) {
                throw ValidationException::withMessages(['product_ref' => ['Invalid product reference.']]);
            }
        }

        return null;
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);

        return $sqlState === '23000'
            || $sqlState === '23505'
            || $driverCode === 1062
            || $driverCode === 19;
    }
}
