<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Product extends Model
{
    use CrudTrait;
    use HasFactory;
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_ARCHIVED = 'archived';

    /**
     * Customer-facing labels. Keys are stored in the database.
     */
    public const CONDITIONS = [
        'new' => 'Sealed / brand new',
        'like_new' => 'Opened, never used',
        'very_good' => 'Tried once for review',
        'good' => 'Lightly used',
        'fair' => 'Used, with flaws noted',
    ];

    protected $fillable = [
        'sku',
        'name',
        'slug',
        'description',
        'short_description',
        'details',
        'price',
        'compare_at_price',
        'cost_price',
        'stock_quantity',
        'condition',
        'status',
        'category_id',
        'brand_id',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'stock_quantity' => 'integer',
            'details' => 'array',
            'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // New products go to the top of the shop's own order.
        static::creating(function (Product $product): void {
            if (! $product->isDirty('sort_order')) {
                $product->sort_order = (int) static::withTrashed()->min('sort_order') - 1;
            }
        });
    }

    /**
     * Saves the admin's order: the given ids first, in that order, then every
     * other product in the order it already had.
     *
     * @param  list<int>  $ids
     */
    public static function arrange(array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $rest = static::withTrashed()->whereNotIn('id', $ids)
            ->orderBy('sort_order')->orderByDesc('id')->pluck('id')->all();
        $known = static::withTrashed()->whereIn('id', $ids)->pluck('id')->all();
        $ids = array_values(array_intersect($ids, $known));

        DB::transaction(function () use ($ids, $rest): void {
            foreach ([...$ids, ...$rest] as $index => $id) {
                static::withTrashed()->whereKey($id)->toBase()->update(['sort_order' => $index + 1]);
            }
        });
    }

    /**
     * Quick-add detail names in the product form, with common values to tap.
     * Any other name can be typed; values are free text too.
     */
    public const DETAIL_PRESETS = [
        'Color' => ['Black', 'White', 'Gray', 'Beige', 'Brown', 'Red', 'Pink', 'Orange', 'Yellow', 'Green', 'Blue', 'Purple', 'Gold', 'Silver', 'Clear', 'Multicolor'],
        'Size' => ['XS', 'S', 'M', 'L', 'XL', 'XXL', 'Free size'],
        'Shade' => [],
        'Volume' => ['5 ml', '10 ml', '15 ml', '30 ml', '50 ml', '100 ml', '200 ml'],
        'Weight' => [],
        'Scent' => ['Unscented', 'Floral', 'Fruity', 'Fresh', 'Woody', 'Vanilla'],
        'Skin type' => ['All skin types', 'Dry', 'Oily', 'Combination', 'Sensitive'],
        'Material' => ['Cotton', 'Polyester', 'Leather', 'Plastic', 'Glass', 'Metal', 'Wood', 'Ceramic', 'Silicone'],
        'Model' => [],
        'Age range' => ['0-6 months', '6-12 months', '1-3 years', '3+ years'],
        'Expiry' => [],
        'Includes' => ['Box', 'Charger', 'Cable', 'Case', 'Manual'],
    ];

    /**
     * Details as clean {name, value} pairs, blanks dropped, in the order given.
     *
     * @return list<array{name: string, value: string}>
     */
    public function detailsList(): array
    {
        return self::normalizeDetails($this->details);
    }

    /**
     * @return list<array{name: string, value: string}>
     */
    public static function normalizeDetails(mixed $details): array
    {
        if (! is_array($details)) {
            return [];
        }

        $clean = [];
        foreach ($details as $detail) {
            if (! is_array($detail)) {
                continue;
            }
            $name = trim(preg_replace('/\s+/u', ' ', (string) ($detail['name'] ?? '')));
            $value = trim(preg_replace('/\s+/u', ' ', (string) ($detail['value'] ?? '')));
            if ($name === '' || $value === '') {
                continue;
            }
            $clean[] = ['name' => mb_substr($name, 0, 60), 'value' => mb_substr($value, 0, 255)];
        }

        return $clean;
    }

    /**
     * "Color: Red; Size: M" (the spreadsheet form).
     */
    public static function detailsToText(mixed $details): string
    {
        return implode('; ', array_map(fn ($d) => $d['name'].': '.$d['value'], self::normalizeDetails($details)));
    }

    /**
     * Reads "Color: Red; Size: M" (also one per line) back into pairs.
     * A part with no colon has no name, so it is skipped.
     *
     * @return list<array{name: string, value: string}>
     */
    public static function detailsFromText(string $text): array
    {
        $pairs = [];
        foreach (preg_split('/[;\r\n]+/', $text) as $part) {
            if (! str_contains($part, ':')) {
                continue;
            }
            [$name, $value] = explode(':', $part, 2);
            $pairs[] = ['name' => $name, 'value' => $value];
        }

        return self::normalizeDetails($pairs);
    }

    /**
     * Safe HTML for the description (falls back to the short description).
     */
    public function descriptionHtml(): string
    {
        return \App\Support\RichText::toHtml($this->description ?: $this->short_description);
    }

    /**
     * Next free SKU in the house format (TS-100013, ...): one past the highest
     * numbered "TS-" SKU, deleted products included so codes are never reused.
     */
    public static function nextSku(): string
    {
        $prefix = 'TS-';
        $highest = static::withTrashed()
            ->where('sku', 'like', $prefix.'%')
            ->pluck('sku')
            ->map(fn (string $sku) => substr($sku, strlen($prefix)))
            ->filter(fn (string $n) => ctype_digit($n))
            ->map(fn (string $n) => (int) $n)
            ->max();

        $next = max((int) $highest + 1, 100001);
        while (static::withTrashed()->where('sku', $prefix.$next)->exists()) {
            $next++;
        }

        return $prefix.$next;
    }

    /**
     * URL slug made from the name, with -2, -3 ... added until it is free.
     */
    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = \Illuminate\Support\Str::slug($name) ?: 'product';
        $slug = $base;
        $n = 2;
        while (static::withTrashed()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }

    public function conditionLabel(): string
    {
        return self::CONDITIONS[$this->condition] ?? ucfirst(str_replace('_', ' ', (string) $this->condition));
    }

    /**
     * Original retail price, only when it is actually higher than our price.
     */
    public function retailPrice(): ?float
    {
        $retail = $this->compare_at_price !== null ? (float) $this->compare_at_price : null;

        return ($retail !== null && $retail > (float) $this->price) ? $retail : null;
    }

    public function savingsAmount(): float
    {
        $retail = $this->retailPrice();

        return $retail === null ? 0.0 : round($retail - (float) $this->price, 2);
    }

    public function savingsPercent(): int
    {
        $retail = $this->retailPrice();

        return $retail === null || $retail <= 0 ? 0 : (int) floor(($retail - (float) $this->price) / $retail * 100);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Public URL of the cover photo (the primary one, else the first), or null.
     */
    public function coverImageUrl(): ?string
    {
        $cover = $this->coverImage();

        // The small square copy: this is a thumbnail everywhere it's used.
        return $cover?->sizeUrl('card');
    }

    /**
     * Admin list button: opens the shareable shop page (published products only).
     */
    public function shopLinkButton(): string
    {
        if ($this->status !== self::STATUS_PUBLISHED) {
            return '';
        }

        return '<a class="btn btn-sm btn-link" href="'.e(route('storefront.product', $this)).'" target="_blank" rel="noopener" title="Open the shop page to view or copy its link"><i class="la la-external-link-alt"></i> View in shop</a>';
    }

    /**
     * The cover photo (the primary one, else the first), or null.
     */
    public function coverImage(): ?ProductImage
    {
        $images = $this->relationLoaded('images') ? $this->images : $this->images()->get();

        return $images->firstWhere('is_primary', true) ?? $images->first();
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    public function scopeDraft(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_DRAFT);
    }

    public function scopeArchived(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ARCHIVED);
    }

    /**
     * Units held by unexpired pending-payment orders, correlated to products.id.
     */
    private static function reservedQuantitySubquery(): \Illuminate\Database\Query\Builder
    {
        return DB::table('order_items')
            ->selectRaw('COALESCE(SUM(order_items.quantity), 0)')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereColumn('order_items.product_id', 'products.id')
            ->where('orders.status', Order::STATUS_PENDING_PAYMENT)
            ->where(function ($subQuery) {
                $subQuery
                    ->whereNull('orders.expires_at')
                    ->orWhere('orders.expires_at', '>', now());
            });
    }

    public function scopeWithReservedQuantity(Builder $query): Builder
    {
        return $query->addSelect([
            'reserved_quantity' => self::reservedQuantitySubquery(),
        ]);
    }

    /**
     * Only products with at least one unit not reserved by a pending order.
     */
    public function scopeAvailable(Builder $query): Builder
    {
        $reserved = self::reservedQuantitySubquery();

        return $query->whereRaw('products.stock_quantity > ('.$reserved->toSql().')', $reserved->getBindings());
    }

    /**
     * Shop order: available first, then reserved (someone is paying), then sold.
     */
    public function scopeAvailableFirst(Builder $query): Builder
    {
        $reserved = self::reservedQuantitySubquery();

        return $query->orderByRaw(
            'CASE WHEN products.stock_quantity > ('.$reserved->toSql().') THEN 0 WHEN products.stock_quantity > 0 THEN 1 ELSE 2 END',
            $reserved->getBindings()
        );
    }

    /**
     * The admin's own order (Arrange products), newest first within a tie.
     */
    public function scopeShopOrder(Builder $query): Builder
    {
        return $query->orderBy('products.sort_order')->orderByDesc('products.id');
    }

    /**
     * Hide sold-out items a while after their last sale, so the shop shows
     * recent "you missed it" steals without filling up with old ones.
     * 0 days keeps sold items visible forever.
     */
    public function scopeVisibleInShop(Builder $query, int $soldVisibleDays): Builder
    {
        if ($soldVisibleDays <= 0) {
            return $query;
        }

        $since = now()->subDays($soldVisibleDays);
        $lastSale = self::lastSaleSubquery();

        return $query->where(function (Builder $q) use ($since, $lastSale): void {
            $q->where('products.stock_quantity', '>', 0)
                // Never sold through the shop (stock set to 0 by hand): go by the last edit.
                ->orWhereRaw('COALESCE(('.$lastSale->toSql().'), products.updated_at) >= ?', [...$lastSale->getBindings(), $since]);
        });
    }

    /**
     * When the product last sold: its latest paid order, correlated to products.id.
     */
    private static function lastSaleSubquery(): \Illuminate\Database\Query\Builder
    {
        return DB::table('order_items')
            ->selectRaw('MAX(COALESCE(orders.paid_at, orders.created_at))')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereColumn('order_items.product_id', 'products.id')
            ->whereIn('orders.status', [
                Order::STATUS_PAID,
                Order::STATUS_PROCESSING,
                Order::STATUS_PACKED,
                Order::STATUS_SHIPPED,
                Order::STATUS_COMPLETED,
            ]);
    }

    /**
     * "available", "reserved" (all units held by orders still waiting for
     * payment, so it may come back) or "sold" (none left).
     * Needs reserved_quantity loaded (withReservedQuantity / loadReservedQuantity).
     */
    public function availabilityState(): string
    {
        $stock = (int) $this->stock_quantity;
        $reserved = (int) ($this->attributes['reserved_quantity'] ?? 0);

        return match (true) {
            $stock <= 0 => 'sold',
            $stock - $reserved <= 0 => 'reserved',
            default => 'available',
        };
    }

    public function loadReservedQuantity(): self
    {
        $reserved = $this->orderItems()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.status', Order::STATUS_PENDING_PAYMENT)
            ->where(function ($subQuery) {
                $subQuery
                    ->whereNull('orders.expires_at')
                    ->orWhere('orders.expires_at', '>', now());
            })
            ->sum('order_items.quantity');

        $this->setAttribute('reserved_quantity', (int) $reserved);

        return $this;
    }

    public function getReservedQuantityForAdmin(): int
    {
        if (array_key_exists('reserved_quantity', $this->attributes)) {
            return (int) $this->attributes['reserved_quantity'];
        }

        $this->loadReservedQuantity();

        return (int) $this->getAttribute('reserved_quantity');
    }

    public function getAvailableQuantityForAdmin(): int
    {
        return max(0, (int) $this->stock_quantity - $this->getReservedQuantityForAdmin());
    }
}
