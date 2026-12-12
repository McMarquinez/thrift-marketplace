<footer class="site-footer">
    <div class="container footer-grid">
        <div class="footer-brand">
            <a href="{{ route('storefront.home') }}" class="brand brand-light">
                <span class="brand-mark" aria-hidden="true"><x-brand-mark /></span>
                <span class="brand-name"><x-wordmark /></span>
            </a>
            <p class="footer-text">Steals worth keeping quiet about. Honest condition notes on everything — call dibs, then gatekeep.</p>
        </div>

        <div class="footer-col">
            <p class="footer-heading">Shop</p>
            <a href="{{ route('storefront.home') }}#shop">All products</a>
            <a href="{{ route('storefront.home') }}#how-it-works">How it works</a>
            <a href="{{ route('storefront.home') }}#faq">FAQ</a>
        </div>

        <div class="footer-col">
            <p class="footer-heading">Your orders</p>
            <a href="{{ route('storefront.cart') }}">Cart &amp; checkout</a>
            @auth
                <a href="{{ route('storefront.my-orders') }}">My orders</a>
            @endauth
            <a href="{{ route('storefront.track') }}">Track an order</a>
            <a href="{{ route('storefront.contact') }}">Contact us</a>
        </div>

        <div class="footer-col">
            <p class="footer-heading">Delivery</p>
            <p class="footer-text">Free delivery: {{ $store['freeDeliveryAreas'] }}.</p>
            @if($store['contact'] !== '')
                <p class="footer-text">Questions? {{ $store['contact'] }}</p>
            @endif
        </div>
    </div>

    <div class="container footer-bottom">
        <p>
            &copy; {{ date('Y') }} {{ $store['businessName'] !== '' ? $store['businessName'] : $store['name'] }}.
            @if ($store['businessAddress'] !== '') {{ $store['businessAddress'] }}. @endif
            @if ($store['email'] !== '') <a href="mailto:{{ $store['email'] }}">{{ $store['email'] }}</a>. @endif
            Payments are checked by hand before anything ships.
        </p>
        <nav class="footer-legal" aria-label="Policies">
            <a href="{{ route('storefront.terms') }}">Terms &amp; Conditions</a>
            <a href="{{ route('storefront.terms') }}#returns">Returns &amp; refunds</a>
            <a href="{{ route('storefront.privacy') }}">Privacy Policy</a>
        </nav>
        <p class="footer-note">Retail is the item's usual store or online price when we listed it.</p>
    </div>
</footer>

<div id="toast" class="toast" role="status" aria-live="polite" hidden></div>
