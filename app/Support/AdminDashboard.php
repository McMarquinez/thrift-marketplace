<?php

namespace App\Support;

use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Numbers for the admin dashboard. Kept out of the view so it stays testable.
 *
 * A "sale" is an order that was paid and not cancelled or refunded, counted on
 * the day it was paid. Unpaid, expired and cancelled orders never count as sales.
 */
class AdminDashboard
{
    public const RANGES = [
        'today' => 'Today',
        '7d' => '7 days',
        '30d' => '30 days',
        'month' => 'This month',
    ];

    public const DEFAULT_RANGE = '30d';

    /** Orders that count as money in. */
    public const SOLD_STATUSES = [
        Order::STATUS_PAID,
        Order::STATUS_PROCESSING,
        Order::STATUS_PACKED,
        Order::STATUS_SHIPPED,
        Order::STATUS_COMPLETED,
    ];

    /** A listed item with stock that hasn't sold for this many days. */
    public const SLOW_MOVER_DAYS = 60;

    /**
     * @return array<string, mixed>
     */
    public static function data(?string $range = null): array
    {
        $range = array_key_exists((string) $range, self::RANGES) ? $range : self::DEFAULT_RANGE;
        $period = self::period($range);

        $current = self::summary($period['from'], $period['to']);
        $previous = self::summary($period['prevFrom'], $period['prevTo']);

        return [
            'range' => $range,
            'period' => $period,
            'now' => self::needsAction(),
            'current' => $current,
            'previous' => $previous,
            'deltas' => [
                'sales' => self::change($current['sales'], $previous['sales']),
                'orders' => self::change($current['orders'], $previous['orders']),
                'aov' => self::change($current['aov'], $previous['aov']),
                'profit' => self::change($current['profit'], $previous['profit']),
            ],
            'funnel' => self::funnel($period['from'], $period['to']),
            'chart' => self::dailySales($range, $period),
            'topProducts' => $current['topProducts'],
            'categories' => $current['categories'],
            'inventory' => self::inventory(),
            'recentOrders' => Order::query()->latest('id')->limit(6)->get(),
        ];
    }

    /**
     * The selected window and the one it is compared with. "Today" compares
     * with the same hours yesterday, so a morning check isn't measured
     * against a whole day.
     *
     * @return array{from: Carbon, to: Carbon, prevFrom: Carbon, prevTo: Carbon, label: string, compare: string}
     */
    public static function period(string $range): array
    {
        $to = now();

        [$from, $prevFrom, $prevTo, $compare] = match ($range) {
            'today' => [
                $to->copy()->startOfDay(),
                $to->copy()->subDay()->startOfDay(),
                $to->copy()->subDay(),
                'same time yesterday',
            ],
            '7d' => [
                $to->copy()->subDays(6)->startOfDay(),
                $to->copy()->subDays(13)->startOfDay(),
                $to->copy()->subDays(7),
                'previous 7 days',
            ],
            'month' => [
                $to->copy()->startOfMonth(),
                $to->copy()->subMonthNoOverflow()->startOfMonth(),
                $to->copy()->subMonthNoOverflow(),
                'same days last month',
            ],
            default => [
                $to->copy()->subDays(29)->startOfDay(),
                $to->copy()->subDays(59)->startOfDay(),
                $to->copy()->subDays(30),
                'previous 30 days',
            ],
        };

        return [
            'from' => $from,
            'to' => $to,
            'prevFrom' => $prevFrom,
            'prevTo' => $prevTo,
            'label' => self::RANGES[$range],
            'compare' => $compare,
        ];
    }

    /**
     * Orders that are waiting on the admin right now, whatever the range.
     *
     * @return array<string, int>
     */
    public static function needsAction(): array
    {
        $awaitingPayment = Order::query()
            ->where('status', Order::STATUS_PENDING_PAYMENT)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->count();

        return [
            'awaitingPayment' => $awaitingPayment,
            'toPack' => Order::query()->whereIn('status', [Order::STATUS_PAID, Order::STATUS_PROCESSING])->count(),
            'toSend' => Order::query()->where('status', Order::STATUS_PACKED)->count(),
            'outForDelivery' => Order::query()->where('status', Order::STATUS_SHIPPED)->count(),
        ];
    }

