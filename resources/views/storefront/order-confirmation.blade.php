<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('storefront.partials.head', ['pageTitle' => 'Order received'])
</head>
<body class="storefront-body">
<div id="confirmationPage">
    @include('storefront.partials.nav')

    <main class="section section-tight">
        <div class="container narrow">
            <article class="card panel-center">
                <div class="success-icon" aria-hidden="true">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none"><path d="M5 13l4 4L19 7" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </div>
                <h1 class="page-title">Thank you! Your order is in.</h1>
                <p id="confirmationMeta" class="section-sub">We've reserved your items while we wait for payment.</p>

                <div id="confirmationSummary" class="order-chip hidden"></div>

                <ol class="next-steps">
                    <li>
                        <strong>Send your GCash payment</strong>
                        <span>To <b>{{ $store['gcashNumber'] }}</b> ({{ $store['gcashAccountName'] }}). Include your order number in the message.</span>
                        @if(!empty($store['gcashQrUrl']))
                            <img src="{{ $store['gcashQrUrl'] }}" alt="GCash QR code" class="pay-qr">
                        @endif
                    </li>
                    <li>
                        <strong>We confirm by hand</strong>
                        <span>Usually within a few hours. Your order status will update when payment is verified.</span>
                    </li>
                    <li>
                        <strong>Delivery or pickup</strong>
                        <span>We'll coordinate with you by phone or message. Free for neighbors nearby.</span>
                    </li>
                </ol>

                <div class="panel-actions">
                    <a id="trackOrderButton" href="{{ route('storefront.track') }}" class="btn btn-primary">Track this order</a>
                    <a href="{{ route('storefront.home') }}#shop" class="btn btn-outline">Keep shopping</a>
                </div>
            </article>
        </div>
    </main>

    @include('storefront.partials.footer')
</div>
</body>
</html>
