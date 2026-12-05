<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class AdjustVariantStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-catalogue');
    }

    public function rules(): array
    {
        return ['delta' => 'required|integer|not_in:0|between:-2147483647,2147483647', 'reason' => 'required|string|min:5|max:1000', 'request_key' => 'required|uuid'];
    }
}
