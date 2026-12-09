<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DeliveryChargeRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-delivery-charges') ?? false;
    }

    public function rules(): array
    {
        $maxKm = (int) config('delivery.max_rate_distance_km', 10000);
        $maxCharge = (int) config('delivery.max_charge_inr', 1000000);

        return [
            'name' => ['required', 'string', 'max:120'],
            'min_distance_km' => ['required', 'numeric', 'min:0', "max:{$maxKm}", 'regex:/^\d+(?:\.\d{1,3})?$/D'],
            'max_distance_km' => ['required', 'numeric', 'gt:min_distance_km', "max:{$maxKm}", 'regex:/^\d+(?:\.\d{1,3})?$/D'],
            'charge_inr' => ['required', 'numeric', 'min:0', "max:{$maxCharge}", 'regex:/^\d+(?:\.\d{1,2})?$/D'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('is_active')) {
            $this->merge([
                'is_active' => $this->boolean('is_active') ? 1 : 0,
            ]);
        }
    }
}
