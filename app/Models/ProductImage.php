<?php

namespace App\Models;

use Backpack\CRUD\app\Models\Traits\CrudTrait;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class ProductImage extends Model
{
    use CrudTrait;
    use HasFactory;

    protected $fillable = [
        'product_id',
        'path',
        'sizes',
        'crop',
        'alt_text',
        'sort_order',
        'is_primary',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_primary' => 'boolean',
            'sizes' => 'array',
            'crop' => 'array',
        ];
    }

    /**
     * Stored paths are relative to the public disk; full URLs are passed through.
     */
    public static function urlFor(string $path): string
    {
        return \Illuminate\Support\Str::startsWith($path, ['http://', 'https://', '//', '/'])
            ? $path
            : \Illuminate\Support\Facades\Storage::disk('public')->url($path);
    }

    public function url(): string
    {
        return self::urlFor($this->path);
    }

    /**
     * Path of a smaller copy ("card": 600px square, "square": 1000px square,
     * "medium": 1000px uncropped), or the full photo when that copy hasn't
     * been made (e.g. photos linked by URL). Photos made before the square
     * copy existed use their medium copy until `photos:sizes` is run.
     */
    public function sizePath(string $size): string
    {
        $path = $this->sizes[$size] ?? null;
        if ((! is_string($path) || $path === '') && $size === 'square') {
            return $this->sizePath('medium');
        }

        return is_string($path) && $path !== '' ? $path : $this->path;
    }

    public function sizeUrl(string $size): string
    {
        return self::urlFor($this->sizePath($size));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
