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
                <a href="{{ route('storefront.home') }}#shop">All finds</a>
                @if ($product->category)
                    <span aria-hidden="true">/</span>
                    <span>{{ $product->category->name }}</span>
                @endif
            </nav>

            <article class="product-detail">
                <div class="dialog-gallery product-detail-gallery">
                    @php($status = $product->availabilityState())
                    <div class="dialog-main {{ $status === 'sold' ? 'is-sold' : '' }}">
                        @if ($gallery->isNotEmpty())
                            <img id="pdMainImage" src="{{ $gallery->first()['medium'] }}" alt="{{ $product->name }}">
                        @else
                            <div class="img-placeholder" aria-hidden="true"><span>{{ mb_strtoupper(mb_substr($product->name, 0, 1)) }}</span></div>
                        @endif
                        @if ($percent > 0 && $status !== 'sold')
                            <span class="badge-save badge-lg">Save {{ $percent }}%</span>
                        @endif
                        @if ($status === 'sold')
                            <span class="badge-sold" aria-hidden="true">Sold</span>
                        @elseif ($status === 'reserved')
                            <span class="badge-reserved" aria-hidden="true">Reserved</span>
                        @endif
                    </div>
                    @if ($gallery->count() > 1)
                        <div class="dialog-thumbs">
                            @foreach ($gallery as $i => $photo)
                                <button type="button" class="thumb {{ $i === 0 ? 'active' : '' }}" data-thumb="{{ $photo['medium'] }}" aria-label="Show image {{ $i + 1 }}">
                                    <img src="{{ $photo['card'] }}" alt="" loading="lazy">
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="dialog-info product-detail-info">
                    <p class="product-brand">{{ collect([$product->brand?->name, $product->category?->name])->filter()->implode(' · ') }}</p>
                    <h1 class="dialog-title">{{ $product->name }}</h1>

                    <div class="price price-lg {{ $status === 'sold' ? 'price-sold' : '' }}">
                        @if ($status === 'sold')
                            <span class="price-label">Scored for</span>
                        @endif
                        <span class="price-now">{{ \App\Support\Store::money((float) $product->price) }}</span>
                        @if ($retail !== null)
                            <span class="price-was"><span class="sr-only">Retail price </span>{{ \App\Support\Store::money($retail) }}</span>
                        @endif
                    </div>
                    @if ($savings > 0)
                        <p class="price-save">{{ $status === 'sold' ? 'Someone saved' : 'You save' }} {{ \App\Support\Store::money($savings) }}</p>
                    @endif

                    @if ($details = $product->detailsList())
                        <ul class="detail-chips" aria-label="Item details">
                            @foreach ($details as $detail)
                                <li><span class="detail-chip-name">{{ $detail['name'] }}</span> {{ $detail['value'] }}</li>
                            @endforeach
                        </ul>
                    @endif

                    <dl class="spec-list">
                        <div><dt>Condition</dt><dd>{{ $product->conditionLabel() }}</dd></div>
                        <div><dt>Availability</dt><dd>
                            @if ($status === 'sold')
                                <span class="stock stock-out">Sold</span>
                            @elseif ($status === 'reserved')
                                <span class="stock stock-reserved">Reserved</span>
                            @elseif ($available <= 3)
                                <span class="stock stock-low">Only {{ $available }} left</span>
                            @else
                                <span class="stock stock-ok">{{ $available }} in stock</span>
                            @endif
                        </dd></div>
                        <div><dt>Delivery</dt><dd>Free nearby</dd></div>
                    </dl>

                    @php($descriptionHtml = $product->descriptionHtml())
                    @if ($descriptionHtml !== '')
                        {{-- Cleaned to a safe set of tags by App\Support\RichText. --}}
                        <div class="dialog-desc product-detail-desc rich-text">{!! $descriptionHtml !!}</div>
                    @endif

                    @if ($status === 'sold')
                        <p class="status-note status-note-sold"><strong>You missed this one.</strong> Someone scored it. Get an alert when the next drop is live, so you're first next time.</p>
                    @elseif ($status === 'reserved')
                        <p class="status-note status-note-reserved"><strong>Someone is checking out with this.</strong> If they don't pay in time, it goes back on sale. Check back soon, or get an alert for the next drop.</p>
                    @endif

                    @if ($status === 'available')
                        <button type="button" class="btn btn-primary btn-lg btn-block" data-add-to-cart="{{ $product->id }}">Add to cart</button>
                    @else
                        @include('storefront.partials.drop-alert-form', ['source' => $status, 'productId' => $product->id, 'compact' => true])
                    @endif

                    @include('storefront.partials.share', ['shareUrl' => $shareUrl, 'shareTitle' => $product->name, 'shareText' => $shareText])
                </div>
            </article>

            <p class="product-detail-back">
                <a class="btn btn-outline" href="{{ route('storefront.home') }}#shop">← See all finds</a>
            </p>
        </div>
    </main>

    @include('storefront.partials.footer')
</div>
<script type="application/json" id="productData">{!! json_encode($productData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
</body>
</html>
