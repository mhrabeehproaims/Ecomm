<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DeliverySettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-delivery-charges') ?? false;
    }

    public function rules(): array
    {
        return [
            'is_enabled' => ['nullable', 'boolean'],
            'calculation_method' => ['required', 'string', Rule::in(['haversine', 'osrm', 'google_routes'])],
            'dispatch_name' => ['nullable', 'string', 'max:120'],
            'dispatch_address' => ['nullable', 'string', 'max:500'],
            'dispatch_latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:dispatch_longitude', 'required_if:is_enabled,1'],
            'dispatch_longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:dispatch_latitude', 'required_if:is_enabled,1'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_enabled' => $this->boolean('is_enabled') ? 1 : 0,
        ]);
    }
}
