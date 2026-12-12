<?php

namespace App\Support;

use App\Models\Order;
use App\Models\Setting;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Single place to read storefront identity and admin-editable settings.
 *
 * Admin → Settings keys understood here:
 *   store_name, store_tagline, free_delivery_areas, pickup_location,
 *   store_contact, shipping_fee, gcash_number, gcash_account_name, gcash_qr_path (uploaded in
 *   Admin → Payment settings), gcash_qr_url (fallback link),
 *   addon_max_price, loyalty_enabled, loyalty_points_per_100,
 *   loyalty_point_value, loyalty_max_redeem_percent, contact_daily_limit,
 *   business_name, business_address, store_email, return_window_days,
 *   payment_window_minutes, sold_visible_days
 */
class Store
{
    public const DELIVERY_LOCAL = 'local_delivery';
    public const DELIVERY_PICKUP = 'pickup';
    public const DELIVERY_SHIPPING = 'shipping';

    private const CACHE_BINDING = 'store.settings';

    public static function setting(string $key, mixed $default = null): mixed
    {
        // Cached on the container so it lives for one request (and one test) only.
        if (! app()->bound(self::CACHE_BINDING)) {
            try {
                $settings = Schema::hasTable('settings')
                    ? Setting::query()->pluck('value', 'key')->all()
                    : [];
            } catch (Throwable) {
                $settings = [];
            }

            app()->instance(self::CACHE_BINDING, $settings);
        }

        $value = app(self::CACHE_BINDING)[$key] ?? null;

        return ($value === null || $value === '') ? $default : $value;
    }

    public static function flush(): void
    {
        app()->forgetInstance(self::CACHE_BINDING);
    }

    public static function name(): string
    {
        return (string) self::setting('store_name', config('store.name'));
    }

    /**
     * Peso amount for display: "₱1,299" or "₱99.50".
     */
    public static function money(float $amount): string
    {
        $decimals = fmod($amount, 1.0) == 0.0 ? 0 : 2;

        return '₱'.number_format($amount, $decimals);
    }

    public static function shippingFee(): float
    {
        $raw = self::setting('shipping_fee', 0);

        return is_numeric($raw) ? max(0, (float) $raw) : 0.0;
    }

    public static function loyaltyEnabled(): bool
    {
        $raw = self::setting('loyalty_enabled', config('store.loyalty.enabled'));

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? (bool) $raw;
    }

    public static function loyaltyPointsPer100(): float
    {
        return self::nonNegative(self::setting('loyalty_points_per_100', config('store.loyalty.points_per_100')));
    }

    /** "1.5", "12", "1,234.25": points with up to 2 decimals, no trailing zeros. */
    public static function points(float|int|string|null $points): string
    {
        $formatted = number_format(round((float) $points, 2), 2);

        return rtrim(rtrim($formatted, '0'), '.');
    }

    public static function loyaltyPointValue(): float
    {
        return self::nonNegative(self::setting('loyalty_point_value', config('store.loyalty.point_value')));
    }

    public static function loyaltyMaxRedeemPercent(): float
    {
        return min(100.0, self::nonNegative(self::setting('loyalty_max_redeem_percent', config('store.loyalty.max_redeem_percent'))));
    }

    private static function nonNegative(mixed $raw): float
    {
        return is_numeric($raw) ? max(0, (float) $raw) : 0.0;
    }

    /**
     * Contact Us messages one customer may send in 24 hours. 0 means no limit.
     */
    public static function contactDailyLimit(): int
    {
        $raw = self::setting('contact_daily_limit', config('store.contact_daily_limit'));

        return is_numeric($raw) ? max(0, (int) $raw) : 0;
    }

    /**
     * Highest price of an item suggested as a cart add-on. 0 means no cap.
     */
    public static function addOnMaxPrice(): float
    {
        $raw = self::setting('addon_max_price', config('store.addon_max_price'));

        return is_numeric($raw) ? max(0, (float) $raw) : 0.0;
    }

    /**
     * Days a sold-out item stays visible in the shop. 0 means always.
     */
    public static function soldVisibleDays(): int
    {
        $raw = self::setting('sold_visible_days', config('store.sold_visible_days'));

        return is_numeric($raw) ? max(0, (int) $raw) : 14;
    }

