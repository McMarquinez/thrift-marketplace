<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BrandResource;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\ProductResource;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Support\Store;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function products(Request $request)
    {
        $query = Product::query()
            ->published()
            ->visibleInShop(Store::soldVisibleDays())
            ->with([
                'category:id,name,slug',
                'brand:id,name,slug',
                'images:id,product_id,path,sizes,alt_text,sort_order,is_primary',
            ])
            ->withReservedQuantity();

        if ($request->filled('search')) {
            $search = trim((string) $request->string('search'));
            $query->where(function ($subQuery) use ($search) {
                $subQuery
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }

        if ($request->filled('brand_id')) {
            $query->where('brand_id', $request->integer('brand_id'));
        }

        if ($request->filled('min_price')) {
            $query->where('price', '>=', (float) $request->input('min_price'));
        }

        if ($request->filled('max_price')) {
            $query->where('price', '<=', (float) $request->input('max_price'));
        }

        if ($request->boolean('available_only')) {
            $query->available();
        }

        // Counted before sorting: how many of the matches can still be bought.
        $availableTotal = (clone $query)->available()->count();

        // What you can buy comes first; reserved and sold items follow.
        $query->availableFirst();

        match ($request->input('sort')) {
            // The order the shop owner set in Arrange products.
            'featured' => $query->shopOrder(),
            'price_asc' => $query->orderBy('price'),
            'price_desc' => $query->orderByDesc('price'),
            'savings' => $query
                ->orderByRaw('(COALESCE(compare_at_price, price) - price) * 1.0 / CASE WHEN COALESCE(compare_at_price, price) > 0 THEN COALESCE(compare_at_price, price) ELSE 1 END DESC')
                ->latest('id'),
            default => $query->latest('id'),
        };

        $perPage = min(max((int) $request->input('per_page', 24), 1), 60);

        return ProductResource::collection($query->paginate($perPage)->withQueryString())
            ->additional(['meta' => ['available_total' => $availableTotal]]);
    }

    /**
     * Small, in-stock extras to suggest in the cart ("Add these too").
     *
     * Query: exclude=1,2,3 (product ids already in the cart), limit (1–8, default 4).
     * Products from the same categories as the cart come first, then the biggest
     * savings, then the cheapest. Only items up to the add-on price cap are offered.
     */
    public function addOns(Request $request)
    {
        $exclude = collect(explode(',', (string) $request->input('exclude', '')))
            ->map(fn ($id) => (int) trim($id))
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->take(100)
            ->values()
            ->all();

        $limit = min(max((int) $request->input('limit', 4), 1), 8);

        $cartCategoryIds = $exclude === []
            ? []
            : Product::query()->whereIn('id', $exclude)->whereNotNull('category_id')->distinct()->pluck('category_id')->all();

        $query = Product::query()
            ->published()
            ->available()
            ->with([
                'category:id,name,slug',
                'brand:id,name,slug',
                'images:id,product_id,path,sizes,alt_text,sort_order,is_primary',
            ])
            ->withReservedQuantity()
            ->whereNotIn('id', $exclude);

        $maxPrice = Store::addOnMaxPrice();
        if ($maxPrice > 0) {
            $query->where('price', '<=', $maxPrice);
        }

        if ($cartCategoryIds !== []) {
            $placeholders = implode(',', array_fill(0, count($cartCategoryIds), '?'));
            $query->orderByRaw("CASE WHEN category_id IN ({$placeholders}) THEN 0 ELSE 1 END", $cartCategoryIds);
        }

        $query
            ->orderByRaw('(COALESCE(compare_at_price, price) - price) * 1.0 / CASE WHEN COALESCE(compare_at_price, price) > 0 THEN COALESCE(compare_at_price, price) ELSE 1 END DESC')
            ->orderBy('price')
            ->orderByDesc('id');

        return ProductResource::collection($query->limit($limit)->get());
    }

    public function showProduct(Product $product)
    {
        abort_unless($product->status === Product::STATUS_PUBLISHED, 404);

        $product->load([
            'category:id,name,slug',
            'brand:id,name,slug',
            'images:id,product_id,path,sizes,alt_text,sort_order,is_primary',
        ]);

        $product->loadReservedQuantity();

        return new ProductResource($product);
    }

    public function categories()
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return CategoryResource::collection($categories);
    }

    public function brands()
    {
        $brands = Brand::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return BrandResource::collection($brands);
    }
}
