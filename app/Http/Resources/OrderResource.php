<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    private bool $includeCustomerDetails = true;

    /**
     * For look-ups that aren't tied to the signed-in owner (Track order):
     * drop the customer's name, email, phone and address.
     */
    public function withoutCustomerDetails(): static
    {
        $this->includeCustomerDetails = false;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $latestPayment = $this->payments->sortByDesc('id')->first();

        return [
            'order_number' => $this->order_number,
            'status' => $this->status,
            'payment_status' => $this->payment_status,
            'payment_method' => $this->payment_method,
            'shipping_status' => $this->shipping_status,
            'delivery_method' => $this->delivery_method,
            'customer' => $this->when($this->includeCustomerDetails, fn () => [
                'name' => $this->customer_name,
                'email' => $this->customer_email,
                'phone' => $this->customer_phone,
            ]),
            'shipping_address' => $this->when($this->includeCustomerDetails, fn () => $this->shipping_address),
            'pricing' => [
                'subtotal' => (float) $this->subtotal,
                'shipping_fee' => (float) $this->shipping_fee,
                'discount_amount' => (float) $this->discount_amount,
                'promotion' => $this->promotion_id ? [
                    'name' => $this->promotion?->name,
                    'code' => $this->promotion_code,
                ] : null,
                'points_redeemed' => (float) $this->points_redeemed,
                'points_discount' => (float) $this->points_discount,
                'total' => (float) $this->total,
            ],
            'points_earned' => (float) $this->points_earned,
            'expires_at' => optional($this->expires_at)?->toISOString(),
            'cancelled_by' => $this->cancelled_by,
            'cancel_reason' => $this->cancelled_by === \App\Models\Order::CANCELLED_BY_CUSTOMER ? $this->cancel_reason : null,
            'shipment' => $this->relationLoaded('shipment') && $this->shipment ? [
                'courier' => $this->shipment->courier,
                'tracking_number' => $this->shipment->tracking_number,
                'status' => $this->shipment->status,
                'shipped_at' => optional($this->shipment->shipped_at)?->toISOString(),
            ] : null,
            'paid_at' => optional($this->paid_at)?->toISOString(),
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'payment' => $latestPayment ? [
                'reference_number' => $latestPayment->reference_number,
                'provider' => $latestPayment->provider,
                'method' => $latestPayment->method,
                'amount' => (float) $latestPayment->amount,
                'status' => $latestPayment->status,
                'paid_at' => optional($latestPayment->paid_at)?->toISOString(),
                'proof_submitted' => $latestPayment->proof_submitted_at !== null,
            ] : null,
            'created_at' => optional($this->created_at)?->toISOString(),
            'updated_at' => optional($this->updated_at)?->toISOString(),
        ];
    }
}
