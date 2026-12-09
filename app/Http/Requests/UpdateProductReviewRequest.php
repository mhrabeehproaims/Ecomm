<?php

namespace App\Http\Requests;

use App\Models\Comment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductReviewRequest extends FormRequest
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
            'customer_id' => ['prohibited'],
            'order_item_id' => ['prohibited'],
            'verified_purchase' => ['prohibited'],
            'moderation_status' => ['prohibited'],
            'published_at' => ['prohibited'],
            'admin_reply' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'rating.required' => 'Please choose a rating between 1 and 5 stars.',
            'comment.required' => 'Please share a written review before saving.',
            'comment.min' => 'Please share a written review before saving.',
        ];
    }
}
