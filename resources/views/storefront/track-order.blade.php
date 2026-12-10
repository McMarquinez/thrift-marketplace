<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('storefront.partials.head', ['pageTitle' => 'Track your order'])
</head>
<body class="storefront-body">
<div id="trackOrderPage">
    @include('storefront.partials.nav')

    <main class="section section-tight">
        <div class="container narrow">
            <article class="card">
                <h1 class="page-title">Track your order</h1>
                <p class="section-sub">Enter the order number and the email you used at checkout.</p>
                @auth
                    <p class="muted small">Or skip the order number: see everything in <a href="{{ route('storefront.my-orders') }}">My orders</a>.</p>
                @else
                    <p class="muted small">Have an account? <a href="{{ route('login') }}">Log in</a> to see all your orders without the order number.</p>
                @endauth

                <form id="trackOrderForm" class="form-grid track-form">
                    <label class="form-field" for="trackOrderNumber">
                        <span>Order number</span>
                        <input id="trackOrderNumber" name="order_number" type="text" maxlength="255" placeholder="e.g. {{ config('store.order_prefix') }}-20261209-AB12CD34" required>
                    </label>

                    <label class="form-field" for="trackEmail">
                        <span>Email</span>
                        <input id="trackEmail" name="email" type="email" maxlength="255" required>
                    </label>

                    <div class="form-field-full">
                        <div id="trackStatus" class="form-status hidden" role="status" aria-live="polite"></div>
                        <button id="trackSubmitButton" type="submit" class="btn btn-primary btn-block">Track order</button>
                    </div>
                </form>

                <div id="trackResult" class="track-result hidden"></div>
            </article>
        </div>
    </main>

    @include('storefront.partials.footer')
</div>
</body>
</html>
