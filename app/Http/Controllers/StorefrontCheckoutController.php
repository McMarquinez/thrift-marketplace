<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientStockException;
use App\Http\Requests\Api\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\Product;
use App\Services\LoyaltyService;
use App\Services\PromotionService;
use App\Support\Store;
use App\Services\OrderService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StorefrontCheckoutController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
        private readonly PromotionService $promotionService,
        private readonly LoyaltyService $loyaltyService,
    ) {
    }

    /**
     * Price preview for the cart: discount from automatic promotions and the
     * typed code, using current server prices. Places nothing.
     */
    public function quote(Request $request): JsonResponse
    {
        $data = $request->validate([
            'delivery_method' => ['sometimes', 'string', Rule::in(Store::deliveryMethods())],
            'promo_code' => ['nullable', 'string', 'max:50'],
            'use_points' => ['sometimes', 'boolean'],
            'items' => ['present', 'array', 'max:100'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        $quantities = [];
        foreach ($data['items'] as $item) {
            $quantities[(int) $item['product_id']] = ($quantities[(int) $item['product_id']] ?? 0) + (int) $item['quantity'];
        }

        $lines = Product::query()
            ->published()
            ->whereIn('id', array_keys($quantities))
            ->get(['id', 'price', 'category_id'])
            ->map(fn (Product $product) => [
                'category_id' => $product->category_id,
                'subtotal' => round((float) $product->price * $quantities[$product->id], 2),
            ])
            ->all();

        $subtotal = round(array_sum(array_column($lines, 'subtotal')), 2);
        $shippingFee = Store::deliveryFee((string) ($data['delivery_method'] ?? Store::DELIVERY_LOCAL));
        $result = $this->promotionService->resolve(
            $lines,
            $shippingFee,
            $data['promo_code'] ?? null,
            userId: $request->user()?->id,
            email: $request->user()?->email,
        );
        $promotion = $result['promotion'];

        $itemsAfterDiscount = max(0, $subtotal - $result['discount']);
        $balance = Store::loyaltyEnabled() ? $request->user()->loyaltyBalance() : 0;
        $maxPoints = $this->loyaltyService->maxRedeemable($balance, $itemsAfterDiscount);
        $usePoints = $request->boolean('use_points') ? $maxPoints : 0;
        $pointsDiscount = $this->loyaltyService->valueOf($usePoints);

        return response()->json([
            'data' => [
                'subtotal' => $subtotal,
                'shipping_fee' => $shippingFee,
                'discount_amount' => $result['discount'],
                'points_redeemed' => $usePoints,
                'points_discount' => $pointsDiscount,
                'total' => max(0, round($subtotal + $shippingFee - $result['discount'] - $pointsDiscount, 2)),
                'loyalty' => Store::loyaltyEnabled() ? [
                    'balance' => $balance,
                    'max_redeemable' => $maxPoints,
                    'max_redeem_value' => $this->loyaltyService->valueOf($maxPoints),
                    'points_to_earn' => $this->loyaltyService->pointsFor($itemsAfterDiscount - $pointsDiscount),
                ] : null,
                'promotion' => $promotion ? [
                    'name' => $promotion->name,
                    'code' => $promotion->code,
                    'label' => $promotion->label(),
                    'description' => $promotion->description,
                ] : null,
                'promo_error' => $result['code_error'],
                'notice' => $result['notice'],
            ],
        ]);
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $request->validate([
            'payment_method' => [Rule::in([Order::PAYMENT_COD, Order::PAYMENT_GCASH])],
        ], [
            'payment_method.in' => 'Please choose cash or GCash.',
        ]);

        try {
            // The order and its customer record are keyed on the account's own
            // email, so nobody can attach an order to, or overwrite the saved
            // name, phone and address of, someone else's email.
            $payload = array_merge($request->validated(), ['customer_email' => $request->user()->email]);

            $order = $this->orderService->createOrder($payload, $request->user());

            return (new OrderResource($order))
                ->response()
                ->setStatusCode(201);
        } catch (InsufficientStockException $exception) {
            return response()->json([
                'message' => 'Unable to create order.',
                'error' => $exception->getMessage(),
            ], 422);
        } catch (ModelNotFoundException) {
            return response()->json([
                'message' => 'Unable to create order.',
                'error' => 'One or more products are invalid.',
            ], 422);
        }
    }
}
