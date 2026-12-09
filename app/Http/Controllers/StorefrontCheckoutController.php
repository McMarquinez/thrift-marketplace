<?php

namespace App\Http\Controllers;

use App\Exceptions\InsufficientStockException;
use App\Http\Requests\Api\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Product;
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
        $result = $this->promotionService->resolve($lines, $shippingFee, $data['promo_code'] ?? null);
        $promotion = $result['promotion'];

        return response()->json([
            'data' => [
                'subtotal' => $subtotal,
                'shipping_fee' => $shippingFee,
                'discount_amount' => $result['discount'],
                'total' => max(0, round($subtotal + $shippingFee - $result['discount'], 2)),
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
        try {
            $order = $this->orderService->createOrder($request->validated());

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
