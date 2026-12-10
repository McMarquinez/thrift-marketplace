<div class="announce-bar">
    <div class="container announce-inner">
        <span class="announce-item">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><circle cx="7" cy="17.5" r="1.8" fill="currentColor"/><circle cx="17" cy="17.5" r="1.8" fill="currentColor"/></svg>
            <strong>Free delivery</strong>&nbsp;nearby — {{ $store['freeDeliveryAreas'] }}
        </span>
        <span class="announce-item announce-secondary">New drops every week · Pay via GCash or cash</span>
    </div>
</div>

<header class="site-header">
    <div class="container header-inner">
        <a href="{{ route('storefront.home') }}" class="brand" aria-label="{{ $store['name'] }} home">
            <span class="brand-mark" aria-hidden="true"><x-brand-mark /></span>
            <span class="brand-text">
                <span class="brand-name">{{ $store['name'] }}</span>
                <span class="brand-tag">{{ $store['tagline'] }}</span>
            </span>
        </a>

        <nav class="header-nav" aria-label="Main navigation">
            <a href="{{ route('storefront.home') }}#shop">Shop</a>
            <a href="{{ route('storefront.home') }}#how-it-works">How it works</a>
            <a href="{{ route('storefront.home') }}#faq">FAQ</a>
            @auth
                <a href="{{ route('storefront.my-orders') }}">My orders</a>
            @else
                <a href="{{ route('storefront.track') }}">Track order</a>
            @endauth
            <a href="{{ route('storefront.contact') }}">Contact</a>
        </nav>

        <div class="header-actions">
            @auth
                <span class="header-greeting">Hi, {{ explode(' ', auth()->user()->name)[0] }}</span>
                @if ($store['loyaltyEnabled'])
                    <a class="points-chip" href="{{ route('storefront.rewards') }}" title="My rewards">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="8.5" stroke="currentColor" stroke-width="2"/><path d="M12 7.5v9M9.5 9.5h3.75a1.75 1.75 0 0 1 0 3.5h-2.5a1.75 1.75 0 0 0 0 3.5H14.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                        {{ number_format(auth()->user()->loyaltyBalance()) }} pts
                    </a>
                @endif
                {{-- The main nav is hidden on small screens, so My orders gets its own button there. --}}
                <a class="btn btn-ghost btn-sm header-orders" href="{{ route('storefront.my-orders') }}" aria-label="My orders" title="My orders">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 3h12v18l-2-1.5-2 1.5-2-1.5-2 1.5-2-1.5L6 21V3Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M9 8h6M9 12h6M9 16h3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                    <span class="header-orders-label">My orders</span>
                </a>
                <form method="POST" action="{{ route('logout') }}" class="inline-form">
                    @csrf
                    <button type="submit" class="btn btn-ghost btn-sm">Log out</button>
                </form>
            @else
                <a class="btn btn-ghost btn-sm" href="{{ route('login') }}">Log in</a>
            @endauth

            <a class="cart-button" href="{{ route('storefront.cart') }}" aria-label="Cart">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 7h14l-1.2 11.1a2 2 0 0 1-2 1.9H8.2a2 2 0 0 1-2-1.9L5 7Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="M9 10V6a3 3 0 0 1 6 0v4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                <span class="cart-button-label">Cart</span>
                <span id="cartCount" class="cart-count" data-count="0">0</span>
            </a>
        </div>
    </div>
</header>