    /**
     * Sales, orders, average order, profit, discounts and what sold, for a window.
     *
     * @return array<string, mixed>
     */
    public static function summary(Carbon $from, Carbon $to): array
    {
        $orders = self::sold($from, $to)->get(['id', 'customer_id', 'total', 'subtotal', 'discount_amount', 'points_discount']);
        $ids = $orders->pluck('id');

        $items = $ids->isEmpty()
            ? collect()
            : OrderItem::query()
                ->whereIn('order_items.order_id', $ids)
                ->leftJoin('products', 'products.id', '=', 'order_items.product_id')
                ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
                ->get([
                    'order_items.product_id',
                    'order_items.product_name',
                    'order_items.quantity',
                    'order_items.subtotal',
                    'products.cost_price',
                    'categories.name as category_name',
                ]);

        $sales = (float) $orders->sum('total');
        $count = $orders->count();
        $discounts = (float) $orders->sum('discount_amount') + (float) $orders->sum('points_discount');

        // Profit only counts items that have a cost on the product. Discounts
        // are shared out by how much of the item sales those items make up.
        $itemSales = (float) $items->sum('subtotal');
        $costed = $items->filter(fn ($i) => (float) $i->cost_price > 0);
        $costedSales = (float) $costed->sum('subtotal');
        $costedCost = (float) $costed->sum(fn ($i) => (float) $i->cost_price * (int) $i->quantity);
        $discountShare = $itemSales > 0 ? $discounts * ($costedSales / $itemSales) : 0;
        $profit = $costed->isEmpty() ? null : round($costedSales - $costedCost - $discountShare, 2);

        $topProducts = $items
            ->groupBy('product_id')
            ->map(fn (Collection $rows) => [
                'id' => $rows->first()->product_id,
                'name' => $rows->first()->product_name,
                'quantity' => (int) $rows->sum('quantity'),
                'sales' => (float) $rows->sum('subtotal'),
            ])
            ->sortByDesc('sales')
            ->take(5)
            ->values();

        $categories = $items
            ->groupBy(fn ($i) => $i->category_name ?? 'Uncategorized')
            ->map(fn (Collection $rows, string $name) => [
                'name' => $name,
                'quantity' => (int) $rows->sum('quantity'),
                'sales' => (float) $rows->sum('subtotal'),
            ])
            ->sortByDesc('sales')
            ->values();

        $buyers = $orders->pluck('customer_id')->unique();
        $returning = $buyers->isEmpty()
            ? 0
            : Order::query()
                ->whereIn('status', self::SOLD_STATUSES)
                ->whereIn('customer_id', $buyers)
                ->whereRaw('COALESCE(paid_at, created_at) < ?', [$from->toDateTimeString()])
                ->distinct()
                ->count('customer_id');

        return [
            'sales' => $sales,
            'orders' => $count,
            'aov' => $count > 0 ? round($sales / $count, 2) : 0.0,
            'profit' => $profit,
            'margin' => $profit !== null && $costedSales > 0 ? $profit / $costedSales : null,
            'itemsSold' => (int) $items->sum('quantity'),
            'itemsWithoutCost' => (int) $items->filter(fn ($i) => (float) $i->cost_price <= 0)->sum('quantity'),
            'discounts' => $discounts,
            'buyers' => $buyers->count(),
            'returningBuyers' => $returning,
            'topProducts' => $topProducts,
            'categories' => $categories,
        ];
    }

    /**
     * What happened to the orders placed in a window: how many got paid,
     * how many were lost to an expired payment window or a cancellation.
     *
     * @return array<string, int|float|null>
     */
    public static function funnel(Carbon $from, Carbon $to): array
    {
        $placed = Order::query()->whereBetween('created_at', [$from, $to]);

        $total = (clone $placed)->count();
        $paid = (clone $placed)->where(fn ($q) => $q->whereNotNull('paid_at')->orWhereIn('status', self::SOLD_STATUSES))->count();
        $waiting = (clone $placed)->where('status', Order::STATUS_PENDING_PAYMENT)->count();
        $expired = (clone $placed)->where('status', Order::STATUS_EXPIRED)->count();
        $cancelled = (clone $placed)->where('status', Order::STATUS_CANCELLED)->count();
        $decided = $total - $waiting;

        return [
            'placed' => $total,
            'paid' => $paid,
            'waiting' => $waiting,
            'expired' => $expired,
            'cancelled' => $cancelled,
            'paymentRate' => $decided > 0 ? $paid / $decided : null,
        ];
    }

