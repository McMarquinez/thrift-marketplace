<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A "new drop" announcement sent from the admin to every active subscriber.
 */
class DropAlert extends Model
{
    protected $fillable = [
        'subject',
        'message',
        'product_ids',
        'recipients',
        'sent_by',
    ];

    protected function casts(): array
    {
        return [
            'product_ids' => 'array',
            'recipients' => 'integer',
        ];
    }

    /**
     * The featured products, in the order they were picked.
     *
     * @return Collection<int, Product>
     */
    public function products(): Collection
    {
        $ids = array_map('intval', (array) ($this->product_ids ?? []));
        if ($ids === []) {
            return new Collection();
        }

        $products = Product::query()->with('images')->whereIn('id', $ids)->get()->keyBy('id');

        return new Collection(array_values(array_filter(array_map(fn ($id) => $products->get($id), $ids))));
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
