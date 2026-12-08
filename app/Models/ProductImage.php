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
        'alt_text',
        'sort_order',
        'is_primary',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_primary' => 'boolean',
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

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
