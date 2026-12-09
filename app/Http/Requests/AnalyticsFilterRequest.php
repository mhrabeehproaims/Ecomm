<?php

namespace App\Http\Requests;

use App\Support\Analytics\AnalyticsFilter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AnalyticsFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-analytics') ?? false;
    }

    public function rules(): array
    {
        return [
            'preset' => ['nullable', Rule::in(array_keys(AnalyticsFilter::PRESETS))],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d'],
            'compare' => ['nullable', 'boolean'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'brand_id' => ['nullable', 'integer', 'min:1'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'variant_id' => ['nullable', 'integer', 'min:1'],
            'granularity' => ['nullable', Rule::in(['daily', 'weekly', 'monthly'])],
            'tab' => ['nullable', Rule::in(['overview', 'live', 'sales', 'products', 'customers', 'inventory', 'marketing'])],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if (($this->input('preset') ?? '') !== 'custom') {
                return;
            }
            $start = $this->input('start_date');
            $end = $this->input('end_date');
            if ($start && $end) {
                $s = CarbonImmutable::parse($start, AnalyticsFilter::TIMEZONE);
                $e = CarbonImmutable::parse($end, AnalyticsFilter::TIMEZONE);
                if ($e->lessThan($s)) {
                    $validator->errors()->add('end_date', 'End date must be on or after the start date.');
                } elseif ($s->diffInDays($e) + 1 > AnalyticsFilter::MAX_DAYS) {
                    $validator->errors()->add('end_date', 'Custom date ranges are limited to '.AnalyticsFilter::MAX_DAYS.' days.');
                }
            }
        });
    }

    public function filter(): AnalyticsFilter
    {
        return AnalyticsFilter::fromArray($this->validated());
    }
}
