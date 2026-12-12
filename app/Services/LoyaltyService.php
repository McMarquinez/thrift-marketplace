<?php

namespace App\Services;

use App\Models\LoyaltyTransaction;
use App\Models\Order;
use App\Models\User;
use App\Support\Store;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Rewards points: earned on paid orders, spent as a discount at checkout,
 * returned when an order is cancelled or expires.
 */
class LoyaltyService
{
    /** Statuses where the customer has paid, so the order earns points. */
    public const EARNING_STATUSES = [
        Order::STATUS_PAID,
        Order::STATUS_PROCESSING,
        Order::STATUS_PACKED,
        Order::STATUS_SHIPPED,
        Order::STATUS_COMPLETED,
    ];

    public const VOID_STATUSES = [Order::STATUS_CANCELLED, Order::STATUS_EXPIRED];

    /** A refunded payment undoes the order's points even if its status stays "paid". */
    public const VOID_PAYMENT_STATUSES = ['refunded'];

    public function balance(User $user): float
    {
        return $user->loyaltyBalance();
    }

    /**
     * Points an amount spent on items earns (shipping does not earn), to the
     * hundredth of a point: ₱150 at 1 point per ₱100 earns 1.5 points.
     */
    public function pointsFor(float $amount): float
    {
        if (! Store::loyaltyEnabled() || $amount <= 0) {
            return 0.0;
        }

        return self::floorPoints($amount * Store::loyaltyPointsPer100() / 100);
    }

    /** Round down to 2 decimals (never give a fraction more than earned). */
    public static function floorPoints(float $points): float
    {
        return floor(round($points * 100, 4)) / 100;
    }

    public function valueOf(float $points): float
    {
        return round($points * Store::loyaltyPointValue(), 2);
    }

    /**
     * Most points this order can use: limited by the balance and by the
     * share of the item total (after promotions) points may cover.
     */
    public function maxRedeemable(float $balance, float $itemsAfterDiscount): float
    {
        $value = Store::loyaltyPointValue();
        if (! Store::loyaltyEnabled() || $balance <= 0 || $value <= 0 || $itemsAfterDiscount <= 0) {
            return 0.0;
        }

        $capPesos = $itemsAfterDiscount * Store::loyaltyMaxRedeemPercent() / 100;

        return max(0.0, min(self::floorPoints($balance), self::floorPoints($capPesos / $value)));
    }

    /**
     * Spend points on a new order. Call inside the order's transaction.
     *
     * @return array{points: float, discount: float}
     */
    public function redeemForOrder(User $user, Order $order, float $requested, float $itemsAfterDiscount): array
    {
        $requested = self::floorPoints($requested);
        if ($requested <= 0 || ! Store::loyaltyEnabled()) {
            return ['points' => 0.0, 'discount' => 0.0];
        }

        // Lock the customer so two checkouts can't spend the same points.
        User::query()->whereKey($user->id)->lockForUpdate()->first();

        $points = min($requested, $this->maxRedeemable($this->balance($user), $itemsAfterDiscount));
        if ($points <= 0) {
            return ['points' => 0.0, 'discount' => 0.0];
        }

        LoyaltyTransaction::query()->create([
            'user_id' => $user->id,
            'order_id' => $order->id,
            'type' => LoyaltyTransaction::TYPE_REDEEM,
            'points' => -$points,
            'note' => "Order {$order->order_number}",
        ]);

        return ['points' => $points, 'discount' => $this->valueOf($points)];
    }

    /**
     * Bring points in line with the order's status. Safe to call repeatedly.
     */
    public function syncOrder(Order $order): void
    {
        if ($order->user_id === null) {
            return;
        }

        if (in_array($order->status, self::VOID_STATUSES, true)
            || in_array($order->payment_status, self::VOID_PAYMENT_STATUSES, true)) {
            $this->voidOrder($order);
        } elseif (in_array($order->status, self::EARNING_STATUSES, true)
            // Cash orders are confirmed before they're paid; they earn once the cash is collected.
            && ! ($order->payment_method === Order::PAYMENT_COD && $order->payment_status !== 'paid')) {
            $this->earn($order);
        }
    }

    private function earn(Order $order): void
    {
        if (! Store::loyaltyEnabled() || $this->has($order, LoyaltyTransaction::TYPE_EARN)) {
            return;
        }

        $paidForItems = (float) $order->subtotal - (float) $order->discount_amount - (float) $order->points_discount;
        $points = $this->pointsFor($paidForItems);
        if ($points <= 0) {
            return;
        }

        if ($this->record($order, LoyaltyTransaction::TYPE_EARN, $points, "Order {$order->order_number}")) {
            Order::query()->whereKey($order->id)->update(['points_earned' => $points]);
            $order->points_earned = $points;
        }
    }

    /**
     * Give back the points the order spent and take back the points it earned.
     * Safe to call repeatedly.
     */
    public function voidOrder(Order $order, ?string $reason = null): void
    {
        if ($order->user_id === null) {
            return;
        }

        DB::transaction(function () use ($order, $reason) {
            $why = "Order {$order->order_number} ".($reason ?? $this->voidReason($order));

            if ((float) $order->points_redeemed > 0 && ! $this->has($order, LoyaltyTransaction::TYPE_REFUND)) {
                $this->record($order, LoyaltyTransaction::TYPE_REFUND, (float) $order->points_redeemed, $why);
            }

            $earned = (float) LoyaltyTransaction::query()
                ->where('order_id', $order->id)
                ->where('type', LoyaltyTransaction::TYPE_EARN)
                ->value('points');

            // Take back everything the order earned, even if it was already spent:
            // the balance can then dip below zero and new points fill the gap first.
            if ($earned > 0 && ! $this->has($order, LoyaltyTransaction::TYPE_REVERSE)) {
                $this->record($order, LoyaltyTransaction::TYPE_REVERSE, -$earned, $why);
            }
        });
    }

    private function voidReason(Order $order): string
    {
        return match (true) {
            in_array($order->status, self::VOID_STATUSES, true) => $order->status,
            in_array($order->payment_status, self::VOID_PAYMENT_STATUSES, true) => 'refunded',
            default => 'removed',
        };
    }

    private function has(Order $order, string $type): bool
    {
        return LoyaltyTransaction::query()->where('order_id', $order->id)->where('type', $type)->exists();
    }

    private function record(Order $order, string $type, float $points, string $note): bool
    {
        try {
            LoyaltyTransaction::query()->create([
                'user_id' => $order->user_id,
                'order_id' => $order->id,
                'type' => $type,
                'points' => $points,
                'note' => $note,
            ]);

            return true;
        } catch (QueryException) {
            // Unique (order_id, type): another request already recorded it.
            return false;
        }
    }
}