    /**
     * Minutes a buyer has to pay before an unpaid order is cancelled.
     */
    public static function paymentWindowMinutes(): int
    {
        $raw = self::setting('payment_window_minutes', 30);

        return is_numeric($raw) ? max(1, (int) $raw) : 30;
    }

    /**
     * Days after delivery to report a wrong, damaged or not-as-described item.
     */
    public static function returnWindowDays(): int
    {
        $raw = self::setting('return_window_days', config('store.return_window_days'));

        return is_numeric($raw) ? max(1, (int) $raw) : 3;
    }

    /**
     * Delivery fee charged for a delivery method. Local delivery and pickup are free.
     */
    public static function deliveryFee(string $method): float
    {
        return $method === self::DELIVERY_SHIPPING ? self::shippingFee() : 0.0;
    }

    /**
     * @return array<int, string>
     */
    public static function deliveryMethods(): array
    {
        return [self::DELIVERY_LOCAL, self::DELIVERY_PICKUP, self::DELIVERY_SHIPPING];
    }

    /**
     * Payment methods allowed for a delivery method: cash is only collected
     * by hand (local delivery or pickup); courier orders are paid by GCash first.
     *
     * @return array<int, string>
     */
    public static function paymentMethodsFor(string $deliveryMethod): array
    {
        return $deliveryMethod === self::DELIVERY_SHIPPING
            ? [Order::PAYMENT_GCASH]
            : [Order::PAYMENT_COD, Order::PAYMENT_GCASH];
    }

    public static function paymentLabel(?string $method, ?string $deliveryMethod = null): string
    {
        return match ($method) {
            Order::PAYMENT_COD => $deliveryMethod === self::DELIVERY_PICKUP ? 'Cash on pickup' : 'Cash on delivery',
            Order::PAYMENT_GCASH => 'GCash',
            null, '' => '—',
            default => ucfirst(str_replace('_', ' ', $method)),
        };
    }

    /**
     * The GCash QR shown to customers: the image uploaded in Payment settings,
     * or a pasted link (older `gcash_qr_url` setting).
     */
    public static function gcashQrUrl(): ?string
    {
        $path = self::setting('gcash_qr_path');
        if (is_string($path) && $path !== '') {
            return Storage::disk('public')->url($path);
        }

        $url = self::setting('gcash_qr_url');

        return is_string($url) && $url !== '' ? $url : null;
    }

    /**
     * Everything the storefront views need, shared as `$store`.
     *
     * @return array<string, mixed>
     */
    public static function viewData(): array
    {
        return [
            'name' => self::name(),
            'tagline' => (string) self::setting('store_tagline', config('store.tagline')),
            'mark' => (string) config('store.short_mark'),
            'freeDeliveryAreas' => (string) self::setting('free_delivery_areas', config('store.free_delivery_areas')),
            'pickupLocation' => (string) self::setting('pickup_location', config('store.pickup_location')),
            'contact' => (string) self::setting('store_contact', config('store.contact')),
            'shippingFee' => self::shippingFee(),
            'gcashNumber' => (string) self::setting('gcash_number', '09XXXXXXXXX'),
            'gcashAccountName' => (string) self::setting('gcash_account_name', self::name()),
            'gcashQrUrl' => self::gcashQrUrl(),
            'loyaltyEnabled' => self::loyaltyEnabled(),
            'loyaltyPointsPer100' => self::loyaltyPointsPer100(),
            'loyaltyPointValue' => self::loyaltyPointValue(),
            'loyaltyMaxRedeemPercent' => self::loyaltyMaxRedeemPercent(),
            'businessName' => (string) self::setting('business_name', config('store.business_name')),
            'businessAddress' => (string) self::setting('business_address', config('store.business_address')),
            'email' => (string) self::setting('store_email', config('store.email')),
            'paymentWindowMinutes' => self::paymentWindowMinutes(),
            'returnWindowDays' => self::returnWindowDays(),
            'soldVisibleDays' => self::soldVisibleDays(),
            'policiesUpdated' => \Illuminate\Support\Carbon::parse(config('store.policies_updated'))->format('F j, Y'),
        ];
    }
}
