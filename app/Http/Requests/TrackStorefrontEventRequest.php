<?php

namespace App\Http\Requests;

use App\Services\Analytics\StorefrontEventTracker;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TrackStorefrontEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'session_id' => ['required', 'string', 'min:12', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'event_uuid' => ['nullable', 'string', 'min:12', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'event_name' => ['required', 'string', Rule::in(StorefrontEventTracker::CLIENT_ALLOWED_EVENTS)],
            'page_path' => ['nullable', 'string', 'max:500'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'product_ref' => ['nullable', 'string', 'max:4096'],
            'variant_id' => ['nullable', 'integer', 'min:1'],
            'search_term' => ['nullable', 'string', 'max:120'],
            'results_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
            'referrer' => ['nullable', 'string', 'max:500'],
            'utm_source' => ['nullable', 'string', 'max:100'],
            'utm_medium' => ['nullable', 'string', 'max:100'],
            'utm_campaign' => ['nullable', 'string', 'max:120'],
            'device_category' => ['nullable', 'string', Rule::in(['mobile', 'tablet', 'desktop', 'unknown'])],
            'metadata' => ['nullable', 'array', 'max:6'],
        ];
    }
}
