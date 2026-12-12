<?php

namespace App\Http\Requests\Api;

use App\Models\Order;
use App\Support\Store;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_email' => ['required', 'email', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:50'],
            'delivery_method' => ['sometimes', 'string', Rule::in(Store::deliveryMethods())],
            'shipping_address' => ['required_unless:delivery_method,'.Store::DELIVERY_PICKUP, 'nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'payment_method' => ['required', 'string', 'max:100'],
            'promo_code' => ['nullable', 'string', 'max:50'],
            'redeem_points' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * Cash is only collected by hand, so courier orders must use GCash.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $delivery = (string) ($this->input('delivery_method') ?: Store::DELIVERY_SHIPPING);
            if ($this->input('payment_method') === Order::PAYMENT_COD
                && ! in_array(Order::PAYMENT_COD, Store::paymentMethodsFor($delivery), true)) {
                $validator->errors()->add('payment_method', 'Cash on delivery is only for local delivery and pickup. Please pay by GCash for shipped orders.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'shipping_address.required_unless' => 'Please enter your delivery address.',
        ];
    }
}
