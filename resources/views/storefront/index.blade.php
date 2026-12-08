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
>
    @include('storefront.partials.nav')

    <main>
        <section class="hero">
            <div class="container hero-grid">
                <div class="hero-copy">
                    <p class="eyebrow">Straight from the review table</p>
                    <h1 class="hero-title">Brand-new products, <span class="text-accent">way below retail.</span></h1>
                    <p class="hero-lead">
                        Brands send us products to feature in our videos. Once filming is done, they're ready for a new home —
                        so we pass them on to our neighbors for a fraction of the store price.
                    </p>
                    <div class="hero-actions">
                        <a class="btn btn-primary btn-lg" href="#shop">Shop the deals</a>
                        <a class="btn btn-outline btn-lg" href="#how-it-works">How it works</a>
                    </div>
                    <ul class="hero-points">
                        <li>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 3l7 3v5c0 4.5-3 8.3-7 10-4-1.7-7-5.5-7-10V6l7-3Z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><path d="m9 12 2 2 4-4" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                            Authentic brand products
                        </li>
                        <li>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M3 7h11v9H3zM14 10h4l3 3v3h-7" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><circle cx="7" cy="17.5" r="1.8" fill="currentColor"/><circle cx="17" cy="17.5" r="1.8" fill="currentColor"/></svg>
                            Free delivery nearby
                        </li>
                        <li>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.8"/><path d="M12 7v5l3 2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                            Honest condition notes
                        </li>
                    </ul>
                </div>

                <aside class="spotlight" aria-label="Biggest saving right now">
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
                        <p class="value-title">Below retail, always</p>
                        <p class="value-text">Every listing shows the original store price next to ours.</p>
                    </div>
                </div>
                <div class="value-item">
                    <span class="value-icon" aria-hidden="true">✓</span>
                    <div>
                        <p class="value-title">The real thing</p>
                        <p class="value-text">Sent directly by the brands — no fakes, no repacks.</p>
                    </div>
                </div>
                <div class="value-item">
                    <span class="value-icon" aria-hidden="true">⌂</span>
                    <div>
                        <p class="value-title">Neighbors deliver free</p>
                        <p class="value-text">{{ $store['freeDeliveryAreas'] }}.</p>
                    </div>
                </div>
            </div>
        </section>

        <section id="shop" class="section shop" aria-labelledby="shopTitle">
            <div class="container">
                <div class="section-head">
                    <div>
                        <h2 id="shopTitle" class="section-title">Shop the deals</h2>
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
                    <span>Nothing matches those filters yet. New samples are added often.</span>
                    <button id="resetFiltersButton" type="button" class="btn btn-outline btn-sm">Clear filters</button>
                </div>

                <div id="productGrid" class="product-grid"></div>

                <div class="grid-footer">
                    <button id="loadMoreButton" type="button" class="btn btn-outline hidden">Show more products</button>
                </div>
            </div>
        </section>

        <section id="how-it-works" class="section section-tint" aria-labelledby="howTitle">
            <div class="container">
                <div class="section-head section-head-center">
                    <p class="eyebrow">How it works</p>
                    <h2 id="howTitle" class="section-title">Order in three easy steps</h2>
                </div>
                <ol class="steps">
                    <li class="step">
                        <span class="step-num">1</span>
                        <h3>Pick your finds</h3>
                        <p>Browse what's in stock. Most items are one-of-a-kind, so add them to your cart before someone else does.</p>
                    </li>
                    <li class="step">
                        <span class="step-num">2</span>
                        <h3>Pay with GCash</h3>
                        <p>Place your order and send payment to our GCash. We check every payment by hand and confirm your order.</p>
                    </li>
                    <li class="step">
                        <span class="step-num">3</span>
                        <h3>We bring it over</h3>
                        <p>Free delivery for neighbors nearby, or pick it up yourself. Outside the area? We can ship it for a small fee.</p>
                    </li>
                </ol>
            </div>
        </section>

        <section id="faq" class="section" aria-labelledby="faqTitle">
            <div class="container faq-wrap">
                <div>
                    <p class="eyebrow">Good to know</p>
                    <h2 id="faqTitle" class="section-title">Questions neighbors ask</h2>
                    <p class="section-sub">Can't find your answer? Message us after ordering — we're just down the street.</p>
                </div>
                <div class="faq-list">
                    <details class="faq-item" open>
                        <summary>Why are the prices so low?</summary>
                        <p>These products were sent to us free by brands for review content. We're not trying to profit from them — we'd rather they get used than sit in a storage box.</p>
                    </details>
                    <details class="faq-item">
                        <summary>Are the products new?</summary>
                        <p>Most are sealed or opened only to film. Every listing has an honest condition note, like "Sealed" or "Tried once for review", so you know exactly what you're getting.</p>
                    </details>
                    <details class="faq-item">
                        <summary>Where do you deliver for free?</summary>
                        <p>{{ $store['freeDeliveryAreas'] }}. You can also choose pickup at checkout. Outside that area, shipping is available for a small fee.</p>
                    </details>
                    <details class="faq-item">
                        <summary>How do I pay?</summary>
                        <p>Send payment via GCash after placing your order and add the reference number. We confirm each payment by hand before your order goes out.</p>
                    </details>
                    <details class="faq-item">
                        <summary>What does the "Retail" price mean?</summary>
                        <p>It's what the product usually sells for in stores or online. Our price is what you pay — the difference is your savings.</p>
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
