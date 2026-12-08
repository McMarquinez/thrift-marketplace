<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's products.
     */
    public function run(): void
    {
        $categoryIds = Category::query()->pluck('id', 'slug');
        $brandIds = Brand::query()->pluck('id', 'slug');

        $products = [
            [
                'sku' => 'FD-000001',
                'name' => 'Vitamin C Brightening Serum 30ml',
                'slug' => 'vitamin-c-brightening-serum',
                'description' => 'Lightweight daily serum. Box opened to film the texture; bottle untouched.',
                'short_description' => 'Lightweight daily serum. Box opened to film the texture; bottle untouched.',
                'price' => 349,
                'compare_at_price' => 1299,
                'cost_price' => 0,
                'stock_quantity' => 1,
                'condition' => 'like_new',
                'status' => 'published',
                'category_slug' => 'skincare',
                'brand_slug' => 'glow-theory',
            ],
            [
                'sku' => 'FD-000002',
                'name' => 'Daily Mineral Sunscreen SPF50',
                'slug' => 'daily-mineral-sunscreen-spf50',
                'description' => 'Sealed tube, expiry printed on the box.',
                'short_description' => 'Sealed tube, expiry printed on the box.',
                'price' => 299,
                'compare_at_price' => 899,
                'cost_price' => 0,
                'stock_quantity' => 2,
                'condition' => 'new',
                'status' => 'published',
                'category_slug' => 'skincare',
                'brand_slug' => 'glow-theory',
            ],
            [
                'sku' => 'FD-000003',
                'name' => 'Matte Lip Cream Set (3 shades)',
                'slug' => 'matte-lip-cream-set',
                'description' => 'Two shades swatched once for a video, one sealed. Sanitized before packing.',
                'short_description' => 'Two shades swatched once for a video, one sealed. Sanitized before packing.',
                'price' => 259,
                'compare_at_price' => 995,
                'cost_price' => 0,
                'stock_quantity' => 1,
                'condition' => 'very_good',
                'status' => 'published',
                'category_slug' => 'makeup',
                'brand_slug' => 'hue-co',
            ],
            [
                'sku' => 'FD-000004',
                'name' => 'Cushion Foundation — Natural Beige',
                'slug' => 'cushion-foundation-natural-beige',
                'description' => 'Sealed with refill included.',
                'short_description' => 'Sealed with refill included.',
                'price' => 399,
                'compare_at_price' => 1450,
                'cost_price' => 0,
                'stock_quantity' => 1,
                'condition' => 'new',
                'status' => 'published',
                'category_slug' => 'makeup',
                'brand_slug' => 'hue-co',
            ],
            [
                'sku' => 'FD-000005',
                'name' => 'Argan Repair Shampoo 500ml',
                'slug' => 'argan-repair-shampoo',
                'description' => 'Sealed bottle.',
                'short_description' => 'Sealed bottle.',
                'price' => 199,
                'compare_at_price' => 650,
                'cost_price' => 0,
                'stock_quantity' => 3,
                'condition' => 'new',
                'status' => 'published',
                'category_slug' => 'hair-body',
                'brand_slug' => 'glow-theory',
            ],
            [
                'sku' => 'FD-000006',
                'name' => 'Ceramic Non-stick Pan 24cm',
                'slug' => 'ceramic-nonstick-pan-24cm',
                'description' => 'Used once for a cooking demo, washed and dried.',
                'short_description' => 'Used once for a cooking demo, washed and dried.',
                'price' => 549,
                'compare_at_price' => 1899,
                'cost_price' => 0,
                'stock_quantity' => 1,
                'condition' => 'very_good',
                'status' => 'published',
                'category_slug' => 'home-kitchen',
                'brand_slug' => 'casa-basics',
            ],
            [
                'sku' => 'FD-000007',
                'name' => 'Wireless Earbuds with Charging Case',
                'slug' => 'wireless-earbuds-charging-case',
                'description' => 'Tested for the review. Complete with cable and all ear tips.',
                'short_description' => 'Tested for the review. Complete with cable and all ear tips.',
                'price' => 890,
                'compare_at_price' => 2499,
                'cost_price' => 0,
                'stock_quantity' => 1,
                'condition' => 'like_new',
                'status' => 'published',
                'category_slug' => 'gadgets',
                'brand_slug' => 'volt',
            ],
            [
                'sku' => 'FD-000008',
                'name' => 'Gentle Baby Wash 400ml',
                'slug' => 'gentle-baby-wash',
                'description' => 'Sealed bottle.',
                'short_description' => 'Sealed bottle.',
                'price' => 149,
                'compare_at_price' => 420,
                'cost_price' => 0,
                'stock_quantity' => 4,
                'condition' => 'new',
                'status' => 'published',
                'category_slug' => 'baby-kids',
                'brand_slug' => 'little-leaf',
            ],
        ];

        foreach ($products as $product) {
            $categoryId = $categoryIds[$product['category_slug']] ?? null;
            if (! $categoryId) {
                continue;
            }

            $brandId = $brandIds[$product['brand_slug']] ?? null;

            Product::updateOrCreate(
                ['sku' => $product['sku']],
                [
                    'name' => $product['name'],
                    'slug' => $product['slug'],
                    'description' => $product['description'],
                    'short_description' => $product['short_description'],
                    'price' => $product['price'],
                    'compare_at_price' => $product['compare_at_price'],
                    'cost_price' => $product['cost_price'],
                    'stock_quantity' => $product['stock_quantity'],
                    'condition' => $product['condition'],
                    'status' => $product['status'],
                    'category_id' => $categoryId,
                    'brand_id' => $brandId,
                ]
            );
        }
    }
}
