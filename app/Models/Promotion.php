<?php

namespace App\Models;

use App\Support\Store;
use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A discount the shop runs. With a code, customers type it at checkout;
 * without one it applies automatically to every eligible cart.
 */
class Promotion extends Model
{
    use CrudTrait;

    public const TYPE_PERCENT = 'percent';
    public const TYPE_FIXED = 'fixed';
    public const TYPE_FREE_SHIPPING = 'free_shipping';

    public const TYPES = [
        self::TYPE_PERCENT => 'Percent off',
        self::TYPE_FIXED => 'Fixed amount off (₱)',
        self::TYPE_FREE_SHIPPING => 'Free shipping',
    ];

    protected $fillable = [
        'name',
        'code',
        'type',
        'value',
        'min_subtotal',
        'category_id',
        'starts_at',
        'ends_at',
        'usage_limit',
        'per_customer_limit',
        'is_active',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'min_subtotal' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'usage_limit' => 'integer',
            'per_customer_limit' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** Codes are stored trimmed and upper-case; blank means automatic. */
    public function setCodeAttribute(?string $value): void
    {
        $value = strtoupper(trim((string) $value));
        $this->attributes['code'] = $value === '' ? null : $value;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** Switched on and inside its date window. */
    public function scopeLive(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function scopeAutomatic(Builder $query): Builder
    {
        return $query->whereNull('code');
    }

    public function isAutomatic(): bool
    {
        return $this->code === null;
    }

    /**
     * Orders that count toward the usage limit: everything except cancelled,
     * expired, and unpaid orders whose payment window has passed.
     */
    public function usesCount(): int
    {
        return $this->countedOrders()->count();
    }

    public function hasUsesLeft(): bool
    {
        return $this->usage_limit === null || $this->usesCount() < $this->usage_limit;
    }

    /**
     * Uses by one customer: orders placed from their account, or (for guest
     * checkout) with their email. Same counting rules as usesCount().
     */
    public function usesCountFor(?int $userId, ?string $email): int
    {
        $email = strtolower(trim((string) $email));
        if ($userId === null && $email === '') {
            return 0;
        }

        return $this->countedOrders()
            ->where(function ($q) use ($userId, $email) {
                if ($userId !== null) {
                    $q->orWhere('user_id', $userId);
                }
                if ($email !== '') {
                    $q->orWhereRaw('LOWER(customer_email) = ?', [$email]);
                }
            })
            ->count();
    }

    public function hasUsesLeftFor(?int $userId, ?string $email): bool
    {
        return $this->per_customer_limit === null
            || $this->usesCountFor($userId, $email) < $this->per_customer_limit;
    }

    /** Orders that hold a use of this promotion. */
    private function countedOrders(): HasMany
    {
        return $this->orders()
            ->whereNotIn('status', [Order::STATUS_CANCELLED, Order::STATUS_EXPIRED])
            ->where(function ($q) {
                $q->where('status', '!=', Order::STATUS_PENDING_PAYMENT)
                    ->orWhereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            });
    }

    public function perCustomerForAdmin(): string
    {
        return $this->per_customer_limit === null ? 'No limit' : $this->per_customer_limit.' per customer';
    }

    /** Short customer-facing label: "20% off", "₱100 off", "Free shipping". */
    public function label(): string
    {
        $label = match ($this->type) {
            self::TYPE_PERCENT => rtrim(rtrim(number_format((float) $this->value, 2), '0'), '.').'% off',
            self::TYPE_FIXED => Store::money((float) $this->value).' off',
            self::TYPE_FREE_SHIPPING => 'Free shipping',
            default => 'Discount',
        };

        if ($this->category_id && $this->type !== self::TYPE_FREE_SHIPPING) {
            $label .= ' '.($this->category?->name ?? 'selected').' items';
        }

        return $label;
    }

    /** Admin list: "Automatic" for code-less promotions. */
    public function codeForAdmin(): string
    {
        return $this->code ?? 'Automatic';
    }

    public function usageForAdmin(): string
    {
        return $this->usesCount().($this->usage_limit !== null ? ' / '.$this->usage_limit : '');
    }

    public function statusForAdmin(): string
    {
        return match (true) {
            ! $this->is_active => 'Off',
            $this->starts_at !== null && $this->starts_at->isFuture() => 'Scheduled',
            $this->ends_at !== null && $this->ends_at->isPast() => 'Ended',
            ! $this->hasUsesLeft() => 'Used up',
            default => 'Running',
        };
    }
}
