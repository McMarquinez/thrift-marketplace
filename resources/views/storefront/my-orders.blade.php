<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('storefront.partials.head', ['pageTitle' => 'My orders'])
</head>
<body class="storefront-body">
<div id="myOrdersPage">
    @include('storefront.partials.nav')

    <main class="section section-tight">
        <div class="container narrow">
            <div class="page-head">
                <h1 class="page-title">My orders</h1>
                <p class="section-sub">Everything you've ordered, newest first. Tap an order to see where it is.</p>
            </div>

            @include('storefront.partials.account-tabs')

            @if (session('order_notice'))
                <p class="notice notice-ok" role="status">{{ session('order_notice') }}</p>
            @endif
            @if (session('order_error'))
                <p class="notice" role="alert">{{ session('order_error') }}</p>
            @endif

            @if ($orders->isEmpty())
                <section class="card empty">
                    <p class="empty-title">No orders yet</p>
                    <p class="muted">When you place an order, it shows up here so you don't need to remember the order number.</p>
                    <a href="{{ route('storefront.home') }}#shop" class="btn btn-primary">Browse products</a>
                </section>
            @else
                <ul class="my-orders">
                    @foreach ($orders as $order)
                        @include('storefront.partials.order-card', ['order' => $order])
                    @endforeach
                </ul>
                {{ $orders->links() }}
            @endif
        </div>
    </main>

    @include('storefront.partials.footer')
</div>
</body>
</html>
