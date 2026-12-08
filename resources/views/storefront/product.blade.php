<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('storefront.partials.head')
</head>
<body class="storefront-body">
@php
    $retail = $product->retailPrice();
    $savings = $product->savingsAmount();
    $percent = $product->savingsPercent();
    $shareUrl = route('storefront.product', $product);
    $shareText = $product->name.' — '.\App\Support\Store::money((float) $product->price).($retail !== null ? ' (retail '.\App\Support\Store::money($retail).')' : '');
@endphp
<div
    id="productPage"
    data-authenticated="{{ auth()->check() ? '1' : '0' }}"
    data-login-url="{{ route('login') }}"
    data-cart-url="{{ route('storefront.cart') }}"
>
    @include('storefront.partials.nav')

    <main class="section-tight">
        <div class="container">
            <nav class="breadcrumbs" aria-label="Breadcrumb">
                <a href="{{ route('storefront.home') }}#shop">All deals</a>
                @if ($product->category)
                    <span aria-hidden="true">/</span>
                    <span>{{ $product->category->name }}</span>
                @endif
            </nav>

            <article class="product-detail">
                <div class="dialog-gallery product-detail-gallery">
                    <div class="dialog-main">
                        @if ($images->isNotEmpty())
                            <img id="pdMainImage" src="{{ $images->first() }}" alt="{{ $product->name }}">
                        @else
                            <div class="img-placeholder" aria-hidden="true"><span>{{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}</span></div>
                        @endif
                        @if ($percent > 0)
                            <span class="badge-save badge-lg">Save {{ $percent }}%</span>
                        @endif
                        @if ($available <= 0)
                            <span class="badge-soldout">Sold out</span>
                        @endif
                    </div>
                    @if ($images->count() > 1)
                        <div class="dialog-thumbs">
                            @foreach ($images as $i => $src)
                                <button type="button" class="thumb {{ $i === 0 ? 'active' : '' }}" data-thumb="{{ $src }}" aria-label="Show image {{ $i + 1 }}">
                                    <img src="{{ $src }}" alt="">
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="dialog-info product-detail-info">
                    <p class="product-brand">{{ collect([$product->brand?->name, $product->category?->name])->filter()->implode(' · ') }}</p>
                    <h1 class="dialog-title">{{ $product->name }}</h1>

                    <div class="price price-lg">
                        <span class="price-now">{{ \App\Support\Store::money((float) $product->price) }}</span>
                        @if ($retail !== null)
                            <span class="price-was"><span class="sr-only">Retail price </span>{{ \App\Support\Store::money($retail) }}</span>
                        @endif
                    </div>
                    @if ($savings > 0)
                        <p class="price-save">You save {{ \App\Support\Store::money($savings) }}</p>
                    @endif

                    <dl class="spec-list">
                        <div><dt>Condition</dt><dd>{{ $product->conditionLabel() }}</dd></div>
                        <div><dt>Availability</dt><dd>
                            @if ($available <= 0)
                                <span class="stock stock-out">Sold out</span>
                            @elseif ($available <= 3)
                                <span class="stock stock-low">Only {{ $available }} left</span>
                            @else
                                <span class="stock stock-ok">{{ $available }} in stock</span>
                            @endif
                        </dd></div>
                        <div><dt>Delivery</dt><dd>Free for neighbors nearby</dd></div>
                    </dl>

                    @if ($product->description || $product->short_description)
                        <div class="dialog-desc product-detail-desc">{!! nl2br(e($product->description ?: $product->short_description)) !!}</div>
                    @endif

                    <button type="button" class="btn btn-primary btn-lg btn-block" data-add-to-cart="{{ $product->id }}" @disabled($available <= 0)>
                        {{ $available > 0 ? 'Add to cart' : 'Sold out' }}
                    </button>

                    @include('storefront.partials.share', ['shareUrl' => $shareUrl, 'shareTitle' => $product->name, 'shareText' => $shareText])
                </div>
            </article>

            <p class="product-detail-back">
                <a class="btn btn-outline" href="{{ route('storefront.home') }}#shop">← See all deals</a>
            </p>
        </div>
    </main>

    @include('storefront.partials.footer')
</div>
<script type="application/json" id="productData">{!! json_encode($productData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
</body>
</html>
