<?php

namespace App\Http\Requests;

use App\Models\ClothingMaster;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ClothingMasterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-catalogue');
    }

    protected function prepareForValidation(): void
    {
        foreach (['definitions', 'measurements', 'clothing_fields'] as $key) {
            if (is_string($this->input($key))) {
                $value = json_decode($this->input($key), true);
                if (is_array($value)) {
                    $this->merge([$key => $value]);
                }
            }
        }
    }

    public function rules(): array
    {
        $kind = $this->route('kind');
        $id = $this->route('record');
        $rules = ['name' => 'required|string|max:100', 'status' => 'required|boolean', 'display_order' => 'required|integer|min:0|max:100000'];
        $fields = array_merge(array_keys(ClothingMaster::PRODUCT_FIELDS), ['material_composition', 'clothing_specs.waist', 'clothing_specs.rise', 'clothing_specs.inseam', 'clothing_specs.length']);
        if ($kind === 'category-profiles') {
            return ['clothing_fields' => 'required|array:visible,required', 'clothing_fields.visible' => 'present|array', 'clothing_fields.required' => 'present|array', 'clothing_fields.visible.*' => ['string', Rule::in($fields)], 'clothing_fields.required.*' => ['string', Rule::in($fields)]];
        }
        if ($kind === 'sizes') {
            return $rules + ['code' => ['required', 'string', 'max:80', Rule::unique('sizes', 'code')->ignore($id, 'size_id')], 'size_group_id' => ['nullable', 'integer', Rule::exists('clothing_masters', 'id')->where('kind', 'size-groups')->where('status', 1)]];
        }
        if ($kind !== 'size-charts') {
            return $rules + ['code' => ['required', 'string', 'max:80', 'regex:/^[a-zA-Z0-9_-]+$/D', Rule::unique('clothing_masters')->where('kind', $kind)->ignore($id)], 'hex' => $kind === 'colours' ? ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/D'] : 'prohibited', 'swatch' => $kind === 'colours' ? 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048' : 'prohibited'];
        }

        return $rules + ['size_group_id' => ['required', 'integer', Rule::exists('clothing_masters', 'id')->where('kind', 'size-groups')->where('status', 1)],
            'category_id' => 'nullable|integer|exists:categories,categ_id', 'sub_category_id' => ['nullable', 'integer', Rule::exists('sub_categories', 'subCat_id')->where('cat_id', $this->category_id)],
            'measurement_unit' => 'required|in:cm,inches', 'definitions' => 'required|array|min:1|max:20', 'definitions.*' => 'required|string|max:80',
            'measurements' => 'required|array|min:1|max:100', 'measurements.*' => 'required|array', 'measurements.*.*' => 'nullable|numeric|min:0|max:10000', 'instructions' => 'nullable|string|max:5000'];
    }

    public function after(): array
    {
        return [function ($validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            if ($this->route('kind') === 'category-profiles' && array_diff($this->input('clothing_fields.required', []), $this->input('clothing_fields.visible', []))) {
                $validator->errors()->add('clothing_fields', 'Required fields must also be visible.');
            }
            if ($this->route('kind') !== 'size-charts') {
                return;
            }
            $allowed = \App\Models\Size::where('size_group_id', $this->size_group_id)->pluck('size_id')->map(fn ($v) => (string) $v)->all();
            foreach ($this->measurements as $size => $values) {
                if (! in_array((string) $size, $allowed, true) || array_diff(array_keys($values), $this->definitions)) {
                    $validator->errors()->add('measurements', 'Use size IDs from the selected group and measurement names from definitions.');
                }
            }
        }];
    }
}
