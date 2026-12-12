<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change to a customer's rewards points. The balance is the sum of points.
 */
class LoyaltyTransaction extends Model
{
    use CrudTrait;

    public const TYPE_EARN = 'earn';
    public const TYPE_REDEEM = 'redeem';
    public const TYPE_REFUND = 'refund';
    public const TYPE_REVERSE = 'reverse';
    public const TYPE_ADJUST = 'adjust';

    public const TYPE_LABELS = [
        self::TYPE_EARN => 'Earned',
        self::TYPE_REDEEM => 'Used at checkout',
        self::TYPE_REFUND => 'Points returned (order not completed)',
        self::TYPE_REVERSE => 'Earned points taken back (order not completed)',
        self::TYPE_ADJUST => 'Adjusted by the shop',
    ];

    protected $fillable = ['user_id', 'order_id', 'type', 'points', 'note'];

    protected function casts(): array
    {
        return ['points' => 'float'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[$this->type] ?? ucfirst((string) $this->type);
    }

    public function pointsForAdmin(): string
    {
        return ($this->points > 0 ? '+' : ($this->points < 0 ? '−' : '')).\App\Support\Store::points(abs($this->points));
    }

    public function customerForAdmin(): string
    {
        return $this->user ? "{$this->user->name} ({$this->user->email})" : '—';
    }

    public function orderNumberForAdmin(): string
    {
        return $this->order?->order_number ?? '';
    }

    public function balanceForAdmin(): string
    {
        return $this->user ? \App\Support\Store::points($this->user->loyaltyBalance()) : '';
    }
}
