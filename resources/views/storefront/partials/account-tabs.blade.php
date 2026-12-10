{{-- Tabs shared by the My account pages. --}}
<nav class="account-tabs" aria-label="My account">
    <a href="{{ route('storefront.account') }}" @if (request()->routeIs('storefront.account')) aria-current="page" @endif>Overview</a>
    <a href="{{ route('storefront.my-orders') }}" @if (request()->routeIs('storefront.my-orders')) aria-current="page" @endif>My orders</a>
    @if ($store['loyaltyEnabled'])
        <a href="{{ route('storefront.rewards') }}" @if (request()->routeIs('storefront.rewards')) aria-current="page" @endif>Rewards</a>
    @endif
</nav>
