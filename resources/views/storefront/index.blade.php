<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('storefront.partials.head')
</head>
<body class="storefront-body">
<a href="#shop" class="skip-link">Skip to products</a>
<div
    id="storefrontApp"
    data-authenticated="{{ auth()->check() ? '1' : '0' }}"
    data-login-url="{{ route('login') }}"
    data-cart-url="{{ route('storefront.cart') }}"
    data-user-email="{{ auth()->user()?->email }}"
>
    @include('storefront.partials.nav')

    <main>
        <section class="hero">
            <div class="container hero-grid">
                <div class="hero-copy">
                    <p class="eyebrow">This week's drop</p>
                    <h1 class="hero-title">Find it. <span class="text-accent">Call dibs.</span></h1>
                    <p class="hero-lead">
                        Steals way under the usual price — review pieces, local finds and gently tried gems.
                        Every listing tells you exactly what you're getting, and new drops land every week.
                    </p>
                    <div class="hero-actions">
                        <a class="btn btn-primary btn-lg" href="#shop">Shop the drop</a>
                        <a class="btn btn-outline btn-lg" href="#how-it-works">How it works</a>
                    </div>
                    <ul class="hero-points">
                        <li>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6l7-3Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="m9 12 2 2 4-4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            Honest condition on every item
                        </li>
                        <li>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><circle cx="7" cy="17.5" r="1.8" fill="currentColor"/><circle cx="17" cy="17.5" r="1.8" fill="currentColor"/></svg>
                            Free delivery nearby
                        </li>
                        <li>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.8"/><path d="M12 7v5l3 2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                            Limited stock — first dibs wins
                        </li>
                    </ul>
                </div>

                <aside class="spotlight" aria-label="Biggest steal right now">
                    <div id="spotlightCard" class="spotlight-card">
                        <div class="spotlight-media skeleton-block"></div>
                        <div class="spotlight-body">
                            <span class="skeleton-line skeleton-line-sm"></span>
                            <span class="skeleton-line skeleton-line-lg"></span>
                            <span class="skeleton-line skeleton-line-md"></span>
                        </div>
                    </div>
                </aside>
            </div>
        </section>

        <section class="value-strip" aria-label="Why shop with us">
            <div class="container value-grid">
                <div class="value-item">
                    <span class="value-icon" aria-hidden="true">₱</span>
                    <div>
                        <p class="value-title">Way under retail</p>
                        <p class="value-text">The usual price sits right next to ours. Do the math.</p>
                    </div>
                </div>
                <div class="value-item">
                    <span class="value-icon" aria-hidden="true">✓</span>
                    <div>
                        <p class="value-title">No surprises</p>
                        <p class="value-text">Sealed, opened or tried once — we say which, with photos of the real item.</p>
                    </div>
                </div>
                <div class="value-item">
                    <span class="value-icon" aria-hidden="true">⌂</span>
                    <div>
                        <p class="value-title">Free delivery nearby</p>
                        <p class="value-text">{{ $store['freeDeliveryAreas'] }}.</p>
                    </div>
                </div>
            </div>
        </section>

        <section id="shop" class="section shop" aria-labelledby="shopTitle">
            <div class="container">
                <div class="section-head">
                    <div>
                        <h2 id="shopTitle" class="section-title">Shop the drop</h2>
                        <p id="resultsMeta" class="section-sub" aria-live="polite">Loading products…</p>
                    </div>
                </div>

                <div class="toolbar">
                    <label class="search-field">
                        <span class="sr-only">Search products</span>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="11" cy="11" r="7" stroke="currentColor" stroke-width="1.8"/><path d="m20 20-3-3" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                        <input id="searchInput" type="search" placeholder="Search products or brands" autocomplete="off">
                    </label>

                    <label class="select-field">
                        <span class="sr-only">Sort by</span>
                        <select id="sortSelect">
                            <option value="featured">Featured</option>
                            <option value="savings">Biggest savings</option>
                            <option value="latest">Newest</option>
                            <option value="price_asc">Price: low to high</option>
                            <option value="price_desc">Price: high to low</option>
                        </select>
                    </label>

                    <label class="toggle">
                        <input id="availabilityToggle" type="checkbox">
                        <span class="toggle-track" aria-hidden="true"></span>
                        <span>In stock only</span>
                    </label>
                </div>

                <div id="categoryChips" class="chip-row" role="group" aria-label="Filter by category">
                    <button type="button" class="chip active" data-category-id="">All</button>
                </div>

                <div id="errorState" class="notice hidden">
                    <span>We couldn't load products right now.</span>
                    <button id="retryLoadButton" type="button" class="btn btn-outline btn-sm">Try again</button>
                </div>
                <div id="emptyState" class="notice hidden">
                    <span>Nothing here yet. The next drop is coming.</span>
                    <button id="resetFiltersButton" type="button" class="btn btn-outline btn-sm">Clear filters</button>
                </div>

                <div id="productGrid" class="product-grid"></div>

                <div class="grid-footer">
                    <button id="loadMoreButton" type="button" class="btn btn-outline hidden">Show more products</button>
                </div>
            </div>
        </section>

        <section id="drop-alerts" class="section drop-band" aria-labelledby="dropTitle">
            <div class="container drop-band-inner">
                <div class="drop-band-copy">
                    <p class="eyebrow">Never miss a drop</p>
                    <h2 id="dropTitle" class="section-title">Get first dibs on the next drop.</h2>
                    <p class="section-sub">The best finds go in minutes. We'll tell you the moment new ones are live, before we post them anywhere else.</p>
                </div>
                @include('storefront.partials.drop-alert-form', ['source' => 'home'])
            </div>
        </section>

        <section id="how-it-works" class="section section-tint" aria-labelledby="howTitle">
            <div class="container">
                <div class="section-head section-head-center">
                    <p class="eyebrow">How it works</p>
                    <h2 id="howTitle" class="section-title">Score it in three steps</h2>
                </div>
                <ol class="steps">
                    <li class="step">
                        <span class="step-num">1</span>
                        <h3>Spot your steal</h3>
                        <p>Stock is limited. If you like it, cart it before someone else does.</p>
                    </li>
                    <li class="step">
                        <span class="step-num">2</span>
                        <h3>Pay cash or GCash</h3>
                        <p>Pay cash on local delivery or pickup, or scan our GCash QR and upload your receipt. We confirm every payment personally.</p>
                    </li>
                    <li class="step">
                        <span class="step-num">3</span>
                        <h3>We bring it over</h3>
                        <p>Free delivery nearby, or pick it up yourself. Outside the area? We ship.</p>
                    </li>
                </ol>
            </div>
        </section>

        <section id="faq" class="section" aria-labelledby="faqTitle">
            <div class="container faq-wrap">
                <div>
                    <p class="eyebrow">Good to know</p>
                    <h2 id="faqTitle" class="section-title">Before you check out</h2>
                    <p class="section-sub">Can't find your answer? Message us after ordering — we reply fast.</p>
                </div>
                <div class="faq-list">
                    <details class="faq-item" open>
                        <summary>Why are the prices this low?</summary>
                        <p>Most of our finds come from product reviews and small local sellers — single pieces, no mall, no warehouse, no markup. So the price stays low, and the find is yours. Keeping it to yourself is allowed.</p>
                    </details>
                    <details class="faq-item">
                        <summary>Is everything brand-new?</summary>
                        <p>Not always, and we'll never pretend it is. Some items are sealed, some were opened or tried once for a review, and some come from local sellers with no big brand behind them. Every listing has an honest condition note, like "Sealed" or "Tried once", plus photos of the actual item, so you know exactly what you're getting.</p>
                    </details>
                    <details class="faq-item">
                        <summary>Where do you deliver for free?</summary>
                        <p>{{ $store['freeDeliveryAreas'] }}. You can also choose pickup at checkout. Outside that area, shipping is available for a small fee.</p>
                    </details>
                    <details class="faq-item">
                        <summary>How do I pay?</summary>
                        <p>For local delivery or pickup, you can pay cash when you get your order. You can also pay by GCash: after placing your order, scan our QR code, pay, and upload a screenshot. Shipped orders are paid by GCash before we send them. We confirm each GCash payment by hand.</p>
                    </details>
                    <details class="faq-item">
                        <summary>What does the "Retail" price mean?</summary>
                        <p>It's what the product usually sells for in stores or online. Our price is what you pay — the difference is your steal.</p>
                    </details>
                </div>
            </div>
        </section>
    </main>

    @include('storefront.partials.footer')
</div>

<dialog id="productDialog" class="product-dialog" aria-labelledby="dialogTitle">
    <div id="productDialogBody" class="dialog-body"></div>
</dialog>
</body>
</html>
