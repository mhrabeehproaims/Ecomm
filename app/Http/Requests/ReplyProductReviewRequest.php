<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReplyProductReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-reviews') === true;
    }

    public function rules(): array
    {
        return [
            'admin_reply' => ['nullable', 'string', 'max:1000'],
            'rating' => ['prohibited'],
            'comment' => ['prohibited'],
            'title' => ['prohibited'],
            'verified_purchase' => ['prohibited'],
        ];
    }
}
