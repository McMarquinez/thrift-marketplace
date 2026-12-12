<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class LoyaltyAdjustmentRequest extends FormRequest
{
    public function authorize()
    {
        return backpack_auth()->check();
    }

    public function rules()
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'points' => ['required', 'numeric', 'decimal:0,2', 'not_in:0', 'between:-1000000,1000000'],
            'note' => ['required', 'string', 'max:255'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $points = round((float) $this->input('points'), 2);
                $balance = User::query()->find($this->integer('user_id'))?->loyaltyBalance() ?? 0;
                // Taking points away can't push a balance below zero (giving is always fine).
                if ($points < 0 && $balance + $points < 0) {
                    $validator->errors()->add('points', 'This customer only has '.\App\Support\Store::points($balance).' points.');
                }
            },
        ];
    }

    public function messages()
    {
        return [
            'points.not_in' => 'Enter a number of points other than zero.',
            'note.required' => 'Add a short reason; the customer sees it in their history.',
        ];
    }
}
