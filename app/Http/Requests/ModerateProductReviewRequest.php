<?php

namespace App\Http\Requests;

use App\Services\Reviews\ProductReviewService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ModerateProductReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-reviews') === true;
    }

    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', Rule::in(['publish', 'reject'])],
            'reason' => [
                'nullable',
                'required_if:decision,reject',
                'string',
                Rule::in(array_keys(ProductReviewService::POLICY_REJECTION_REASONS)),
            ],
            'notes' => ['nullable', 'string', 'max:180'],
            // Administrators may moderate status, never silently alter customer review content/rating.
            'rating' => ['prohibited'],
            'comment' => ['prohibited'],
            'title' => ['prohibited'],
            'verified_purchase' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required_if' => 'Choose a policy violation reason before hiding or rejecting a review.',
            'reason.in' => 'Invalid moderation reason. Negative ratings cannot be rejected without a policy violation.',
        ];
    }
}
