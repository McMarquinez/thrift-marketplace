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
            @guest
                <a href="{{ route('storefront.track') }}">Track order</a>
            @endguest
            <a href="{{ route('storefront.contact') }}">Contact</a>
        </nav>

        <div class="header-actions">
            @auth
                @php($user = auth()->user())
                {{-- Everything about the customer's account sits behind one button, so the header stays short. --}}
                <details class="account-menu" data-account-menu>
                    <summary class="btn btn-ghost btn-sm account-menu-button" aria-label="Account menu for {{ $user->name }}">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="8" r="4" stroke="currentColor" stroke-width="1.8"/><path d="M4 20c1.5-3.5 4.4-5 8-5s6.5 1.5 8 5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                        <span class="account-menu-name">{{ explode(' ', $user->name)[0] }}</span>
                        <svg class="account-menu-caret" width="12" height="12" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m6 9 6 6 6-6" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </summary>
                    <div class="account-menu-panel">
                        <div class="account-menu-who">
                            <p class="account-menu-who-name">{{ $user->name }}</p>
                            <p class="muted small">{{ $user->email }}</p>
                        </div>
                        <a href="{{ route('storefront.account') }}">My account</a>
                        <a href="{{ route('storefront.my-orders') }}">My orders</a>
                        @if ($store['loyaltyEnabled'])
                            <a href="{{ route('storefront.rewards') }}">Rewards <span class="points-chip">{{ \App\Support\Store::points($user->loyaltyBalance()) }} pts</span></a>
                        @endif
                        <a class="account-menu-mobile" href="{{ route('storefront.contact') }}">Contact</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit">Log out</button>
                        </form>
                    </div>
                </details>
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
