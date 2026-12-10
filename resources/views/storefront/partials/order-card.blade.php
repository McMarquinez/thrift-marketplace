@php
    $status = \App\Http\Controllers\MyOrdersController::statusFor($order);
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
            <div><dt>Total</dt><dd>{{ \App\Support\Store::money((float) $order->total) }}</dd></div>
            <div><dt>Payment</dt><dd>{{ \App\Support\Store::paymentLabel($order->payment_method, $order->delivery_method) }}</dd></div>
        </dl>
        <div class="my-order-actions">
            @if (\App\Http\Controllers\MyOrdersController::needsPayment($order))
                <a class="btn btn-primary btn-sm" href="{{ route('storefront.confirmation', ['order_number' => $order->order_number]) }}">Pay &amp; upload proof</a>
            @else
                <a class="btn btn-outline btn-sm" href="{{ $trackUrl }}">View order</a>
            @endif
        </div>
    </div>
</li>
