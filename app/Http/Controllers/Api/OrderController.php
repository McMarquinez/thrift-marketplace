<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\InsufficientStockException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\OrderPaymentRequest;
use App\Http\Requests\Api\TrackOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\InventoryService;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orderService)
    {
    }

    public function track(TrackOrderRequest $request): JsonResponse
    {
        app(InventoryService::class)->expirePendingOrders();

        $order = Order::query()
            ->with(['items', 'payments', 'shipment'])
            ->where('order_number', $request->string('order_number')->toString())
            ->where('customer_email', $request->string('email')->toString())
            ->first();

        if (! $order) {
            return response()->json([
                'message' => 'Order not found.',
            ], 404);
        }

        // Anyone holding the order number and email can see this, so it leaves
        // out the customer's phone, address and contact details.
        return (new OrderResource($order))->withoutCustomerDetails()->response();
    }

    public function payment(OrderPaymentRequest $request, string $orderNumber): JsonResponse
    {
        $order = Order::query()
            ->where('order_number', $orderNumber)
            ->first();

        if (! $order) {
            return response()->json([
                'message' => 'Order not found.',
            ], 404);
        }

        try {
            $updatedOrder = $this->orderService->applyPaymentUpdate($order, $request->validated());

            return (new OrderResource($updatedOrder))->response();
        } catch (InsufficientStockException $exception) {
            return response()->json([
                'message' => 'Unable to process payment.',
                'error' => $exception->getMessage(),
            ], 422);
        }
    }
}
