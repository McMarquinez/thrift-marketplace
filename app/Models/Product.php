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
        ];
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

        return $cover ? ProductImage::urlFor($cover->path) : null;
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
