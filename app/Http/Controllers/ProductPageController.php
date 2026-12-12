<?php

namespace App\Http\Controllers;

use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\ProductShareImage;
use App\Support\Store;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Public, shareable product page. Besides the page itself it prints the
 * Open Graph / Twitter tags that Messenger, Facebook, Viber and others read
 * to build a link preview (photo, title with price, short description).
 */
class ProductPageController extends Controller
{
    public function show(Product $product, ProductShareImage $shareImage): View
    {
        abort_unless($product->status === Product::STATUS_PUBLISHED, 404);

        $product->load([
            'category:id,name,slug',
            'brand:id,name,slug',
            'images:id,product_id,path,sizes,alt_text,sort_order,is_primary',
        ]);
        $product->loadReservedQuantity();

        $data = (new ProductResource($product))->resolve();
        $available = (int) $data['available_quantity'];

        $sorted = $product->images->sortByDesc('is_primary')->values();
        // Full-size URLs for search engines; the page itself shows the smaller copies.
        $images = $sorted->map(fn (ProductImage $image) => $image->url());
        $gallery = $sorted->map(fn (ProductImage $image) => [
            // The big photo is square, so it uses the cropped square copy.
            'main' => $image->sizeUrl('square'),
            'card' => $image->sizeUrl('card'),
        ]);

        $price = Store::money((float) $product->price);
        $retail = $product->retailPrice();
        $percent = $product->savingsPercent();

        $metaTitle = $product->name.' · '.$price.($percent > 0 ? " ({$percent}% off retail)" : '');

        $descriptionParts = array_filter([
            $retail !== null ? 'Retail '.Store::money($retail).' → ours '.$price.'.' : 'Only '.$price.'.',
            match ($product->availabilityState()) {
                'sold' => 'Sold. New finds drop every week.',
                'reserved' => 'Reserved. It may come back.',
                default => $product->conditionLabel().'.',
            },
            'Free delivery nearby.',
            Str::limit(\App\Support\RichText::toPlain($product->short_description ?: $product->description), 140),
        ]);

        $shareUrl = route('storefront.product', $product);
        $socialImage = $shareImage->urlFor($product);

        return view('storefront.product', [
            'product' => $product,
            'productData' => $data,
            'images' => $images,
            'gallery' => $gallery,
            'available' => $available,
            'pageTitle' => $product->name,
            'metaTitle' => $metaTitle,
            'metaDescription' => implode(' ', $descriptionParts),
            'metaUrl' => $shareUrl,
            'metaType' => 'product',
            'metaImage' => $socialImage ?? url('brand/findibs-avatar.png'),
            'metaImageSize' => $socialImage ? [ProductShareImage::WIDTH, ProductShareImage::HEIGHT] : [1024, 1024],
            'metaImageAlt' => $product->name,
            'metaPrice' => (float) $product->price,
            'metaInStock' => $available > 0,
            // Google rich result (price + availability under the search listing)
            'jsonLd' => array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'Product',
                'name' => $product->name,
                'sku' => $product->sku,
                'image' => $images->map(fn ($src) => url($src))->all() ?: null,
                'description' => Str::limit(\App\Support\RichText::toPlain($product->description ?: $product->short_description), 500) ?: null,
                'brand' => $product->brand ? ['@type' => 'Brand', 'name' => $product->brand->name] : null,
                'offers' => [
                    '@type' => 'Offer',
                    'url' => $shareUrl,
                    'priceCurrency' => 'PHP',
                    'price' => number_format((float) $product->price, 2, '.', ''),
                    'availability' => $available > 0 ? 'https://schema.org/InStock' : 'https://schema.org/SoldOut',
                    'itemCondition' => $product->condition === 'new' ? 'https://schema.org/NewCondition' : 'https://schema.org/UsedCondition',
                ],
            ]),
        ]);
    }
}
