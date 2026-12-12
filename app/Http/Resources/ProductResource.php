<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $primaryImage = $this->images->firstWhere('is_primary', true) ?? $this->images->first();

        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'short_description' => $this->short_description,
            // Safe HTML (rich text, or plain text turned into paragraphs).
            'description_html' => $this->resource->descriptionHtml(),
            'details' => $this->resource->detailsList(),
            'price' => (float) $this->price,
            'compare_at_price' => $this->compare_at_price !== null ? (float) $this->compare_at_price : null,
            'retail_price' => $this->retailPrice(),
            'savings_amount' => $this->savingsAmount(),
            'savings_percent' => $this->savingsPercent(),
            'stock_quantity' => (int) $this->stock_quantity,
            'reserved_quantity' => (int) ($this->reserved_quantity ?? 0),
            'available_quantity' => max(0, (int) $this->stock_quantity - (int) ($this->reserved_quantity ?? 0)),
            // available | reserved (held by an unpaid order, may come back) | sold
            'availability' => $this->resource->availabilityState(),
            'condition' => $this->condition,
            'condition_label' => $this->conditionLabel(),
            'status' => $this->status,
            'category' => $this->whenLoaded('category', fn () => [
                'id' => $this->category?->id,
                'name' => $this->category?->name,
                'slug' => $this->category?->slug,
            ]),
            'brand' => $this->whenLoaded('brand', fn () => [
                'id' => $this->brand?->id,
                'name' => $this->brand?->name,
                'slug' => $this->brand?->slug,
            ]),
            'primary_image' => $primaryImage ? [
                'id' => $primaryImage->id,
                'path' => $primaryImage->path,
                'card_path' => $primaryImage->sizePath('card'),
                'square_path' => $primaryImage->sizePath('square'),
                'medium_path' => $primaryImage->sizePath('medium'),
                'alt_text' => $primaryImage->alt_text,
            ] : null,
            'images' => $this->whenLoaded('images', fn () => $this->images->map(fn ($image) => [
                'id' => $image->id,
                'path' => $image->path,
                'card_path' => $image->sizePath('card'),
                'square_path' => $image->sizePath('square'),
                'medium_path' => $image->sizePath('medium'),
                'alt_text' => $image->alt_text,
                'sort_order' => (int) $image->sort_order,
                'is_primary' => (bool) $image->is_primary,
            ])->values()),
        ];
    }
}
