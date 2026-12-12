<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('storefront.partials.head', ['pageTitle' => 'My account'])
</head>
<body class="storefront-body">
@php
    $money = fn ($v) => \App\Support\Store::money((float) $v);
@endphp
<div id="accountPage">
    @include('storefront.partials.nav')

    <main class="section section-tight">
        <div class="container narrow">
            <div class="page-head">
                <h1 class="page-title">My account</h1>
                <p class="section-sub">Hi, {{ explode(' ', $user->name)[0] }}. Here's your points, savings and latest orders.</p>
            </div>

            @include('storefront.partials.account-tabs')

            <section class="account-stats" aria-label="Your totals">
                @if ($store['loyaltyEnabled'])
                    <a class="card account-stat" href="{{ route('storefront.rewards') }}">
                        <p class="account-stat-label">Points balance</p>
                        <p class="account-stat-value">{{ \App\Support\Store::points($balance) }} <span>pts</span></p>
                        <p class="muted small">
                            @if ($balance < 0)
                                Your next points fill this in first.
                            @else
                                Worth {{ $money($worth) }} off your next order
                            @endif
                        </p>
                    </a>
                    <div class="card account-stat">
                        <p class="account-stat-label">Points earned</p>
                        <p class="account-stat-value">{{ \App\Support\Store::points($pointsEarned) }} <span>pts</span></p>
                        <p class="muted small">From all your paid orders</p>
                    </div>
                @endif
                <div class="card account-stat">
                    <p class="account-stat-label">Total saved</p>
                    <p class="account-stat-value is-save">{{ $money($totalSaved) }}</p>
                    <p class="muted small">From promos{{ $store['loyaltyEnabled'] ? ' and points' : '' }} on your orders</p>
                </div>
            </section>

            <section aria-labelledby="accountOrdersTitle">
                <div class="card-head">
                    <h2 id="accountOrdersTitle" class="card-title">Latest orders</h2>
                    @if ($orderCount > $recentOrders->count())
                        <a class="small" href="{{ route('storefront.my-orders') }}">See all {{ number_format($orderCount) }} orders</a>
                    @endif
                </div>

                @if ($recentOrders->isEmpty())
                    <div class="card empty">
                        <p class="empty-title">No orders yet</p>
                        <p class="muted">When you place an order, it shows up here so you don't need to remember the order number.</p>
                        <a href="{{ route('storefront.home') }}#shop" class="btn btn-primary">Browse products</a>
                    </div>
                @else
                    <ul class="my-orders">
                        @foreach ($recentOrders as $order)
                            @include('storefront.partials.order-card', ['order' => $order])
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="card account-details" aria-labelledby="accountDetailsTitle">
                <h2 id="accountDetailsTitle" class="card-title">Account details</h2>
                <dl class="my-order-meta">
                    <div><dt>Name</dt><dd>{{ $user->name }}</dd></div>
                    <div><dt>Email</dt><dd>{{ $user->email }}</dd></div>
                </dl>
                <form method="POST" action="{{ route('logout') }}" class="inline-form">
                    @csrf
                    <button type="submit" class="btn btn-outline btn-sm">Log out</button>
                </form>
            </section>
        </div>
    </main>

    @include('storefront.partials.footer')
</div>
</body>
</html>
