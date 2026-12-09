<?php

namespace App\Http\Controllers;

use App\Http\Requests\ModerateProductReviewRequest;
use App\Http\Requests\ReplyProductReviewRequest;
use App\Models\Comment;
use App\Services\Reviews\ProductReviewService;
use Illuminate\Http\Request;

class ProductReviewModerationController extends Controller
{
    public function __construct(private ProductReviewService $reviews) {}

    public function index(Request $request)
    {
        abort_unless($request->user()?->can('manage-reviews'), 403);

        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');
        $rating = $request->query('rating');
        $fit = (string) $request->query('fit', '');

        $baseQuery = Comment::query()
            ->where('is_review', true)
            ->whereNull('parent_id');

        $countsRow = (clone $baseQuery)
            ->selectRaw("
                COUNT(*) as total_count,
                SUM(CASE WHEN moderation_status = 'pending' THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN moderation_status = 'published' THEN 1 ELSE 0 END) as published_count,
                SUM(CASE WHEN moderation_status = 'rejected' THEN 1 ELSE 0 END) as rejected_count,
                AVG(CASE WHEN moderation_status = 'published' THEN rating ELSE NULL END) as published_avg
            ")
            ->first();

        $query = (clone $baseQuery)
            ->with([
                'product:product_id,product_name,style_code,slug',
                'product.primaryImage',
                'orderItem:order_item_id,order_id,variant_id,variant_snapshot',
                'orderItem.order:order_id,status,payment_method,payment_status',
                'customer:customer_id,first_name,last_name',
                'moderator:id,name',
                'adminReplier:id,name',
            ])
            ->orderByRaw("CASE moderation_status WHEN 'pending' THEN 0 WHEN 'published' THEN 1 ELSE 2 END")
            ->orderByDesc('created_at')
            ->orderByDesc('comment_id');

        if (in_array($status, ['pending', 'published', 'rejected'], true)) {
            $query->where('moderation_status', $status);
        }

        if (is_numeric($rating) && (int) $rating >= 1 && (int) $rating <= 5) {
            $query->where('rating', (int) $rating);
        }

        if (in_array($fit, Comment::FIT_OPTIONS, true)) {
            $query->where('fit_feedback', $fit);
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('comment', 'like', $like)
                    ->orWhere('title', 'like', $like)
                    ->orWhereHas('product', fn ($p) => $p->where('product_name', 'like', $like)->orWhere('style_code', 'like', $like))
                    ->orWhereHas('customer', fn ($c) => $c->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like));
            });
        }

        $reviews = $query->paginate(15)->withQueryString();

        return response()
            ->view('Reviews.index', [
                'reviews' => $reviews,
                'summary' => [
                    'total' => (int) ($countsRow->total_count ?? 0),
                    'pending' => (int) ($countsRow->pending_count ?? 0),
                    'published' => (int) ($countsRow->published_count ?? 0),
                    'rejected' => (int) ($countsRow->rejected_count ?? 0),
                    'average_rating' => $countsRow?->published_avg !== null ? round((float) $countsRow->published_avg, 1) : null,
                ],
                'filters' => [
                    'q' => $search,
                    'status' => $status,
                    'rating' => $rating,
                    'fit' => $fit,
                ],
                'rejectionReasons' => ProductReviewService::POLICY_REJECTION_REASONS,
                'fitLabels' => ProductReviewService::FIT_LABELS,
            ])
            ->header('Cache-Control', 'private, no-store');
    }

    public function moderate(ModerateProductReviewRequest $request, Comment $review)
    {
        $updated = $this->reviews->moderate(
            $request->user(),
            (int) $review->comment_id,
            $request->validated('decision'),
            $request->validated('reason'),
            $request->validated('notes'),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'moderation_status' => $updated->moderation_status,
            ]);
        }

        $msg = $updated->moderation_status === 'published'
            ? 'Review approved and published to the storefront.'
            : 'Review rejected and hidden under content moderation policy.';

        return redirect()->back()->with('success', $msg);
    }

    public function reply(ReplyProductReviewRequest $request, Comment $review)
    {
        $this->reviews->reply(
            $request->user(),
            (int) $review->comment_id,
            (string) ($request->validated('admin_reply') ?? '')
        );

        if ($request->expectsJson()) {
            return response()->json(['status' => 'success']);
        }

        return redirect()->back()->with('success', 'Official Vanthara reply saved.');
    }
}
