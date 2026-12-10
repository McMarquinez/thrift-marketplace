<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * Someone who asked to hear about new drops ("Notify me").
 * Drop alerts are email only: no mobile numbers are collected or used.
 * Signing up again with the same email updates the entry and re-subscribes it.
 */
class DropSubscriber extends Model
{
    use CrudTrait;

    public const SOURCES = [
        'home' => 'Home page',
        'sold' => 'Sold item',
        'reserved' => 'Reserved item',
        'account' => 'Sign-up',
    ];

    protected $fillable = [
        'email',
        'user_id',
        'source',
        'product_id',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'unsubscribed_at' => 'datetime',
            'last_alerted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $subscriber): void {
            $subscriber->token ??= Str::random(48);
        });
    }

    /**
     * Add or re-activate a subscriber. Returns [subscriber, wasAlreadySubscribed].
     *
     * @return array{0: self, 1: bool}
     */
    public static function subscribe(string $email, array $attributes = []): array
    {
        $email = Str::lower(trim($email));
        $subscriber = self::query()->firstOrNew(['email' => $email]);
        $already = $subscriber->exists && $subscriber->unsubscribed_at === null;

        // Keep details already known; only fill what was given now.
        // Where they first signed up (source, product) never changes.
        $given = array_filter($attributes, fn ($value) => $value !== null && $value !== '');
        if ($subscriber->exists) {
            unset($given['source'], $given['product_id']);
        }
        $subscriber->fill($given);
        $subscriber->source ??= 'home';
        $subscriber->unsubscribed_at = null;
        $subscriber->save();

        return [$subscriber, $already];
    }

    public function unsubscribe(): void
    {
        if ($this->unsubscribed_at === null) {
            $this->forceFill(['unsubscribed_at' => now()])->save();
        }
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('unsubscribed_at');
    }

    public function isActive(): bool
    {
        return $this->unsubscribed_at === null;
    }

    public function unsubscribeUrl(): string
    {
        return route('drop-alerts.unsubscribe', $this->token);
    }

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source] ?? Str::headline((string) $this->source);
    }

    public function statusForAdmin(): string
    {
        return $this->isActive()
            ? '<span class="badge bg-success-lt">Subscribed</span>'
            : '<span class="badge bg-secondary-lt" title="'.e($this->unsubscribed_at?->format('M j, Y g:i A')).'">Unsubscribed</span>';
    }

    public function sourceForAdmin(): string
    {
        $label = e($this->sourceLabel());

        return $this->product
            ? $label.'<div class="text-muted small">'.e($this->product->name).'</div>'
            : $label;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
