<?php

namespace App\Http\Requests;

use App\Models\Comment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:120'],
            'comment' => ['required', 'string', 'min:1', 'max:2000'],
            'fit_feedback' => ['nullable', 'string', Rule::in(Comment::FIT_OPTIONS)],
            'product_id' => ['nullable'],
            'product_ref' => ['nullable', 'string', 'max:4096'],
            'variant_id' => ['nullable', 'integer', 'min:1'],
            // Block any client attempt to forge server-authoritative fields.
            'customer_id' => ['prohibited'],
            'verified_purchase' => ['prohibited'],
            'moderation_status' => ['prohibited'],
            'published_at' => ['prohibited'],
            'is_review' => ['prohibited'],
            'admin_reply' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'rating.required' => 'Please choose a rating between 1 and 5 stars.',
            'rating.min' => 'Rating must be between 1 and 5 stars.',
            'rating.max' => 'Rating must be between 1 and 5 stars.',
            'comment.required' => 'Please share a written review before submitting.',
            'comment.min' => 'Please share a written review before submitting.',
            'comment.max' => 'Review comment may not exceed 2000 characters.',
        ];
    }
}
