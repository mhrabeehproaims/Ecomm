<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CommentController extends Controller
{
    public function show(Request $request, $orderItemId)
    {
        $orderItem = OrderItem::with('order')->findOrFail($orderItemId);
        abort_unless((int) $orderItem->order?->customer_id === (int) $request->user()?->customer_id, 403, 'Unauthorized');

        $comments = Comment::where('order_item_id', $orderItemId)
            ->whereNull('parent_id')
            ->when(\App\Services\Reviews\ProductReviewService::hasReviewSchema(), fn ($q) => $q->where('is_review', false))
            ->with([
                'customer:customer_id,first_name,last_name,profile_pic',
                'replies.customer:customer_id,first_name,last_name,profile_pic',
            ])
            ->get();

        return response()->json([
            'status' => true,
            'data' => $comments,
        ]);
    }

    public function store(Request $request, $orderItemId)
    {
        $orderItem = OrderItem::with('order')->findOrFail($orderItemId);
        abort_unless((int) $orderItem->order?->customer_id === (int) $request->user()?->customer_id, 403, 'Unauthorized');

        $request->validate([
            'comment' => 'required|string|max:1000',
            'rating' => 'nullable|integer|min:1|max:5',
            'parent_id' => ['nullable', 'integer', Rule::exists('comments', 'comment_id')->where('order_item_id', $orderItem->order_item_id)],
        ]);

        $comment = new Comment([
            'customer_id' => $request->user()->customer_id,
            'order_item_id' => $orderItemId,
            'comment' => $request->comment,
            'rating' => $request->rating,
            'parent_id' => $request->parent_id,
        ]);
        if (\App\Services\Reviews\ProductReviewService::hasReviewSchema()) {
            $comment->is_review = false;
            $comment->moderation_status = 'private';
            $comment->unique_review_order_item_id = null;
        }
        $comment->save();

        return response()->json([
            'status' => true,
            'message' => $request->parent_id ? 'Reply added successfully!' : 'Comment added successfully!',
        ]);
    }
}
