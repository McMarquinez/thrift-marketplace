<?php

namespace App\Http\Requests;

use App\Models\Promotion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PromotionRequest extends FormRequest
{
    public function authorize()
    {
        return backpack_auth()->check();
    }

    protected function prepareForValidation(): void
    {
        $code = strtoupper(trim((string) $this->input('code')));

        $this->merge([
            'code' => $code === '' ? null : $code,
            'value' => $this->input('type') === Promotion::TYPE_FREE_SHIPPING ? 0 : $this->input('value'),
        ]);
    }

    public function rules()
    {
        $id = $this->route('id');

        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('promotions', 'code')->ignore($id)],
            'type' => ['required', Rule::in(array_keys(Promotion::TYPES))],
            'value' => [
                'required', 'numeric', 'min:0',
                Rule::when($this->input('type') !== Promotion::TYPE_FREE_SHIPPING, ['gt:0']),
                Rule::when($this->input('type') === Promotion::TYPE_PERCENT, ['max:100']),
            ],
            'min_subtotal' => ['nullable', 'numeric', 'min:0'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'per_customer_limit' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['nullable', 'boolean'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages()
    {
        return [
            'code.regex' => 'Use only letters, numbers, dashes and underscores (no spaces).',
            'value.gt' => 'Enter the discount amount.',
            'value.max' => 'A percent discount cannot be more than 100.',
            'ends_at.after' => 'The end must be after the start.',
        ];
    }
}
