<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use CrudTrait;
    use HasFactory;

    public const STATUS_PENDING_PAYMENT = 'pending_payment';
    public const STATUS_PAID = 'paid';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_PACKED = 'packed';
    public const STATUS_SHIPPED = 'shipped';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_EXPIRED = 'expired';

    public const PAYMENT_GCASH = 'gcash';
    public const PAYMENT_COD = 'cod';

    public const CANCELLED_BY_CUSTOMER = 'customer';
    public const CANCELLED_BY_SHOP = 'shop';
    public const CANCELLED_BY_SYSTEM = 'system';

    /** Reasons a customer can pick when cancelling (key => label). */
    public const CUSTOMER_CANCEL_REASONS = [
        'changed_mind' => 'I changed my mind',
        'ordered_by_mistake' => 'I ordered by mistake',
        'change_items' => 'I want to change items or add more',
        'payment_problem' => 'I had trouble paying',
        'delivery_time' => 'Delivery or pickup time doesn\'t work for me',
        'other' => 'Other reason',
    ];

    protected $fillable = [
        'order_number',
        'customer_id',
        'user_id',
        'status',
        'subtotal',
        'shipping_fee',
        'discount_amount',
        'promotion_id',
        'promotion_code',
        'points_redeemed',
        'points_discount',
        'points_earned',
        'total',
        'payment_status',
        'payment_method',
        'shipping_status',
        'delivery_method',
        'customer_name',
        'customer_email',
        'customer_phone',
        'shipping_address',
        'notes',
        'expires_at',
        'paid_at',
        'cancelled_at',
        'cancelled_by',
        'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'shipping_fee' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'points_discount' => 'decimal:2',
            'points_redeemed' => 'float',
            'points_earned' => 'float',
            'total' => 'decimal:2',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Points follow the order: earned once paid, returned if it is cancelled,
        // expires, is refunded, or is deleted.
        static::updated(function (Order $order): void {
            if ($order->wasChanged(['status', 'payment_status'])) {
                app(\App\Services\LoyaltyService::class)->syncOrder($order);
            }
        });

        static::deleting(function (Order $order): void {
            app(\App\Services\LoyaltyService::class)->voidOrder($order, 'deleted');
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function shipment(): HasOne
    {
        return $this->hasOne(Shipment::class);
    }

    public function isCashOnDelivery(): bool
    {
        return $this->payment_method === self::PAYMENT_COD;
    }

    /** Admin: "Customer: I changed my mind", "Payment window passed", ... */
    public function closedReasonForAdmin(): string
    {
        if (! in_array($this->status, [self::STATUS_CANCELLED, self::STATUS_EXPIRED], true)) {
            return '';
        }

        $who = match ($this->cancelled_by) {
            self::CANCELLED_BY_CUSTOMER => 'Customer',
            self::CANCELLED_BY_SHOP => 'Shop',
            default => null,
        };
        $reason = $this->cancel_reason
            ?? ($this->status === self::STATUS_EXPIRED ? 'Payment window passed' : null);

        return trim(($who ? $who.($reason ? ': ' : '') : '').($reason ?? ''));
    }

    public function scopePendingPayment(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING_PAYMENT);
    }
}
