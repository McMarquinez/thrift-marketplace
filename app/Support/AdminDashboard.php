<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * Numbers for the admin dashboard. Kept out of the view so it stays testable.
 */
class AdminDashboard
{
    /**
     * @return array<string, mixed>
     */
    public static function data(): array
    {
        $awaitingPayment = Order::query()
            ->where('status', Order::STATUS_PENDING_PAYMENT)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->count();

        $toFulfill = Order::query()
            ->whereIn('status', [Order::STATUS_PAID, Order::STATUS_PROCESSING, Order::STATUS_PACKED])
            ->count();

        $paidThisMonth = (float) Payment::query()
            ->where('status', Payment::STATUS_PAID)
            ->where('paid_at', '>=', now()->startOfMonth())
            ->sum('amount');

        $paidAllTime = (float) Payment::query()
            ->where('status', Payment::STATUS_PAID)
            ->sum('amount');

        $publishedProducts = Product::query()->published()->count();

        $lowStock = Product::query()
            ->published()
            ->withReservedQuantity()
            ->orderBy('stock_quantity')
            ->get()
            ->filter(fn (Product $p) => $p->getAvailableQuantityForAdmin() <= 1)
            ->take(6)
            ->values();

        $soldOut = Product::query()->published()->where('stock_quantity', '<=', 0)->count();

        /** @var Collection<int, Order> $recentOrders */
        $recentOrders = Order::query()->latest('id')->limit(8)->get();

        return compact(
            'awaitingPayment',
            'toFulfill',
            'paidThisMonth',
            'paidAllTime',
            'publishedProducts',
            'lowStock',
            'soldOut',
            'recentOrders',
        );
    }

    public static function statusTone(string $status): string
    {
        return match ($status) {
            Order::STATUS_PENDING_PAYMENT => 'warning',
            Order::STATUS_PAID, Order::STATUS_PROCESSING, Order::STATUS_PACKED => 'info',
            Order::STATUS_SHIPPED, Order::STATUS_COMPLETED => 'success',
            Order::STATUS_CANCELLED, Order::STATUS_EXPIRED => 'secondary',
            default => 'secondary',
        };
    }

    public static function deliveryLabel(?string $method): string
    {
        return match ($method) {
            Store::DELIVERY_LOCAL => 'Local delivery',
            Store::DELIVERY_PICKUP => 'Pickup',
            Store::DELIVERY_SHIPPING => 'Shipping',
            default => '—',
        };
    }
}