    /**
     * One bar per day. Short ranges still show a week so there is a shape to read.
     *
     * @param  array<string, mixed>  $period
     * @return array{days: list<array{date: string, label: string, short: string, sales: float, orders: int, current: bool}>, max: float}
     */
    public static function dailySales(string $range, array $period): array
    {
        $to = $period['to']->copy();
        $from = $range === 'today' ? $to->copy()->subDays(6)->startOfDay() : $period['from']->copy();

        $byDay = self::sold($from, $to)
            ->get(['total', 'paid_at', 'created_at'])
            ->groupBy(fn (Order $o) => ($o->paid_at ?? $o->created_at)->toDateString());

        $days = [];
        for ($day = $from->copy()->startOfDay(); $day->lte($to); $day->addDay()) {
            $key = $day->toDateString();
            $rows = $byDay->get($key, collect());
            $days[] = [
                'date' => $key,
                'label' => $day->format('D, M j'),
                'short' => $day->format('j'),
                'sales' => (float) $rows->sum('total'),
                'orders' => $rows->count(),
                'current' => $day->gte($period['from']->copy()->startOfDay()),
            ];
        }

        return [
            'days' => $days,
            'max' => (float) max(array_column($days, 'sales') ?: [0]),
        ];
    }

    /**
     * Stock on hand and what it is worth, plus the money held in customers' points.
     *
     * @return array<string, mixed>
     */
    public static function inventory(): array
    {
        $products = Product::query()->published()->withReservedQuantity()->get();

        $inStock = $products->filter(fn (Product $p) => $p->getAvailableQuantityForAdmin() > 0);
        $units = (int) $inStock->sum(fn (Product $p) => $p->getAvailableQuantityForAdmin());
        $retailValue = (float) $inStock->sum(fn (Product $p) => $p->getAvailableQuantityForAdmin() * (float) $p->price);

        $lowStock = $products
            ->filter(fn (Product $p) => $p->getAvailableQuantityForAdmin() <= 1)
            ->sortBy(fn (Product $p) => $p->getAvailableQuantityForAdmin())
            ->take(5)
            ->values();

        $since = now()->subDays(self::SLOW_MOVER_DAYS);
        $recentlySold = OrderItem::query()
            ->whereHas('order', fn (Builder $q) => $q->whereIn('status', self::SOLD_STATUSES)->where('created_at', '>=', $since))
            ->distinct()
            ->pluck('product_id');

        $slowMovers = $inStock
            ->filter(fn (Product $p) => $p->created_at !== null && $p->created_at->lt($since))
            ->reject(fn (Product $p) => $recentlySold->contains($p->id));

        $points = max(0.0, round((float) LoyaltyTransaction::query()->sum('points'), 2));

        return [
            'live' => $products->count(),
            'inStock' => $inStock->count(),
            'soldOut' => $products->count() - $inStock->count(),
            'units' => $units,
            'retailValue' => $retailValue,
            'lowStock' => $lowStock,
            'slowMovers' => $slowMovers->count(),
            'slowMoverValue' => (float) $slowMovers->sum(fn (Product $p) => $p->getAvailableQuantityForAdmin() * (float) $p->price),
            'pointsOutstanding' => $points,
            'pointsValue' => $points * Store::loyaltyPointValue(),
        ];
    }

    /**
     * Change against the previous window as a fraction (0.25 = up 25%).
     * Null when there is nothing to compare with.
     */
    public static function change(int|float|null $current, int|float|null $previous): ?float
    {
        if ($current === null || $previous === null || (float) $previous == 0.0) {
            return null;
        }

        return ((float) $current - (float) $previous) / abs((float) $previous);
    }

    /**
     * Short peso amount for tiles and axis labels: ₱950, ₱12.4K, ₱1.2M.
     */
    public static function compactMoney(float $value): string
    {
        $abs = abs($value);
        $sign = $value < 0 ? '-' : '';

        return match (true) {
            $abs >= 1_000_000 => $sign.'₱'.rtrim(rtrim(number_format($abs / 1_000_000, 1), '0'), '.').'M',
            $abs >= 10_000 => $sign.'₱'.rtrim(rtrim(number_format($abs / 1_000, 1), '0'), '.').'K',
            default => $sign.'₱'.number_format($abs, 0),
        };
    }

    private static function sold(Carbon $from, Carbon $to): Builder
    {
        return Order::query()
            ->whereIn('status', self::SOLD_STATUSES)
            ->where('payment_status', '!=', 'refunded')
            ->whereRaw('COALESCE(paid_at, created_at) >= ?', [$from->toDateTimeString()])
            ->whereRaw('COALESCE(paid_at, created_at) <= ?', [$to->toDateTimeString()]);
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
