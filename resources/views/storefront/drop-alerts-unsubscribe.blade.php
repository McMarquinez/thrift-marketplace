<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('storefront.partials.head', ['pageTitle' => 'Drop alerts'])
    <meta name="robots" content="noindex">
</head>
<body class="storefront-body">
<div id="dropAlertsPage">
    @include('storefront.partials.nav')

    <main class="section section-tight">
        <div class="container narrow">
            <article class="card drop-unsub">
                <p class="eyebrow">Drop alerts</p>
                @if ($done)
                    <h1 class="page-title">You're unsubscribed.</h1>
                    <p class="section-sub">We won't email <strong>{{ $subscriber->email }}</strong> about new drops anymore.</p>
                    <form method="POST" action="{{ route('drop-alerts.resubscribe', $subscriber->token) }}" class="drop-unsub-actions">
                        @csrf
                        <button type="submit" class="btn btn-outline">Oops, keep me on the list</button>
                        <a class="btn btn-ghost" href="{{ route('storefront.home') }}">Back to the shop</a>
                    </form>
                @elseif (! $subscriber->isActive())
                    <h1 class="page-title">You're already unsubscribed.</h1>
                    <p class="section-sub">We don't email <strong>{{ $subscriber->email }}</strong> about new drops.</p>
                    <form method="POST" action="{{ route('drop-alerts.resubscribe', $subscriber->token) }}" class="drop-unsub-actions">
                        @csrf
                        <button type="submit" class="btn btn-primary">Get drop alerts again</button>
                        <a class="btn btn-ghost" href="{{ route('storefront.home') }}">Back to the shop</a>
                    </form>
                @else
                    <h1 class="page-title">Stop drop alerts?</h1>
                    <p class="section-sub">
                        We'll stop emailing <strong>{{ $subscriber->email }}</strong> when new finds drop.
                        You might miss the next steal.
                    </p>
                    <form method="POST" action="{{ route('drop-alerts.unsubscribe.confirm', $subscriber->token) }}" class="drop-unsub-actions">
                        @csrf
                        <button type="submit" class="btn btn-primary">Unsubscribe</button>
                        <a class="btn btn-ghost" href="{{ route('storefront.home') }}">Keep me on the list</a>
                    </form>
                @endif
            </article>
        </div>
    </main>

    @include('storefront.partials.footer')
</div>
</body>
</html>
