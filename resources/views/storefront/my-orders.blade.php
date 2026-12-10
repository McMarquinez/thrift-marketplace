<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('storefront.partials.head', ['pageTitle' => 'My orders'])
</head>
<body class="storefront-body">
@php
    use App\Http\Controllers\MyOrdersController;
    use App\Support\Store;
@endphp
<div id="myOrdersPage">
    @include('storefront.partials.nav')

    <main class="section section-tight">
        <div class="container narrow">
            <div class="page-head">
                <h1 class="page-title">My orders</h1>
                <p class="section-sub">Everything you've ordered, newest first. Tap an order to see where it is.</p>
            </div>

            @if ($orders->isEmpty())
                <section class="card empty">
                    <p class="empty-title">No orders yet</p>
                    <p class="muted">When you place an order, it shows up here so you don't need to remember the order number.</p>
                    <a href="{{ route('storefront.home') }}#shop" class="btn btn-primary">Browse products</a>
                </section>
            @else
                <ul class="my-orders">
                    @foreach ($orders as $order)
                        @php
                            $status = MyOrdersController::statusFor($order);
                            $items = $order->items;
                            $names = $items->take(2)->map(fn ($i) => $i->product_name.($i->quantity > 1 ? ' × '.$i->quantity : ''))->join(', ');
                            $more = $items->count() - 2;
                            $trackUrl = route('storefront.track', ['order_number' => $order->order_number, 'email' => $order->customer_email]);
                        @endphp
                        <li class="card my-order">
                            <div class="my-order-head">
                                <div>
                                    <p class="my-order-number">{{ $order->order_number }}</p>
                                    <p class="muted small">{{ $order->created_at->format('M j, Y · g:i A') }}</p>
                                </div>
                                <span class="status-pill {{ $status['tone'] }}">{{ $status['label'] }}</span>
                            </div>

                            <p class="my-order-items">{{ $names }}@if ($more > 0) <span class="muted">+ {{ $more }} more</span>@endif</p>

                            <div class="my-order-foot">
                                <dl class="my-order-meta">
                                    <div><dt>Total</dt><dd>{{ Store::money((float) $order->total) }}</dd></div>
                                    <div><dt>Payment</dt><dd>{{ Store::paymentLabel($order->payment_method, $order->delivery_method) }}</dd></div>
                                </dl>
                                <div class="my-order-actions">
                                    @if (MyOrdersController::needsPayment($order))
                                        <a class="btn btn-primary btn-sm" href="{{ route('storefront.confirmation', ['order_number' => $order->order_number]) }}">Pay &amp; upload proof</a>
                                    @else
                                        <a class="btn btn-outline btn-sm" href="{{ $trackUrl }}">View order</a>
                                    @endif
                                </div>
                            </div>
                        </li>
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
