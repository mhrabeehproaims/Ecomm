<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductReviewRequest;
use App\Http\Requests\UpdateProductReviewRequest;
use App\Models\Product;
use App\Services\Reviews\ProductReviewService;
use Illuminate\Http\Request;

class ProductReviewController extends Controller
{
    public function __construct(private ProductReviewService $reviews) {}

    public function index(Request $request, string $id)
    {
        try {
            $productId = decrypt($id);
        } catch (\Throwable) {
            abort(404);
        }
        abort_unless(is_int($productId) || (is_string($productId) && ctype_digit((string) $productId)), 404);

        $exists = Product::active()->where('product_id', (int) $productId)->exists();
        abort_unless($exists, 404);

        $filters = $request->validate([
            'sort' => 'nullable|in:recent,highest,lowest',
            'rating' => 'nullable|integer|min:1|max:5',
            'per_page' => 'nullable|integer|min:1|max:20',
            'page' => 'nullable|integer|min:1',
        ]);

        return response()->json([
            'status' => 'success',
            ...$this->reviews->publicProductReviews((int) $productId, $filters),
        ]);
    }

    public function showForOrderItem(Request $request, int $orderItemId)
    {
        $state = $this->reviews->forCustomerOrderItem((int) $request->user()->customer_id, $orderItemId);

        return response()->json([
            'status' => 'success',
            'eligibility' => $state,
        ]);
    }

    public function store(StoreProductReviewRequest $request, int $orderItemId)
    {
        $review = $this->reviews->submit($request->user(), $orderItemId, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Thank you. Your verified review has been submitted for moderation.',
            'review' => $this->reviews->serializeOwnerReview($review),
        ], 201);
    }

    public function update(UpdateProductReviewRequest $request, int $reviewId)
    {
        $review = $this->reviews->updateCustomerReview($request->user(), $reviewId, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Your review has been updated and queued for moderation.',
            'review' => $this->reviews->serializeOwnerReview($review),
        ]);
    }
}
