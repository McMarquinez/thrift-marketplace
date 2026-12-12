<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('storefront.partials.head', ['pageTitle' => 'Terms & Conditions', 'metaDescription' => 'The terms for buying from '.$store['name'].': orders, payment, delivery, returns and rewards.'])
</head>
<body class="storefront-body">
<div id="termsPage">
    @include('storefront.partials.nav')

    <main class="section section-tight">
        <div class="container narrow">
            <article class="card legal-doc">
                <p class="eyebrow">Legal</p>
                <h1 class="page-title">Terms &amp; Conditions</h1>
                <p class="legal-updated">Last updated {{ $store['policiesUpdated'] }}</p>

                <p>
                    These terms apply when you use this website and buy from {{ $store['name'] }}. By creating an
                    account or placing an order, you agree to them. Nothing here takes away your rights under the
                    Consumer Act of the Philippines or other laws that protect buyers.
                </p>

                <h2>1. Who we are</h2>
                @include('storefront.partials.legal-contact')

                <h2>2. Your account</h2>
                <ul>
                    <li>Give your real name and contact details so we can deliver your order.</li>
                    <li>Keep your password to yourself. You're responsible for orders placed from your account.</li>
                    <li>You must be 18 or older, or have a parent or guardian's permission, to place an order.</li>
                </ul>

                <h2>3. Our products</h2>
                <ul>
                    <li><strong>Where items come from.</strong> Our items come from product reviews, brand partners and small local sellers. Some carry a well-known brand and some have no brand at all. We never pass off a copy as a brand-name item.</li>
                    <li><strong>Condition.</strong> Not every item is brand-new: some were opened or tried, for example for a review. Every listing has a condition note, such as "Sealed", "Opened, never used" or "Tried once". Read it before you buy, because it describes that exact item.</li>
                    <li><strong>Photos.</strong> We photograph the actual item or the same product. Colors may look slightly different on your screen.</li>
                    <li><strong>Expiry dates.</strong> For skincare, makeup and other items with an expiry date, we show the date on the listing or the packaging.</li>
                    <li><strong>Retail price.</strong> The crossed-out "Retail" price is the item's usual store or online price when we listed it. Our price is what you pay.</li>
                </ul>

                <h2>4. Prices and availability</h2>
                <ul>
                    <li>All prices are in Philippine pesos (₱).</li>
                    <li>Most items are one of one. Adding an item to your cart doesn't hold it. It's yours once you place the order, as long as you pay in time (see below).</li>
                    <li>If we make a clear mistake on a price or listing, we may cancel the order and give you a full refund of anything you paid.</li>
                </ul>

                <h2>5. Payment</h2>
                <ul>
                    <li>We accept GCash for all orders, and cash for local delivery and pickup. Pay GCash only to the QR code or number shown on your order.</li>
                    <li>Cash orders are paid in full when you receive or pick up your items.</li>
                    <li>
                        For GCash, please pay and upload your proof of payment within <strong>{{ $store['paymentWindowMinutes'] }} minutes</strong> of placing your order. If we don't receive
                        payment in time, the order is cancelled automatically and the items go back on sale.
                    </li>
                    <li>We check every payment by hand. Your order is confirmed once we've matched your payment.</li>
                </ul>

                <h2>6. Delivery and pickup</h2>
                <ul>
                    <li><strong>Free local delivery:</strong> {{ $store['freeDeliveryAreas'] }}.</li>
                    <li><strong>Pickup:</strong> free. We'll message you the exact spot and time.</li>
                    <li>
                        <strong>Shipping:</strong> available outside our delivery area
                        @if ($store['shippingFee'] > 0) for a {{ \App\Support\Store::money($store['shippingFee']) }} fee, @else for a fee, @endif
                        shown at checkout. Courier delivery times are estimates.
                    </li>
                    <li>Please check your items when you receive them, and keep your order number.</li>
                </ul>

                <h2 id="returns">7. Returns and refunds</h2>
                <p>
                    If your item arrives <strong>wrong, damaged, not as described in its listing, or not the genuine brand it was listed as</strong>,
                    tell us within <strong>{{ $store['returnWindowDays'] }} {{ \Illuminate\Support\Str::plural('day', $store['returnWindowDays']) }}</strong>
                    of receiving it, with your order number and photos. We'll offer a replacement if we have one, or a full refund,
                    including any shipping fee you paid.
                </p>
                <ul>
                    <li>We may ask you to return the item first. For local orders we'll pick it up; for shipped orders we'll cover the return shipping.</li>
                    <li>Refunds are sent by GCash within 7 days after we approve them.</li>
                    <li>
                        Because our items are limited and many are beauty or personal-care products, we can't accept returns just
                        because you changed your mind, especially for items that have been opened or used. This doesn't affect
                        your rights if an item is defective or not as described.
                    </li>
                </ul>

                <h2>8. Cancellations</h2>
                <ul>
                    <li><strong>Before paying:</strong> just don't pay. The order cancels itself after the payment window.</li>
                    <li><strong>After paying, before it's sent out:</strong> message us and we'll cancel it and refund you in full.</li>
                    <li><strong>After it's sent out or handed over:</strong> the order can no longer be cancelled; section 7 applies.</li>
                    <li>We may cancel an order if payment isn't received, if the item turns out to be unavailable, or if we suspect fraud. If you've paid, we refund you in full.</li>
                </ul>

                @if ($store['loyaltyEnabled'])
                    <h2>9. Rewards points</h2>
                    <ul>
                        <li>You earn points on the items you pay for (not on shipping) once we confirm your payment.</li>
                        <li>Points can pay for part of a future order, up to the limit shown in your cart. They have no cash value and can't be transferred or exchanged for money.</li>
                        <li>If an order is cancelled or refunded, the points it earned are taken back and any points it used are returned. This can bring your balance below zero until you earn more.</li>
                        <li>We may change or end the rewards program. If we do, we'll give notice on the website first, and you'll have a fair chance to use the points you already have.</li>
                    </ul>
                @endif

                <h2>{{ $store['loyaltyEnabled'] ? '10' : '9' }}. Promo codes</h2>
                <ul>
                    <li>One promotion per order. Each one has its own conditions, such as a minimum spend or end date, shown when you apply it.</li>
                    <li>Promo codes have no cash value. We may end a promotion at any time, but an order already placed keeps its discount.</li>
                </ul>

                <h2>{{ $store['loyaltyEnabled'] ? '11' : '10' }}. Fair use</h2>
                <p>
                    Don't use false details, place orders you don't intend to pay for, use bots or scripts to grab items,
                    or try to break or misuse the website. We may close accounts that do.
                </p>

                <h2>{{ $store['loyaltyEnabled'] ? '12' : '11' }}. Our responsibility</h2>
                <p>
                    We do our best to describe every item honestly and to deliver on time. As far as the law allows, our
                    responsibility for any order is limited to the amount you paid for it. This doesn't limit any
                    responsibility we can't legally limit.
                </p>

                <h2>{{ $store['loyaltyEnabled'] ? '13' : '12' }}. Disputes</h2>
                <p>
                    These terms are governed by the laws of the Philippines. If something goes wrong, please contact us first.
                    We'll try to fix it quickly and fairly. You may also bring a complaint to the Department of Trade and Industry (DTI).
                </p>

                <h2>{{ $store['loyaltyEnabled'] ? '14' : '13' }}. Changes to these terms</h2>
                <p>
                    We may update these terms. The date at the top shows the latest version. Orders are covered by the
                    terms in place when you placed them.
                </p>

                <p class="legal-see-also">See also our <a href="{{ route('storefront.privacy') }}">Privacy Policy</a>.</p>
            </article>
        </div>
    </main>

    @include('storefront.partials.footer')
</div>
</body>
</html>
