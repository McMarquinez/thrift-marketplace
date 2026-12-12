<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('storefront.partials.head', ['pageTitle' => 'My rewards'])
</head>
<body class="storefront-body">
@php
    $money = fn ($v) => \App\Support\Store::money((float) $v);
    $per100 = rtrim(rtrim(number_format($store['loyaltyPointsPer100'], 2), '0'), '.');
@endphp
<div id="rewardsPage">
    @include('storefront.partials.nav')

    <main class="section section-tight">
        <div class="container narrow">
            <div class="page-head">
                <h1 class="page-title">My rewards</h1>
                <p class="section-sub">Earn points on every paid order and use them as a discount at checkout.</p>
            </div>

            @include('storefront.partials.account-tabs')

            <section class="card rewards-balance" aria-label="Points balance">
                <div>
                    <p class="muted small">Your points</p>
                    <p class="rewards-points">{{ \App\Support\Store::points($balance) }} <span>pts</span></p>
                    @if ($balance < 0)
                        <p class="muted">Points from a cancelled order were taken back after you'd used them. Your next points fill this in first.</p>
                    @else
                        <p class="muted">Worth {{ $money($worth) }} off your next order.</p>
                    @endif
                </div>
                <a class="btn btn-primary" href="{{ route('storefront.home') }}#shop">Shop &amp; use points</a>
            </section>

            <section class="card" aria-labelledby="rewardsHowTitle">
                <h2 id="rewardsHowTitle" class="card-title">How it works</h2>
                <ul class="rewards-how">
                    <li><strong>Earn</strong> {{ $per100 }} {{ $per100 === '1' ? 'point' : 'points' }} for every {{ $money(100) }} you pay for items, once your payment is confirmed.</li>
                    <li><strong>Use</strong> them in your cart: each point is worth {{ $money($store['loyaltyPointValue']) }}. Points can pay for up to {{ rtrim(rtrim(number_format($store['loyaltyMaxRedeemPercent'], 2), '0'), '.') }}% of your items.</li>
                    <li><strong>Cancelled, expired or refunded orders</strong> give back the points you used on them, and the points they earned are taken back.</li>
                </ul>
            </section>

            <section class="card" aria-labelledby="rewardsHistoryTitle">
                <h2 id="rewardsHistoryTitle" class="card-title">History</h2>
                @if ($transactions->isEmpty())
                    <p class="muted">No points yet. Place an order and they'll show up here once it's paid.</p>
                @else
                    <ul class="rewards-history">
                        @foreach ($transactions as $tx)
                            <li>
                                <div>
                                    <p class="rewards-history-what">{{ $tx->typeLabel() }}</p>
                                    <p class="muted small">{{ $tx->created_at->format('M j, Y') }}@if ($tx->note) · {{ $tx->note }}@endif</p>
                                </div>
                                <strong class="{{ $tx->points > 0 ? 'text-save' : '' }}">{{ $tx->points > 0 ? '+' : '−' }}{{ \App\Support\Store::points(abs($tx->points)) }}</strong>
                            </li>
                        @endforeach
                    </ul>
                    {{ $transactions->links() }}
                @endif
            </section>
        </div>
    </main>

    @include('storefront.partials.footer')
</div>
</body>
</html>
