<?php

namespace App\Services;

use App\Models\Promotion;
use App\Support\Store;

/**
 * Picks the promotion for a cart and works out its discount.
 *
 * One promotion per order: the best of the live automatic promotions and the
 * code the customer typed (if any). Prices always come from the server.
 */
class PromotionService
{
    /**
     * @param array<int, array{category_id: int|null, subtotal: float}> $lines
     * @param ?int $userId    signed-in customer, for the per-customer limit
     * @param ?string $email   customer email, for the per-customer limit (guest checkout)
     * @return array{promotion: ?Promotion, discount: float, code_error: ?string, notice: ?string}
     */
    public function resolve(
        array $lines,
        float $shippingFee,
        ?string $code,
        bool $lock = false,
        ?int $userId = null,
        ?string $email = null,
    ): array {
        $subtotal = round(array_sum(array_column($lines, 'subtotal')), 2);
        $code = strtoupper(trim((string) $code));

        $candidates = [];

        $automatic = Promotion::query()->live()->automatic()->with('category');
        if ($lock) {
            $automatic->lockForUpdate();
        }
        foreach ($automatic->get() as $promotion) {
            if ($this->ineligibleReason($promotion, $lines, $subtotal, $shippingFee, $userId, $email) === null) {
                $candidates[] = $promotion;
            }
        }

        $codePromotion = null;
        $codeError = null;

        if ($code !== '') {
            $query = Promotion::query()->live()->where('code', $code)->with('category');
            if ($lock) {
                $query->lockForUpdate();
            }
            $codePromotion = $query->first();

            if (! $codePromotion) {
                $codeError = "The code {$code} isn't valid or has ended.";
            } elseif (($reason = $this->ineligibleReason($codePromotion, $lines, $subtotal, $shippingFee, $userId, $email)) !== null) {
                $codeError = $reason;
                $codePromotion = null;
            } else {
                $candidates[] = $codePromotion;
            }
        }

        $best = null;
        $bestDiscount = 0.0;
        foreach ($candidates as $promotion) {
            $discount = $this->discountFor($promotion, $lines, $subtotal, $shippingFee);
            // On a tie, prefer the code the customer typed.
            if ($discount > $bestDiscount || ($discount === $bestDiscount && $promotion === $codePromotion && $discount > 0)) {
                $best = $promotion;
                $bestDiscount = $discount;
            }
        }

        $notice = null;
        if ($codePromotion !== null && $best !== null && $best !== $codePromotion) {
            $notice = "{$best->name} saves you more than {$codePromotion->code}, so we applied it instead.";
        }

        return [
            'promotion' => $best,
            'discount' => $bestDiscount,
            'code_error' => $codeError,
            'notice' => $notice,
        ];
    }

    /**
     * @param array<int, array{category_id: int|null, subtotal: float}> $lines
     */
    public function ineligibleReason(
        Promotion $promotion,
        array $lines,
        float $subtotal,
        float $shippingFee,
        ?int $userId = null,
        ?string $email = null,
    ): ?string {
        $name = $promotion->code ?? $promotion->name;

        if ($promotion->min_subtotal !== null && $subtotal < (float) $promotion->min_subtotal) {
            return 'Spend '.Store::money((float) $promotion->min_subtotal)." or more to use {$name}.";
        }

        if ($promotion->type === Promotion::TYPE_FREE_SHIPPING) {
            if ($shippingFee <= 0) {
                return "{$name} gives free shipping, so it only applies when you choose to ship outside our area.";
            }
        } elseif ($this->eligibleBase($promotion, $lines) <= 0) {
            return "{$name} only applies to ".($promotion->category?->name ?? 'selected').' items.';
        }

        if (! $promotion->hasUsesLeft()) {
            return "{$name} has been fully used.";
        }

        if (! $promotion->hasUsesLeftFor($userId, $email)) {
            return $promotion->per_customer_limit === 1
                ? "You've already used {$name}. It can be used once per customer."
                : "You've already used {$name} the most times allowed ({$promotion->per_customer_limit} per customer).";
        }

        return null;
    }

    /**
     * @param array<int, array{category_id: int|null, subtotal: float}> $lines
     */
    public function discountFor(Promotion $promotion, array $lines, float $subtotal, float $shippingFee): float
    {
        $base = $this->eligibleBase($promotion, $lines);

        $discount = match ($promotion->type) {
            Promotion::TYPE_PERCENT => $base * min(100, max(0, (float) $promotion->value)) / 100,
            Promotion::TYPE_FIXED => min(max(0, (float) $promotion->value), $base),
            Promotion::TYPE_FREE_SHIPPING => $shippingFee,
            default => 0.0,
        };

        return round(max(0, $discount), 2);
    }

    /**
     * @param array<int, array{category_id: int|null, subtotal: float}> $lines
     */
    private function eligibleBase(Promotion $promotion, array $lines): float
    {
        $total = 0.0;
        foreach ($lines as $line) {
            if ($promotion->category_id === null || (int) $line['category_id'] === (int) $promotion->category_id) {
                $total += (float) $line['subtotal'];
            }
        }

        return round($total, 2);
    }
}
