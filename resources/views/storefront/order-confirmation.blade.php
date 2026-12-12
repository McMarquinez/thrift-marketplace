@php
    use App\Models\Order;
    use App\Support\Store;

    $isCash = $order?->payment_method === Order::PAYMENT_COD;
    $isPickup = $order?->delivery_method === Store::DELIVERY_PICKUP;
    $awaitingGcash = $order && ! $isCash && $order->status === Order::STATUS_PENDING_PAYMENT;
    $windowPassed = $awaitingGcash && $order->expires_at !== null && $order->expires_at->isPast();
    $proofSent = $awaitingGcash && $payment?->proof_submitted_at !== null;
    $released = $order && in_array($order->status, [Order::STATUS_CANCELLED, Order::STATUS_EXPIRED], true);
    $paid = $order && $order->payment_status === 'paid';
    $total = $order ? (float) $order->total : 0;
    $trackUrl = $order
        ? route('storefront.track', ['order_number' => $order->order_number, 'email' => $order->customer_email])
        : route('storefront.track');
    $showProofForm = $awaitingGcash && ! $windowPassed && (! $proofSent || $errors->any()) && old('cancel_order') === null;
    $closedNote = $order ? \App\Http\Controllers\MyOrdersController::closedNote($order) : null;
    $canCancel = $order && \App\Services\OrderWorkflow::customerCanCancel($order);
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('storefront.partials.head', ['pageTitle' => 'Order received'])
</head>
<body class="storefront-body">
<div id="confirmationPage">
    @include('storefront.partials.nav')

    <main class="section section-tight">
        <div class="container narrow">
            <article class="card panel-center">
                @if ($released)
                    <div class="success-icon is-closed" aria-hidden="true">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none"><path d="M7 7l10 10M17 7L7 17" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"/></svg>
                    </div>
                    <h1 class="page-title">{{ $order->status === Order::STATUS_EXPIRED ? 'This order was closed' : 'This order was cancelled' }}</h1>
                @else
                    <div class="success-icon" aria-hidden="true">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none"><path d="M5 13l4 4L19 7" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </div>
                    <h1 class="page-title">Thank you! Your order is in.</h1>
                @endif

                @if (! $order)
                    <p class="section-sub">You can look up your order anytime with your order number and email.</p>
                @else
                    <p class="section-sub">
                        @if ($isCash)
                            Your items are set aside. Have {{ Store::money($total) }} in cash ready {{ $isPickup ? 'when you pick up' : 'when we deliver' }}.
                        @elseif ($paid)
                            Your payment is confirmed. We're getting your order ready.
                        @elseif ($proofSent)
                            We got your payment proof and are checking it against our GCash.
                        @elseif ($released)
                            {{ $closedNote }}
                        @else
                            We've reserved your items while we wait for your GCash payment.
                        @endif
                    </p>

                    <div class="order-chip">
                        <span>Order number</span>
                        <strong>{{ $order->order_number }}</strong>
                        <span>{{ $paid ? 'Total paid' : 'Total to pay' }}</span>
                        <strong>{{ Store::money($total) }}</strong>
                        <span>Payment</span>
                        <strong>{{ Store::paymentLabel($order->payment_method, $order->delivery_method) }}</strong>
                    </div>

                    @if (session('order_notice'))
                        <p class="notice notice-ok" role="status">{{ session('order_notice') }}</p>
                    @endif
                    @if (session('order_error'))
                        <p class="notice" role="alert">{{ session('order_error') }}</p>
                    @endif
                    @if ($order->status === Order::STATUS_EXPIRED)
                        <p class="notice">Already sent the payment? <a href="{{ route('storefront.contact') }}">Contact us</a> with your GCash reference number and we'll sort it out.</p>
                    @endif

                    @if (session('proof_sent'))
                        <p class="notice notice-ok" role="status">Thanks! Your payment proof was sent. We'll confirm it shortly.</p>
                    @endif
                    @if (session('proof_error'))
                        <p class="notice" role="alert">{{ session('proof_error') }}</p>
                    @endif

                    @if ($isCash && ! $released)
                        <ol class="next-steps">
                            <li>
                                <strong>We prepare your order</strong>
                                <span>We'll message or call {{ $order->customer_phone ?: 'you' }} to {{ $isPickup ? 'tell you when it\'s ready for pickup' : 'arrange the delivery time' }}.</span>
                            </li>
                            <li>
                                <strong>Pay cash {{ $isPickup ? 'on pickup' : 'on delivery' }}</strong>
                                <span>Please prepare {{ Store::money($total) }}{{ $isPickup ? ' at '.$store['pickupLocation'] : '' }}. Exact amount helps.</span>
                            </li>
                        </ol>
                    @elseif ($windowPassed && ! $proofSent)
                        <p class="notice">The payment window for this order has passed, so the items may be released. If you already paid, please contact us with your GCash reference number.</p>
                    @elseif ($proofSent && ! $errors->any())
                        <div class="proof-summary">
                            <p class="proof-summary-title">Payment proof received</p>
                            <dl class="summary-lines">
                                <div class="summary-line"><dt>Amount sent</dt><dd>{{ Store::money((float) $payment->proof_amount) }}</dd></div>
                                <div class="summary-line"><dt>Date paid</dt><dd>{{ $payment->proof_paid_on?->format('M j, Y') }}</dd></div>
                                <div class="summary-line"><dt>Reference no.</dt><dd>{{ $payment->reference_number ?: '—' }}</dd></div>
                            </dl>
                            <p class="muted small">Wrong screenshot? <a href="#gcashProof" data-show-proof-form>Upload a new one</a>.</p>
                        </div>
                    @endif

                    @if ($awaitingGcash && ! $windowPassed)
                        <section id="gcashProof" class="gcash-card {{ $showProofForm ? '' : 'hidden' }}" aria-labelledby="gcashProofTitle">
                            <h2 id="gcashProofTitle" class="gcash-card-title">Pay manually via GCash</h2>
                            <p class="gcash-card-text">
                                Scan the QR code below with your GCash app, send <strong>{{ Store::money($total) }}</strong>, then upload a screenshot of your payment as proof. We'll check it against our GCash account shortly.
                                @if ($order->expires_at)
                                    <br><span class="gcash-deadline">Please pay by {{ $order->expires_at->timezone(config('app.timezone'))->format('g:i A') }}, or the items go back on sale.</span>
                                @endif
                            </p>

                            @if (! empty($store['gcashQrUrl']))
                                <img src="{{ $store['gcashQrUrl'] }}" alt="GCash QR code" class="gcash-qr">
                            @endif
                            <p class="gcash-account">
                                GCash <strong>{{ $store['gcashNumber'] }}</strong> · {{ $store['gcashAccountName'] }}
                            </p>

                            <form method="POST" action="{{ route('storefront.payment-proof', $order->order_number) }}" enctype="multipart/form-data" class="gcash-form">
                                @csrf
                                @if ($errors->any())
                                    <p class="form-status error" role="alert">{{ $errors->first() }}</p>
                                @endif
                                <div class="form-grid">
                                    <label class="form-field" for="proofAmount">
                                        <span>Amount sent</span>
                                        <input id="proofAmount" name="amount" type="number" step="0.01" min="1" inputmode="decimal" required
                                               value="{{ old('amount', fmod($total, 1.0) == 0.0 ? (int) $total : number_format($total, 2, '.', '')) }}">
                                    </label>
                                    <label class="form-field" for="proofDate">
                                        <span>Date paid</span>
                                        <input id="proofDate" name="paid_on" type="date" required max="{{ now()->toDateString() }}"
                                               value="{{ old('paid_on', now()->toDateString()) }}">
                                    </label>
                                    <label class="form-field form-field-full" for="proofReference">
                                        <span>GCash reference number <small>(optional)</small></span>
                                        <input id="proofReference" name="reference_number" type="text" maxlength="50" inputmode="numeric" placeholder="e.g. 1234 567 890123"
                                               value="{{ old('reference_number') }}">
                                    </label>
                                    <label class="form-field form-field-full" for="proofFile">
                                        <span>Proof of payment <small>(screenshot)</small></span>
                                        <input id="proofFile" name="proof" type="file" accept="image/png,image/jpeg,image/webp" required>
                                    </label>
                                </div>
                                <button type="submit" class="btn btn-primary">Submit payment proof</button>
                            </form>
                        </section>
                    @endif
                @endif

                {{-- While the GCash proof form is open, "Submit payment proof" is the only action. --}}
                <div id="confirmationActions" class="panel-actions {{ $showProofForm ? 'hidden' : '' }}">
                    <a id="trackOrderButton" href="{{ $trackUrl }}" class="btn btn-primary">Track this order</a>
                    <a href="{{ route('storefront.my-orders') }}" class="btn btn-outline">My orders</a>
                    @if ($released)
                        <a href="{{ route('storefront.home') }}#shop" class="btn btn-outline">Shop again</a>
                    @endif
                </div>
                @if ($canCancel)
                    <div class="panel-cancel">
                        @include('storefront.partials.cancel-order-dialog', ['order' => $order, 'back' => 'confirmation'])
                    </div>
                @endif
            </article>
        </div>
    </main>

    @include('storefront.partials.footer')
</div>
</body>
</html>
