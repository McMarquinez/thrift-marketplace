<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Support\Store;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * "My orders": every order the signed-in customer placed, newest first, so
 * nobody has to remember an order number.
 */
class MyOrdersController extends Controller
{
    public function index(Request $request): View
    {
        $orders = Order::query()
            ->where('user_id', $request->user()->id)
            ->with(['items:id,order_id,product_name,quantity', 'payments' => fn ($q) => $q->latest('id')])
            ->latest('id')
            ->paginate(10);

        return view('storefront.my-orders', ['orders' => $orders]);
    }

    /**
     * Where the order is, in the customer's words, with a tone for the pill.
     *
     * @return array{label: string, tone: string}
     */
    public static function statusFor(Order $order): array
    {
        $pickup = $order->delivery_method === Store::DELIVERY_PICKUP;
        $courier = $order->delivery_method === Store::DELIVERY_SHIPPING;

        return match ($order->status) {
            Order::STATUS_PENDING_PAYMENT => match (true) {
                $order->payments->first()?->proof_submitted_at !== null => ['label' => 'Checking your payment', 'tone' => 'is-wait'],
                $order->expires_at !== null && $order->expires_at->isPast() => ['label' => 'Payment window passed', 'tone' => 'is-bad'],
                default => ['label' => 'Waiting for payment', 'tone' => 'is-wait'],
            },
            Order::STATUS_PAID, Order::STATUS_PROCESSING => ['label' => 'Preparing', 'tone' => 'is-good'],
            Order::STATUS_PACKED => ['label' => 'Packed', 'tone' => 'is-good'],
            Order::STATUS_SHIPPED => ['label' => $pickup ? 'Ready for pickup' : ($courier ? 'Shipped' : 'Out for delivery'), 'tone' => 'is-good'],
            Order::STATUS_COMPLETED => ['label' => $pickup ? 'Picked up' : 'Delivered', 'tone' => 'is-good'],
            Order::STATUS_CANCELLED => ['label' => 'Cancelled', 'tone' => 'is-bad'],
            Order::STATUS_EXPIRED => ['label' => 'Expired', 'tone' => 'is-bad'],
            default => ['label' => ucfirst(str_replace('_', ' ', (string) $order->status)), 'tone' => 'is-wait'],
        };
    }

    /** A GCash order the customer can still pay for and send proof of. */
    public static function needsPayment(Order $order): bool
    {
        return $order->status === Order::STATUS_PENDING_PAYMENT
            && $order->payment_method !== Order::PAYMENT_COD
            && $order->payments->first()?->proof_submitted_at === null
            && ($order->expires_at === null || $order->expires_at->isFuture());
    }
}
