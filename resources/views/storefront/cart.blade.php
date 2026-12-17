<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('storefront.partials.head', ['pageTitle' => 'Cart & checkout'])
</head>
<body class="storefront-body">
<div id="cartPage" data-shipping-fee="{{ $store['shippingFee'] }}">
    @include('storefront.partials.nav')

    <main class="section section-tight">
        <div class="container">
            <div class="page-head">
                <h1 class="page-title">Cart &amp; checkout</h1>
                <p class="section-sub">Review your picks, choose delivery, and place your order.</p>
            </div>

            <div class="checkout-layout">
                <div class="checkout-main">
                    <section class="card" aria-labelledby="cartItemsTitle">
                        <div class="card-head">
                            <h2 id="cartItemsTitle" class="card-title">Your items</h2>
                            <div class="card-head-actions">
                                <span id="cartItemCountLabel" class="muted"></span>
                                <button id="clearCartButton" type="button" class="link-btn">Clear cart</button>
                            </div>
                        </div>
                        <div id="cartEmptyState" class="empty hidden">
                            <p class="empty-title">Your cart is empty</p>
                            <p class="muted">Steals are waiting in the shop — stock is limited, so call dibs early.</p>
                            <a href="{{ route('storefront.home') }}#shop" class="btn btn-primary">Browse products</a>
                        </div>
                        <div id="cartItems" class="cart-items"></div>
                    </section>

                    <section id="cartAddOns" class="card addons hidden" aria-labelledby="cartAddOnsTitle">
                        <div class="card-head">
                            <h2 id="cartAddOnsTitle" class="card-title">Add these too</h2>
                            <span class="muted small">Little extras, delivered with this order</span>
                        </div>
                        <div id="cartAddOnsList" class="addon-list"></div>
                    </section>

                    <form id="checkoutForm" class="card checkout-form" novalidate>
                        <h2 class="card-title">Delivery</h2>
                        <fieldset class="option-group">
                            <legend class="sr-only">Delivery method</legend>
                            <label class="option-card">
                                <input type="radio" name="delivery_method" value="local_delivery" checked>
                                <span class="option-body">
                                    <span class="option-title">Free local delivery <span class="pill pill-save">Free</span></span>
                                    <span class="option-text">{{ $store['freeDeliveryAreas'] }}</span>
                                </span>
                            </label>
                            <label class="option-card">
                                <input type="radio" name="delivery_method" value="pickup">
                                <span class="option-body">
                                    <span class="option-title">Pick up <span class="pill pill-save">Free</span></span>
                                    <span class="option-text">{{ $store['pickupLocation'] }}</span>
                                </span>
                            </label>
                            <label class="option-card">
                                <input type="radio" name="delivery_method" value="shipping">
                                <span class="option-body">
                                    <span class="option-title">Ship outside our area
                                        <span class="pill">{{ $store['shippingFee'] > 0 ? '₱'.number_format($store['shippingFee'], 2) : 'Fee confirmed by message' }}</span>
                                    </span>
                                    <span class="option-text">We'll send it by courier to your address.</span>
                                </span>
                            </label>
                        </fieldset>

                        <h2 class="card-title">Your details</h2>
                        <div class="form-grid">
                            <label class="form-field" for="checkoutName">
                                <span>Full name</span>
                                <input id="checkoutName" name="customer_name" type="text" maxlength="255" autocomplete="name" value="{{ auth()->user()?->name }}" required>
                            </label>

                            <label class="form-field" for="checkoutPhone">
                                <span>Mobile number <small>(for delivery)</small></span>
                                <input id="checkoutPhone" name="customer_phone" type="tel" maxlength="50" autocomplete="tel" placeholder="09XX XXX XXXX">
                            </label>

                            <label class="form-field form-field-full" for="checkoutEmail">
                                <span>Email <small>(from your account)</small></span>
                                <input id="checkoutEmail" name="customer_email" type="email" maxlength="255" autocomplete="email" value="{{ auth()->user()?->email }}" readonly required>
                            </label>

                            <label id="addressField" class="form-field form-field-full" for="checkoutAddress">
                                <span>Delivery address</span>
                                <textarea id="checkoutAddress" name="shipping_address" rows="2" maxlength="2000" autocomplete="street-address" placeholder="Block, lot, street, and landmark" required></textarea>
                            </label>

                            <label class="form-field form-field-full" for="checkoutNotes">
                                <span>Notes <small>(optional)</small></span>
                                <textarea id="checkoutNotes" name="notes" rows="2" maxlength="2000" placeholder="Preferred delivery time, gate color, etc."></textarea>
                            </label>
                        </div>

                        <h2 class="card-title">Payment</h2>
                        <fieldset class="option-group">
                            <legend class="sr-only">Payment method</legend>
                            <label id="payOptionCod" class="option-card">
                                <input type="radio" name="payment_method" value="cod" checked>
                                <span class="option-body">
                                    <span class="option-title"><span id="payCodTitle">Cash on delivery</span></span>
                                    <span id="payCodText" class="option-text">Pay in cash when we hand over your order.</span>
                                </span>
                            </label>
                            <label class="option-card">
                                <input type="radio" name="payment_method" value="gcash">
                                <span class="option-body">
                                    <span class="option-title"><span class="pay-method">GCash</span></span>
                                    <span class="option-text">After placing your order, scan our QR code, pay, and upload a screenshot. We confirm every payment by hand.</span>
                                </span>
                            </label>
                        </fieldset>
                        <p id="payShippingNote" class="pay-note hidden">Shipped orders are paid by GCash before we send them. You'll get our QR code right after placing your order.</p>
                    </form>
                </div>

                <aside class="checkout-aside">
                    <div class="card summary-card">
                        <h2 class="card-title">Order summary</h2>
                        <dl class="summary-lines">
                            <div class="summary-line"><dt>Retail value</dt><dd id="summaryRetail" class="strike">₱0</dd></div>
                            <div class="summary-line"><dt>Subtotal (<span id="summaryItems">0</span> items)</dt><dd id="summarySubtotal">₱0</dd></div>
                            <div class="summary-line"><dt>Delivery</dt><dd id="summaryDelivery">Free</dd></div>
                            <div id="summaryPointsLine" class="summary-line summary-discount hidden"><dt>Points used <span id="summaryPointsCount" class="muted small"></span></dt><dd id="summaryPoints">−₱0</dd></div>
                            <div id="summaryDiscountLine" class="summary-line summary-discount hidden"><dt>Discount <span id="summaryDiscountName" class="muted small"></span></dt><dd id="summaryDiscount">−₱0</dd></div>
                            <div class="summary-line summary-total"><dt>Total</dt><dd id="summaryTotal">₱0</dd></div>
                        </dl>
                        <p id="summarySavings" class="savings-banner hidden"></p>

                        <div class="promo-box">
                            <div id="promoApplied" class="promo-applied hidden">
                                <span><span class="promo-tag" id="promoAppliedCode"></span> <span id="promoAppliedLabel" class="muted small"></span></span>
                                <button id="promoRemove" type="button" class="link-btn">Remove</button>
                            </div>
                            <div id="promoEntry" class="promo-entry">
                                <label for="promoInput" class="sr-only">Promo code</label>
                                <input id="promoInput" type="text" maxlength="50" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="Promo code">
                                <button id="promoApply" type="button" class="btn btn-outline btn-sm">Apply</button>
                            </div>
                            <p id="promoMessage" class="promo-message hidden" role="status" aria-live="polite"></p>
                        </div>

                        <div id="rewardsBox" class="rewards-box hidden">
                            <label id="rewardsUseRow" class="rewards-use hidden">
                                <input id="rewardsUse" type="checkbox">
                                <span><span id="rewardsUseText"></span><span id="rewardsBalanceText" class="muted small"></span></span>
                            </label>
                            <p id="rewardsEarnText" class="rewards-earn"></p>
                        </div>

                        <div id="checkoutStatus" class="form-status hidden" role="status" aria-live="polite"></div>

                        <button id="checkoutButton" type="submit" form="checkoutForm" class="btn btn-primary btn-lg btn-block" disabled>Place order</button>
                        <p class="fine-print">Final prices and stock are confirmed when you place the order. You'll get an order number to track it.</p>
                        <p class="fine-print">By placing your order, you agree to our <a href="{{ route('storefront.terms') }}" target="_blank">Terms</a> and <a href="{{ route('storefront.privacy') }}" target="_blank">Privacy Policy</a>.</p>
                    </div>
                </aside>
            </div>
        </div>
    </main>

    @include('storefront.partials.footer')
</div>
</body>
</html>
