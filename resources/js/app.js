import './bootstrap';

/* ------------------------------------------------------------------ *
 * Shared helpers
 * ------------------------------------------------------------------ */

const CART_KEY = 'tm_cart';

const formatMoney = (value) =>
    new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP',
        minimumFractionDigits: 0,
        maximumFractionDigits: 2,
    }).format(Number(value || 0));

const escapeHtml = (value) =>
    String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

const getCart = () => {
    try {
        const value = localStorage.getItem(CART_KEY);
        const parsed = value ? JSON.parse(value) : [];
        return Array.isArray(parsed) ? parsed : [];
    } catch {
        return [];
    }
};

const saveCart = (cart) => {
    try {
        localStorage.setItem(CART_KEY, JSON.stringify(cart));
    } catch {
        /* storage unavailable: cart lives for this page only */
    }
};

const cartQuantity = (cart) => cart.reduce((sum, item) => sum + Number(item.quantity || 0), 0);

const updateCartBadge = (cart = getCart()) => {
    const badge = document.getElementById('cartCount');
    if (!badge) return;
    const count = cartQuantity(cart);
    badge.textContent = String(count);
    badge.dataset.count = String(count);
};

const getCsrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

const resolveImage = (path) => {
    if (!path) return '';
    if (/^(https?:)?\/\//.test(path) || path.startsWith('/') || path.startsWith('data:')) return path;
    return `/storage/${path}`;
};

// Square 600px copy of the cover (framed by its crop): for cards, cart and add-ons.
const productImage = (product) => {
    const image = product?.primary_image || product?.images?.[0];
    return resolveImage(image?.card_path || image?.path || '');
};

// The open modal <dialog>, if any. Modal dialogs sit in the browser's top layer
// (no z-index can beat them) and make everything outside them inert.
const openModal = () => [...document.querySelectorAll('dialog[open]')].pop() || null;

// Points keep up to 2 decimals: 1.5, 12, 1,234.25.
const formatPoints = (value) => Number(value || 0).toLocaleString(undefined, { maximumFractionDigits: 2 });

let toastTimer;
let toastHideTimer;
const showToast = (html) => {
    const toast = document.getElementById('toast');
    if (!toast) return;
    const supportsPopover = typeof toast.showPopover === 'function';

    // Live inside the open modal so the toast (and its links) stay clickable,
    // and open as a popover so it is drawn above the modal.
    const host = openModal() || document.body;
    if (toast.parentElement !== host) {
        if (supportsPopover && toast.matches(':popover-open')) toast.hidePopover();
        host.appendChild(toast);
    }

    clearTimeout(toastTimer);
    clearTimeout(toastHideTimer);
    toast.innerHTML = html;
    toast.hidden = false;
    if (supportsPopover) {
        toast.popover = 'manual';
        if (!toast.matches(':popover-open')) toast.showPopover();
    }
    requestAnimationFrame(() => toast.classList.add('show'));
    toastTimer = setTimeout(() => {
        toast.classList.remove('show');
        toastHideTimer = setTimeout(() => {
            if (supportsPopover && toast.matches(':popover-open')) toast.hidePopover();
            toast.hidden = true;
        }, 250);
    }, 3200);
};

const placeholderMarkup = (name) => `
    <div class="img-placeholder" aria-hidden="true">
        <span>${escapeHtml(String(name || '?').trim().charAt(0).toUpperCase())}</span>
    </div>
`;

const priceBlock = (product, { size = '' } = {}) => {
    const retail = Number(product.retail_price || 0);
    const savings = Number(product.savings_amount || 0);
    if (availabilityOf(product) === 'sold') {
        // Bragging rights: what someone else paid.
        return `
            <div class="price price-sold ${size}">
                <span class="price-label">Scored for</span>
                <span class="price-now">${formatMoney(product.price)}</span>
                ${retail > 0 ? `<span class="price-was"><span class="sr-only">Retail price </span>${formatMoney(retail)}</span>` : ''}
            </div>
            ${savings > 0 ? `<p class="price-save">Someone saved ${formatMoney(savings)}</p>` : ''}
        `;
    }
    return `
        <div class="price ${size}">
            <span class="price-now">${formatMoney(product.price)}</span>
            ${retail > 0 ? `<span class="price-was"><span class="sr-only">Retail price </span>${formatMoney(retail)}</span>` : ''}
        </div>
        ${savings > 0 ? `<p class="price-save">You save ${formatMoney(savings)}</p>` : ''}
    `;
};

// "available", "reserved" (held by someone paying now; may come back) or "sold".
const availabilityOf = (product) => product?.availability
    || (Number(product?.available_quantity || 0) > 0 ? 'available' : 'sold');

const stockLabel = (qty, state = qty > 0 ? 'available' : 'sold') => {
    if (state === 'sold') return '<span class="stock stock-out">Sold</span>';
    if (state === 'reserved') return '<span class="stock stock-reserved">Reserved</span>';
    if (qty <= 0) return '<span class="stock stock-out">Sold out</span>';
    if (qty === 1) return '<span class="stock stock-low">Only 1 left</span>';
    if (qty <= 3) return `<span class="stock stock-low">Only ${qty} left</span>`;
    return `<span class="stock stock-ok">${qty} in stock</span>`;
};

const statusBadge = (status) => {
    if (status === 'sold') return '<span class="badge-sold" aria-hidden="true">Sold</span>';
    if (status === 'reserved') return '<span class="badge-reserved" aria-hidden="true">Reserved</span>';
    return '';
};

const statusNote = (status) => {
    if (status === 'sold') return '<p class="status-note status-note-sold"><strong>You missed this one.</strong> Someone scored it. Get an alert when the next drop is live, so you\'re first next time.</p>';
    if (status === 'reserved') return '<p class="status-note status-note-reserved"><strong>Someone is checking out with this.</strong> If they don\'t pay in time, it goes back on sale. Check back soon, or get an alert for the next drop.</p>';
    return '';
};

const buttonLabel = (status) => ({ sold: 'Sold', reserved: 'Reserved' }[status] || 'Add to cart');

const humanize = (value) => String(value || '').replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());

/* Add a product (API shape) to the cart. Guests are sent to log in first. */
const addProductToCart = (product, { isAuthenticated, loginUrl, cartUrl, redirect }) => {
    if (!isAuthenticated) {
        window.location.href = `${loginUrl}?redirect=${encodeURIComponent(redirect)}`;
        return;
    }

    const available = Number(product.available_quantity || 0);
    if (available <= 0) return;

    const cart = getCart();
    const existing = cart.find((item) => Number(item.product_id) === Number(product.id));
    if (existing) {
        if (existing.quantity >= available) {
            showToast(`Only ${available} available — it's all in your cart. <a href="${cartUrl}">View cart</a>`);
            return;
        }
        existing.quantity += 1;
        existing.price = Number(product.price || 0);
        existing.retail_price = Number(product.retail_price || 0);
        existing.available_quantity = available;
    } else {
        cart.push({
            product_id: Number(product.id),
            name: product.name,
            slug: product.slug,
            price: Number(product.price || 0),
            retail_price: Number(product.retail_price || 0),
            image: productImage(product),
            condition_label: product.condition_label || '',
            quantity: 1,
            available_quantity: available,
        });
    }

    saveCart(cart);
    updateCartBadge(cart);
    showToast(`<strong>Added:</strong> ${escapeHtml(product.name)} <a href="${cartUrl}">View cart →</a>`);
};

/* Sharing: phone share sheet when available (Messenger, Viber…), else copy the link. */
const productUrl = (product) => `${window.location.origin}/p/${encodeURIComponent(product.slug)}`;

const shareText = (product) => {
    const retail = Number(product.retail_price || 0);
    return `${product.name} — ${formatMoney(product.price)}${retail > 0 ? ` (retail ${formatMoney(retail)})` : ''}`;
};

const shareRowMarkup = (product) => {
    const url = productUrl(product);
    return `
        <div class="share-row" data-share data-share-url="${escapeHtml(url)}" data-share-title="${escapeHtml(product.name)}" data-share-text="${escapeHtml(shareText(product))}">
            <span class="share-label">Gatekeep it — or put a friend on</span>
            <div class="share-buttons">
                <button type="button" class="share-btn" data-share-native ${navigator.share ? '' : 'hidden'}>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 15V3m0 0L7.5 7.5M12 3l4.5 4.5M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    Share
                </button>
                <button type="button" class="share-btn" data-share-copy>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M10 14a4.5 4.5 0 0 0 6.4 0l3-3a4.5 4.5 0 0 0-6.4-6.4l-1 1M14 10a4.5 4.5 0 0 0-6.4 0l-3 3a4.5 4.5 0 0 0 6.4 6.4l1-1" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
                    <span data-share-copy-label>Copy link</span>
                </button>
                <a class="share-btn" href="https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(url)}" target="_blank" rel="noopener">
                    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M13.5 21v-7.5h2.5l.4-3h-2.9V8.6c0-.9.3-1.5 1.5-1.5h1.5V4.4c-.3 0-1.2-.1-2.2-.1-2.2 0-3.7 1.3-3.7 3.8v2.4H8v3h2.6V21h2.9Z"/></svg>
                    Facebook
                </a>
            </div>
        </div>`;
};

const copyText = async (text, near = null) => {
    try {
        await navigator.clipboard.writeText(text);
        return true;
    } catch {
        // Fallback: select a hidden field and copy. It must sit inside the open
        // modal (if any): everything outside a modal dialog is inert, so a field
        // in <body> can't be selected and the copy silently fails.
        const field = document.createElement('textarea');
        field.value = text;
        field.setAttribute('readonly', '');
        field.style.position = 'fixed';
        field.style.top = '0';
        field.style.left = '0';
        field.style.opacity = '0';
        (near?.closest('dialog') || openModal() || document.body).appendChild(field);
        field.focus();
        field.select();
        let ok = false;
        try { ok = document.execCommand('copy'); } catch { ok = false; }
        field.remove();
        near?.focus?.();
        return ok;
    }
};

/* ------------------------------------------------------------------ *
 * Our own dialogs (never the browser's confirm/alert/prompt)
 * ------------------------------------------------------------------ */

/**
 * Ask a yes/no question in a modal. Resolves true when confirmed.
 * tone: 'primary' (default) or 'danger'.
 */
const confirmDialog = ({ title = 'Are you sure?', message = '', ok = 'Confirm', cancel = 'Cancel', tone = 'primary' } = {}) => new Promise((resolve) => {
    const dialog = document.createElement('dialog');
    dialog.className = 'confirm-dialog';
    dialog.setAttribute('aria-labelledby', 'confirmDialogTitle');
    dialog.innerHTML = `
        <form method="dialog" class="confirm-dialog-body">
            <h2 id="confirmDialogTitle" class="confirm-dialog-title">${escapeHtml(title)}</h2>
            ${message ? `<p class="confirm-dialog-text">${escapeHtml(message)}</p>` : ''}
            <div class="confirm-dialog-actions">
                <button type="submit" value="cancel" class="btn btn-outline">${escapeHtml(cancel)}</button>
                <button type="submit" value="ok" class="btn ${tone === 'danger' ? 'btn-danger' : 'btn-primary'}" autofocus>${escapeHtml(ok)}</button>
            </div>
        </form>`;
    (openModal() || document.body).appendChild(dialog);
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close('cancel'); // click on the backdrop
    });
    dialog.addEventListener('close', () => {
        resolve(dialog.returnValue === 'ok');
        dialog.remove();
    }, { once: true });
    dialog.showModal();
});

/** Show a link the visitor can copy by hand, when the clipboard is blocked. */
const copyLinkDialog = (url) => {
    const dialog = document.createElement('dialog');
    dialog.className = 'confirm-dialog';
    dialog.setAttribute('aria-labelledby', 'copyDialogTitle');
    dialog.innerHTML = `
        <form method="dialog" class="confirm-dialog-body">
            <h2 id="copyDialogTitle" class="confirm-dialog-title">Copy this link</h2>
            <p class="confirm-dialog-text">Your browser didn't let us copy it. Press and hold (or Ctrl+C) to copy:</p>
            <input class="confirm-dialog-field" type="text" readonly value="${escapeHtml(url)}" aria-label="Link to copy">
            <div class="confirm-dialog-actions">
                <button type="submit" class="btn btn-primary">Done</button>
            </div>
        </form>`;
    (openModal() || document.body).appendChild(dialog);
    dialog.addEventListener('close', () => dialog.remove(), { once: true });
    dialog.showModal();
    const field = dialog.querySelector('input');
    field.focus();
    field.select();
};

/* Plain (non-JS) forms: show progress on the button and block double clicks. */
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || form.method === 'dialog' || 'noLoading' in form.dataset) return;
    if (form.dataset.submitting === '1') {
        event.preventDefault();
        return;
    }
    const button = event.submitter || form.querySelector('[type="submit"]');
    // Wait until every handler has run: forms sent by script cancel the
    // submit and show their own progress.
    setTimeout(() => {
        if (event.defaultPrevented) return;
        form.dataset.submitting = '1';
        if (button) {
            button.classList.add('is-loading');
            button.setAttribute('aria-busy', 'true');
        }
    }, 0);
});

window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;
    document.querySelectorAll('form[data-submitting]').forEach((form) => { delete form.dataset.submitting; });
    document.querySelectorAll('.is-loading[aria-busy]').forEach((button) => {
        button.classList.remove('is-loading');
        button.removeAttribute('aria-busy');
    });
});

/* "Notify me for the next drop": send in the background, answer inline. */
document.addEventListener('submit', async (event) => {
    const form = event.target.closest('[data-drop-alert-form]');
    if (!form) return;
    event.preventDefault();

    const status = form.querySelector('.drop-form-status');
    const error = form.querySelector('.drop-form-error');
    const button = form.querySelector('button[type="submit"]');
    const email = form.querySelector('input[name="email"]');
    const say = (text, isError = false) => {
        status.textContent = text;
        status.classList.toggle('is-error', isError);
    };
    error?.remove();

    if (!email.value.trim() || !email.checkValidity()) {
        say('Enter a valid email so we can tell you about the next drop.', true);
        email.focus();
        return;
    }

    button.disabled = true;
    try {
        const response = await fetch(form.action, {
            method: 'POST',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': getCsrfToken() },
            body: new FormData(form),
        });
        const json = await response.json().catch(() => ({}));
        if (!response.ok) {
            const first = json.errors ? Object.values(json.errors)[0]?.[0] : null;
            say(response.status === 429 ? 'Too many tries. Please wait a minute.' : (first || json.message || 'Something went wrong. Please try again.'), true);
            button.disabled = false;
            return;
        }
        form.classList.add('is-done');
        say(json.message || "You're on the list.");
    } catch {
        say('Network problem. Please try again.', true);
        button.disabled = false;
    }
});

// Sign-up form for the quick view (sold or reserved items).
const dropAlertFormMarkup = (source, productId) => {
    const email = escapeHtml(document.getElementById('storefrontApp')?.dataset.userEmail || '');
    return `
        <form method="POST" action="/drop-alerts" class="drop-form drop-form-compact" data-drop-alert-form novalidate>
            <input type="hidden" name="source" value="${escapeHtml(source)}">
            <input type="hidden" name="product_id" value="${Number(productId)}">
            <label class="hp-field" aria-hidden="true">Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
            <div class="drop-form-fields">
                <label class="drop-field"><span class="sr-only">Email</span>
                    <input type="email" name="email" required maxlength="255" autocomplete="email" placeholder="Your email" value="${email}">
                </label>
                <button type="submit" class="btn btn-primary">Notify me</button>
            </div>
            <p class="drop-form-status" role="status" aria-live="polite"></p>
            <p class="drop-form-fine">One email per drop. Unsubscribe anytime.</p>
        </form>`;
};

/* Header account menu: close it on a click outside or Escape. */
document.addEventListener('click', (event) => {
    document.querySelectorAll('[data-account-menu][open]').forEach((menu) => {
        if (!menu.contains(event.target)) menu.open = false;
    });
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    document.querySelectorAll('[data-account-menu][open]').forEach((menu) => {
        menu.open = false;
        menu.querySelector('summary')?.focus();
    });
});

if (navigator.share) {
    document.querySelectorAll('[data-share-native]').forEach((button) => { button.hidden = false; });
}

document.addEventListener('click', async (event) => {
    const row = event.target.closest('[data-share]');
    if (!row) return;
    const url = row.dataset.shareUrl;

    if (event.target.closest('[data-share-native]') && navigator.share) {
        try {
            await navigator.share({ title: row.dataset.shareTitle, text: row.dataset.shareText, url });
        } catch {
            /* user closed the share sheet */
        }
        return;
    }

    const copyButton = event.target.closest('[data-share-copy]');
    if (copyButton) {
        const ok = await copyText(url, copyButton);
        const label = copyButton.querySelector('[data-share-copy-label]');
        if (!ok) {
            copyLinkDialog(url);
            return;
        }
        showToast('Link copied — paste it in your group chat.');
        if (label) {
            label.textContent = 'Copied!';
            setTimeout(() => { label.textContent = 'Copy link'; }, 2000);
        }
    }
});

/* Simple dialogs (e.g. "Cancel order"): [data-open-dialog="id"] opens, [data-close-dialog] closes. */
document.addEventListener('click', (event) => {
    const opener = event.target.closest('[data-open-dialog]');
    if (opener) {
        const dialog = document.getElementById(opener.getAttribute('data-open-dialog'));
        if (dialog && typeof dialog.showModal === 'function' && !dialog.open) dialog.showModal();
        return;
    }
    const closer = event.target.closest('[data-close-dialog]');
    if (closer) {
        closer.closest('dialog')?.close();
        return;
    }
    // Click on the backdrop closes it.
    if (event.target instanceof HTMLDialogElement && event.target.matches('.cancel-dialog')) {
        event.target.close();
    }
});
// Re-open a form dialog that came back with an error.
document.querySelectorAll('dialog[data-open-on-load]').forEach((dialog) => {
    if (typeof dialog.showModal === 'function') dialog.showModal();
});

/* Password show/hide on auth pages */
document.querySelectorAll('[data-toggle-password]').forEach((button) => {
    button.addEventListener('click', () => {
        const input = document.querySelector(button.getAttribute('data-toggle-password') || '');
        if (!(input instanceof HTMLInputElement)) return;
        const isPassword = input.type === 'password';
        input.type = isPassword ? 'text' : 'password';
        button.textContent = isPassword ? (button.dataset.labelHide || 'Hide') : (button.dataset.labelShow || 'Show');
        button.setAttribute('aria-pressed', isPassword ? 'true' : 'false');
    });
});

updateCartBadge();

/* ------------------------------------------------------------------ *
 * Home / catalog
 * ------------------------------------------------------------------ */

const storefrontApp = document.getElementById('storefrontApp');

if (storefrontApp) {
    const isAuthenticated = storefrontApp.dataset.authenticated === '1';
    const loginUrl = storefrontApp.dataset.loginUrl || '/login';
    const cartUrl = storefrontApp.dataset.cartUrl || '/cart';

    const state = {
        products: [],
        categories: [],
        cart: getCart(),
        loading: true,
        query: { search: '', categoryId: '', sort: 'featured', availableOnly: false, page: 1, perPage: 24 },
        pagination: { currentPage: 1, lastPage: 1, total: 0 },
        known: new Map(),
    };

    const refs = {
        grid: document.getElementById('productGrid'),
        chips: document.getElementById('categoryChips'),
        search: document.getElementById('searchInput'),
        sort: document.getElementById('sortSelect'),
        available: document.getElementById('availabilityToggle'),
        meta: document.getElementById('resultsMeta'),
        loadMore: document.getElementById('loadMoreButton'),
        error: document.getElementById('errorState'),
        empty: document.getElementById('emptyState'),
        retry: document.getElementById('retryLoadButton'),
        reset: document.getElementById('resetFiltersButton'),
        spotlight: document.getElementById('spotlightCard'),
        dialog: document.getElementById('productDialog'),
        dialogBody: document.getElementById('productDialogBody'),
    };

    const remember = (items) => items.forEach((p) => state.known.set(Number(p.id), p));

    const skeletonCard = () => `
        <div class="product-card is-skeleton" aria-hidden="true">
            <div class="product-media skeleton-block"></div>
            <div class="product-body">
                <span class="skeleton-line skeleton-line-sm"></span>
                <span class="skeleton-line skeleton-line-lg"></span>
                <span class="skeleton-line skeleton-line-md"></span>
            </div>
        </div>`;

    const productCard = (product) => {
        const qty = Number(product.available_quantity || 0);
        const img = productImage(product);
        const percent = Number(product.savings_percent || 0);
        const name = escapeHtml(product.name);
        const status = availabilityOf(product);

        return `
            <article class="product-card ${status === 'sold' ? 'is-sold-out is-sold' : ''} ${status === 'reserved' ? 'is-reserved' : ''}">
                <button type="button" class="product-media" data-view="${product.id}" aria-label="View details for ${name}${status !== 'available' ? ` (${status})` : ''}">
                    ${img ? `<img src="${escapeHtml(img)}" alt="" loading="lazy">` : placeholderMarkup(product.name)}
                    ${percent > 0 && status !== 'sold' ? `<span class="badge-save">−${percent}%</span>` : ''}
                    ${statusBadge(status)}
                </button>
                <div class="product-body">
                    <p class="product-brand">${escapeHtml(product.brand?.name || product.category?.name || '')}</p>
                    <h3 class="product-name"><button type="button" data-view="${product.id}">${name}</button></h3>
                    <p class="product-condition">${escapeHtml(product.condition_label || humanize(product.condition))}</p>
                    ${priceBlock(product)}
                    <div class="product-foot">
                        ${stockLabel(qty, status)}
                        <button class="btn btn-primary btn-sm" type="button" data-add-to-cart="${product.id}" ${status === 'available' ? '' : 'disabled'}>
                            ${buttonLabel(status)}
                        </button>
                    </div>
                </div>
            </article>`;
    };

    const renderProducts = () => {
        const hasItems = state.products.length > 0;
        refs.empty.classList.toggle('hidden', hasItems || state.loading || !refs.error.classList.contains('hidden'));
        refs.grid.innerHTML = state.products.map(productCard).join('');

        const { total, currentPage, lastPage } = state.pagination;
        const available = Math.min(total, state.pagination.availableTotal ?? total);
        const gone = total - available;
        refs.meta.textContent = total === 0
            ? 'No products to show'
            : `${available} available` + (gone > 0 ? ` · ${gone} just sold or reserved` : '');
        refs.loadMore.classList.toggle('hidden', currentPage >= lastPage || total === 0);
    };

    const renderChips = () => {
        const chips = [{ id: '', name: 'All' }, ...state.categories];
        refs.chips.innerHTML = chips.map((category) => {
            const active = String(state.query.categoryId) === String(category.id);
            return `<button type="button" class="chip ${active ? 'active' : ''}" data-category-id="${escapeHtml(category.id)}" aria-pressed="${active}">${escapeHtml(category.name)}</button>`;
        }).join('');
    };

    const renderSpotlight = (product) => {
        if (!refs.spotlight) return;
        if (!product) {
            refs.spotlight.innerHTML = `
                <div class="spotlight-body spotlight-empty">
                    <p class="eyebrow">Next drop loading</p>
                    <p class="muted">Check back soon — new finds drop every week.</p>
                </div>`;
            return;
        }
        const img = productImage(product);
        const percent = Number(product.savings_percent || 0);
        refs.spotlight.innerHTML = `
            <button type="button" class="spotlight-media" data-view="${product.id}" aria-label="View ${escapeHtml(product.name)}">
                ${img ? `<img src="${escapeHtml(img)}" alt="">` : placeholderMarkup(product.name)}
                ${percent > 0 ? `<span class="badge-save badge-lg">Save ${percent}%</span>` : ''}
            </button>
            <div class="spotlight-body">
                <p class="eyebrow">Biggest steal right now</p>
                <h2 class="spotlight-name">${escapeHtml(product.name)}</h2>
                ${priceBlock(product, { size: 'price-lg' })}
                <button type="button" class="btn btn-primary btn-block" data-add-to-cart="${product.id}" ${Number(product.available_quantity) > 0 ? '' : 'disabled'}>Add to cart</button>
            </div>`;
    };

    const buildQuery = () => {
        const params = new URLSearchParams({
            sort: state.query.sort,
            page: String(state.query.page),
            per_page: String(state.query.perPage),
        });
        if (state.query.search) params.set('search', state.query.search);
        if (state.query.categoryId) params.set('category_id', state.query.categoryId);
        if (state.query.availableOnly) params.set('available_only', '1');
        return params.toString();
    };

    let requestId = 0;
    const loadProducts = async ({ append = false } = {}) => {
        const current = ++requestId;
        state.loading = true;
        refs.loadMore.disabled = true;
        refs.error.classList.add('hidden');
        if (!append) {
            refs.empty.classList.add('hidden');
            refs.grid.innerHTML = Array.from({ length: 8 }, skeletonCard).join('');
        }

        try {
            const response = await fetch(`/api/products?${buildQuery()}`, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Products request failed');
            const json = await response.json();
            if (current !== requestId) return;

            const items = Array.isArray(json.data) ? json.data : [];
            remember(items);
            state.products = append ? [...state.products, ...items] : items;
            state.pagination = {
                currentPage: Number(json.meta?.current_page || 1),
                lastPage: Number(json.meta?.last_page || 1),
                total: Number(json.meta?.total || 0),
                availableTotal: Number(json.meta?.available_total ?? json.meta?.total ?? 0),
            };
        } catch {
            if (current !== requestId) return;
            if (!append) state.products = [];
            refs.error.classList.remove('hidden');
        } finally {
            if (current === requestId) {
                state.loading = false;
                refs.loadMore.disabled = false;
                renderProducts();
            }
        }
    };

    const loadSpotlight = async () => {
        try {
            const response = await fetch('/api/products?sort=savings&available_only=1&per_page=1', { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error();
            const json = await response.json();
            const product = json.data?.[0];
            if (product) remember([product]);
            renderSpotlight(product);
        } catch {
            renderSpotlight(null);
        }
    };

    const loadCategories = async () => {
        try {
            const response = await fetch('/api/categories', { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error();
            const json = await response.json();
            state.categories = json.data || [];
        } catch {
            state.categories = [];
        }
        renderChips();
    };

    const addToCart = (productId) => {
        const product = state.known.get(Number(productId));
        if (!product) return;
        addProductToCart(product, {
            isAuthenticated,
            loginUrl,
            cartUrl,
            redirect: `${window.location.pathname}${window.location.search}#shop`,
        });
        state.cart = getCart();
    };

    /* Product quick view */
    // Item details as one compact row of chips. The quick view shows the first
    // few and links to the full page for the rest, so the buy button stays in view.
    const QUICK_VIEW_DETAILS = 5;
    const detailChipsMarkup = (product) => {
        const details = product.details || [];
        if (!details.length) return '';
        const shown = details.length > QUICK_VIEW_DETAILS + 1 ? details.slice(0, QUICK_VIEW_DETAILS) : details;
        const more = details.length - shown.length;

        return `<ul class="detail-chips" aria-label="Item details">
            ${shown.map((detail) => `<li><span class="detail-chip-name">${escapeHtml(detail.name)}</span> ${escapeHtml(detail.value)}</li>`).join('')}
            ${more > 0 ? `<li class="detail-chip-more"><a href="${escapeHtml(productUrl(product))}">+${more} more</a></li>` : ''}
        </ul>`;
    };

    // While the full product is loading, parts the summary lacks (gallery thumbs,
    // description) show as shimmer placeholders so the layout doesn't jump.
    const dialogMarkup = (product, { loading = false } = {}) => {
        const images = (product.images?.length ? product.images : (product.primary_image ? [product.primary_image] : []))
            .slice()
            .sort((a, b) => Number(Boolean(b.is_primary)) - Number(Boolean(a.is_primary)))
            .map((image) => ({
                // The big photo is a square box: use the cropped square copy so it matches the crop.
                medium: resolveImage(image.square_path || image.medium_path || image.path),
                card: resolveImage(image.card_path || image.path),
            }));
        const qty = Number(product.available_quantity || 0);
        const percent = Number(product.savings_percent || 0);
        const main = images[0]?.medium;

        return `
            <button type="button" class="dialog-close" data-close aria-label="Close">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
            </button>
            <div class="dialog-grid">
                <div class="dialog-gallery">
                    <div class="dialog-main ${availabilityOf(product) === 'sold' ? 'is-sold' : ''} ${main ? 'is-loading' : ''}">
                        ${main ? `<img id="dialogMainImage" src="${escapeHtml(main)}" alt="${escapeHtml(product.name)}">` : placeholderMarkup(product.name)}
                        ${percent > 0 && availabilityOf(product) !== 'sold' ? `<span class="badge-save badge-lg">Save ${percent}%</span>` : ''}
                        ${statusBadge(availabilityOf(product))}
                    </div>
                    ${images.length > 1 ? `<div class="dialog-thumbs">${images.map((photo, i) => `
                        <button type="button" class="thumb ${i === 0 ? 'active' : ''}" data-thumb="${escapeHtml(photo.medium)}" aria-label="Show image ${i + 1}">
                            <img src="${escapeHtml(photo.card)}" alt="" loading="lazy">
                        </button>`).join('')}</div>`
                        : loading ? `<div class="dialog-thumbs" aria-hidden="true">${'<span class="thumb skeleton-block"></span>'.repeat(3)}</div>` : ''}
                </div>
                <div class="dialog-info">
                    <p class="product-brand">${escapeHtml([product.brand?.name, product.category?.name].filter(Boolean).join(' · '))}</p>
                    <h2 id="dialogTitle" class="dialog-title">${escapeHtml(product.name)}</h2>
                    ${priceBlock(product, { size: 'price-lg' })}
                    ${detailChipsMarkup(product)}
                    <dl class="spec-list">
                        <div><dt>Condition</dt><dd>${escapeHtml(product.condition_label || humanize(product.condition))}</dd></div>
                        <div><dt>Availability</dt><dd>${stockLabel(qty, availabilityOf(product))}</dd></div>
                        <div><dt>Delivery</dt><dd>Free nearby</dd></div>
                    </dl>
                    ${product.description_html
                        // Cleaned server-side to a safe set of tags (App\Support\RichText).
                        ? `<div class="dialog-desc rich-text">${product.description_html}</div>`
                        : loading ? `<div class="dialog-desc dialog-desc-skeleton" aria-hidden="true">
                            <span class="skeleton-line"></span><span class="skeleton-line"></span><span class="skeleton-line skeleton-line-md"></span>
                        </div>` : ''}
                    ${statusNote(availabilityOf(product))}
                    ${availabilityOf(product) === 'available'
                        ? `<button type="button" class="btn btn-primary btn-lg btn-block" data-add-to-cart="${product.id}">Add to cart</button>`
                        : dropAlertFormMarkup(availabilityOf(product), product.id)}
                    ${shareRowMarkup(product)}
                    <a class="dialog-fullpage" href="${escapeHtml(productUrl(product))}">Open full product page →</a>
                </div>
            </div>`;
    };

    // Fade the main photo in once it has decoded; shimmer behind it until then.
    // A cached image is already complete, so it shows at once with no flash.
    const revealMainImage = () => {
        const img = document.getElementById('dialogMainImage');
        const frame = img?.closest('.dialog-main');
        if (!img || !frame) return;
        const done = () => frame.classList.remove('is-loading');
        if (img.complete) {
            done();
            return;
        }
        frame.classList.add('is-loading');
        img.addEventListener('load', done, { once: true });
        img.addEventListener('error', done, { once: true });
    };

    const renderDialog = (product, options) => {
        refs.dialogBody.innerHTML = dialogMarkup(product, options);
        refs.dialogBody.setAttribute('aria-busy', options?.loading ? 'true' : 'false');
        revealMainImage();
        startGalleryAutoplay(refs.dialogBody);
    };

    let dialogRequest = 0;
    const openProduct = async (productId) => {
        const summary = state.known.get(Number(productId));
        if (!summary || !refs.dialog) return;
        const current = ++dialogRequest;
        renderDialog(summary, { loading: true });
        if (typeof refs.dialog.showModal === 'function') refs.dialog.showModal();

        let full = null;
        try {
            const response = await fetch(`/api/products/${encodeURIComponent(summary.slug)}`, { headers: { Accept: 'application/json' } });
            if (response.ok) full = (await response.json()).data || null;
        } catch {
            /* keep summary view */
        }
        if (current !== dialogRequest || !refs.dialog.open) return;
        if (full) remember([full]);
        const hadThumbs = Boolean(refs.dialogBody.querySelector('.dialog-thumbs .skeleton-block'));
        const hadDesc = Boolean(refs.dialogBody.querySelector('.dialog-desc-skeleton'));
        renderDialog(full || summary);
        // Content that replaced a placeholder eases in rather than popping.
        if (hadThumbs) refs.dialogBody.querySelector('.dialog-thumbs')?.classList.add('is-arriving');
        if (hadDesc) refs.dialogBody.querySelector('.dialog-desc')?.classList.add('is-arriving');
    };

    refs.dialog?.addEventListener('click', (event) => {
        if (event.target === refs.dialog || event.target.closest('[data-close]')) {
            refs.dialog.close();
            return;
        }
        const thumb = event.target.closest('[data-thumb]');
        if (thumb) {
            swapGalleryPhoto(document.getElementById('dialogMainImage'), thumb.getAttribute('data-thumb'));
            refs.dialogBody.querySelectorAll('.thumb').forEach((t) => t.classList.toggle('active', t === thumb));
        }
    });

    /* Event wiring */
    document.addEventListener('click', (event) => {
        const addButton = event.target.closest('[data-add-to-cart]');
        if (addButton && storefrontApp.parentElement.contains(addButton)) {
            addToCart(Number(addButton.getAttribute('data-add-to-cart')));
            return;
        }
        const viewButton = event.target.closest('[data-view]');
        if (viewButton) openProduct(Number(viewButton.getAttribute('data-view')));
    });

    const reload = () => {
        state.query.page = 1;
        loadProducts();
    };

    let searchDebounce;
    refs.search.addEventListener('input', (event) => {
        state.query.search = event.target.value.trim();
        clearTimeout(searchDebounce);
        searchDebounce = setTimeout(reload, 300);
    });

    refs.sort.addEventListener('change', (event) => {
        state.query.sort = event.target.value;
        reload();
    });

    refs.available.addEventListener('change', (event) => {
        state.query.availableOnly = event.target.checked;
        reload();
    });

    refs.chips.addEventListener('click', (event) => {
        const chip = event.target.closest('[data-category-id]');
        if (!chip) return;
        state.query.categoryId = chip.getAttribute('data-category-id') || '';
        renderChips();
        reload();
    });

    refs.loadMore.addEventListener('click', () => {
        if (state.pagination.currentPage >= state.pagination.lastPage) return;
        state.query.page = state.pagination.currentPage + 1;
        loadProducts({ append: true });
    });

    refs.retry.addEventListener('click', () => loadProducts());

    refs.reset.addEventListener('click', () => {
        Object.assign(state.query, { search: '', categoryId: '', availableOnly: false });
        refs.search.value = '';
        refs.available.checked = false;
        renderChips();
        reload();
    });

    loadCategories();
    loadSpotlight();
    loadProducts();
}

/* ------------------------------------------------------------------ *
 * Cart & checkout
 * ------------------------------------------------------------------ */

/* ------------------------------------------------------------------ *
 * Product page (/p/{slug})
 * ------------------------------------------------------------------ */

/* ------------------------------------------------------------------ *
 * Gallery auto-advance (quick view + product page)
 *
 * The active thumbnail's progress bar is the timer: when its CSS animation
 * ends, the next photo is shown. So hover/focus pausing (CSS), hidden tabs
 * (browsers stop animations) and reduced motion (no animation at all, so it
 * never advances) need no extra JS. Picking a photo yourself stops it.
 * ------------------------------------------------------------------ */

// Swap the main photo with a crossfade: load and decode the next photo first,
// then lay a copy of the current one on top and fade that copy out. No blank
// frame, no pop-in, and a sold item's dimmed styling applies throughout.
function swapGalleryPhoto(img, src) {
    if (!img || !src || img.getAttribute('src') === src) return;
    const token = String(Math.random());
    img.dataset.swap = token;
    const next = new Image();
    next.src = src;
    (next.decode ? next.decode() : Promise.resolve()).catch(() => {}).then(() => {
        if (img.dataset.swap !== token || !img.isConnected) return; // a newer pick won
        const ghost = img.cloneNode();
        ghost.removeAttribute('id');
        ghost.alt = '';
        ghost.setAttribute('aria-hidden', 'true');
        ghost.classList.add('dialog-main-ghost');
        img.after(ghost); // before the badges, so they stay on top
        img.src = src;
        const fade = ghost.animate?.([{ opacity: 0 }], { duration: 420, easing: 'ease-in-out', fill: 'forwards' });
        if (fade && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            fade.finished.then(() => ghost.remove(), () => ghost.remove());
        } else {
            fade?.cancel();
            ghost.remove();
        }
    });
}

function startGalleryAutoplay(root) {
    const strip = root?.querySelector('.dialog-thumbs');
    if (!strip || strip.querySelectorAll('.thumb[data-thumb]').length < 2) return;
    strip.classList.add('is-autoplay');
}

document.addEventListener('animationend', (event) => {
    if (event.animationName !== 'thumb-progress') return;
    const thumb = event.target.closest('.thumb[data-thumb]');
    const strip = thumb?.closest('.dialog-thumbs.is-autoplay');
    if (!strip || !thumb.classList.contains('active')) return;
    const thumbs = [...strip.querySelectorAll('.thumb[data-thumb]')];
    const next = thumbs[(thumbs.indexOf(thumb) + 1) % thumbs.length];
    next.click();
    // Keep the new thumb visible in a long strip without scrolling the page.
    strip.scrollTo({ left: next.offsetLeft - (strip.clientWidth - next.offsetWidth) / 2, behavior: 'smooth' });
});

document.addEventListener('click', (event) => {
    if (!event.isTrusted) return;
    event.target.closest('.thumb[data-thumb]')?.closest('.dialog-thumbs')?.classList.remove('is-autoplay');
});

const productPage = document.getElementById('productPage');

if (productPage) {
    let product = null;
    try {
        product = JSON.parse(document.getElementById('productData')?.textContent || 'null');
    } catch {
        product = null;
    }

    const context = {
        isAuthenticated: productPage.dataset.authenticated === '1',
        loginUrl: productPage.dataset.loginUrl || '/login',
        cartUrl: productPage.dataset.cartUrl || '/cart',
        redirect: `${window.location.pathname}${window.location.search}`,
    };

    productPage.addEventListener('click', (event) => {
        const addButton = event.target.closest('[data-add-to-cart]');
        if (addButton && product) {
            addProductToCart(product, context);
            return;
        }
        const thumb = event.target.closest('[data-thumb]');
        if (thumb) {
            swapGalleryPhoto(document.getElementById('pdMainImage'), thumb.getAttribute('data-thumb'));
            productPage.querySelectorAll('.thumb').forEach((t) => t.classList.toggle('active', t === thumb));
        }
    });

    startGalleryAutoplay(productPage);
}

const cartPage = document.getElementById('cartPage');

if (cartPage) {
    const shippingFee = Number(cartPage.dataset.shippingFee || 0);
    const PROMO_KEY = 'tm_promo';
    const readPromo = () => {
        try { return localStorage.getItem(PROMO_KEY) || ''; } catch { return ''; }
    };
    const state = {
        cart: getCart(),
        submitting: false,
        addOns: [],
        addOnsKey: null,
        promoCode: readPromo(),
        quote: null,
        quoteKey: null,
        quoteTimer: null,
        promoError: '',
        usePoints: false,
    };

    const $ = (id) => document.getElementById(id);
    const refs = {
        items: $('cartItems'),
        empty: $('cartEmptyState'),
        countLabel: $('cartItemCountLabel'),
        summaryItems: $('summaryItems'),
        summaryRetail: $('summaryRetail'),
        summarySubtotal: $('summarySubtotal'),
        summaryDelivery: $('summaryDelivery'),
        summaryTotal: $('summaryTotal'),
        summarySavings: $('summarySavings'),
        form: $('checkoutForm'),
        status: $('checkoutStatus'),
        name: $('checkoutName'),
        email: $('checkoutEmail'),
        phone: $('checkoutPhone'),
        address: $('checkoutAddress'),
        addressField: $('addressField'),
        payCodOption: $('payOptionCod'),
        payCodTitle: $('payCodTitle'),
        payCodText: $('payCodText'),
        payShippingNote: $('payShippingNote'),
        notes: $('checkoutNotes'),
        button: $('checkoutButton'),
        clear: $('clearCartButton'),
        addOns: $('cartAddOns'),
        addOnsList: $('cartAddOnsList'),
        discountLine: $('summaryDiscountLine'),
        discount: $('summaryDiscount'),
        discountName: $('summaryDiscountName'),
        promoApplied: $('promoApplied'),
        promoAppliedCode: $('promoAppliedCode'),
        promoAppliedLabel: $('promoAppliedLabel'),
        promoRemove: $('promoRemove'),
        promoEntry: $('promoEntry'),
        promoInput: $('promoInput'),
        promoApply: $('promoApply'),
        promoMessage: $('promoMessage'),
        pointsLine: $('summaryPointsLine'),
        points: $('summaryPoints'),
        pointsCount: $('summaryPointsCount'),
        rewardsBox: $('rewardsBox'),
        rewardsUseRow: $('rewardsUseRow'),
        rewardsUse: $('rewardsUse'),
        rewardsUseText: $('rewardsUseText'),
        rewardsBalanceText: $('rewardsBalanceText'),
        rewardsEarnText: $('rewardsEarnText'),
    };

    const deliveryMethod = () => refs.form.querySelector('input[name="delivery_method"]:checked')?.value || 'local_delivery';
    const paymentMethod = () => refs.form.querySelector('input[name="payment_method"]:checked')?.value || 'gcash';
    const deliveryFee = () => (deliveryMethod() === 'shipping' ? shippingFee : 0);

    const setStatus = (message, type) => {
        refs.status.textContent = message;
        refs.status.className = `form-status ${type}`;
    };
    const clearStatus = () => {
        refs.status.textContent = '';
        refs.status.className = 'form-status hidden';
    };

    const render = () => {
        const totalItems = cartQuantity(state.cart);
        const subtotal = state.cart.reduce((sum, item) => sum + Number(item.quantity) * Number(item.price || 0), 0);
        const retail = state.cart.reduce((sum, item) => {
            const r = Number(item.retail_price || 0);
            return sum + Number(item.quantity) * (r > Number(item.price) ? r : Number(item.price || 0));
        }, 0);
        const savings = Math.max(0, retail - subtotal);
        const fee = deliveryFee();
        const method = deliveryMethod();

        refs.summaryItems.textContent = String(totalItems);
        refs.summarySubtotal.textContent = formatMoney(subtotal);
        refs.summaryRetail.textContent = formatMoney(retail);
        refs.summaryRetail.parentElement.classList.toggle('hidden', savings <= 0);
        refs.summaryDelivery.textContent = method === 'shipping'
            ? (shippingFee > 0 ? formatMoney(shippingFee) : 'To be confirmed')
            : 'Free';
        refs.summaryDelivery.classList.toggle('text-save', fee === 0 && method !== 'shipping');
        // The discount comes from the server quote, and only while it matches this cart.
        const quoteKey = currentQuoteKey();
        const quote = state.quote && state.quoteKey === quoteKey ? state.quote : null;
        const discount = quote ? Number(quote.discount_amount || 0) : 0;
        refs.discountLine.classList.toggle('hidden', discount <= 0);
        refs.discount.textContent = `−${formatMoney(discount)}`;
        refs.discountName.textContent = quote?.promotion ? `(${quote.promotion.code || quote.promotion.name})` : '';
        const pointsDiscount = quote ? Number(quote.points_discount || 0) : 0;
        refs.pointsLine.classList.toggle('hidden', pointsDiscount <= 0);
        refs.points.textContent = `−${formatMoney(pointsDiscount)}`;
        refs.pointsCount.textContent = quote?.points_redeemed ? `(${formatPoints(quote.points_redeemed)} pts)` : '';
        refs.summaryTotal.textContent = formatMoney(Math.max(0, subtotal + fee - discount - pointsDiscount));
        renderRewards(quote);
        const totalSavings = savings + discount + pointsDiscount;
        refs.summarySavings.innerHTML = `You're saving <strong>${formatMoney(totalSavings)}</strong>${discount + pointsDiscount > 0 ? ' with your discounts' : ' compared to retail'}.`;
        refs.summarySavings.classList.toggle('hidden', totalSavings <= 0);
        renderPromo(quote);
        refs.countLabel.textContent = totalItems > 0 ? `${totalItems} item${totalItems === 1 ? '' : 's'}` : '';
        refs.clear.classList.toggle('hidden', totalItems === 0);
        refs.button.disabled = totalItems === 0 || state.submitting;
        refs.empty.classList.toggle('hidden', totalItems > 0);

        const isPickup = method === 'pickup';
        refs.addressField.classList.toggle('hidden', isPickup);
        refs.address.required = !isPickup;

        // Cash is only for local delivery and pickup; shipped orders pay by GCash.
        const cashAllowed = method !== 'shipping';
        const codInput = refs.payCodOption.querySelector('input');
        refs.payCodOption.classList.toggle('hidden', !cashAllowed);
        codInput.disabled = !cashAllowed;
        if (!cashAllowed && codInput.checked) {
            refs.form.querySelector('input[name="payment_method"][value="gcash"]').checked = true;
        }
        refs.payShippingNote.classList.toggle('hidden', cashAllowed);
        refs.payCodTitle.textContent = isPickup ? 'Cash on pickup' : 'Cash on delivery';
        refs.payCodText.textContent = isPickup
            ? 'Pay in cash when you pick up your order.'
            : 'Pay in cash when we deliver your order.';

        refs.items.innerHTML = state.cart.map((item) => {
            const retailPrice = Number(item.retail_price || 0);
            const max = Number(item.available_quantity || 99);
            return `
                <article class="cart-item">
                    <div class="cart-thumb">${item.image ? `<img src="${escapeHtml(item.image)}" alt="">` : placeholderMarkup(item.name)}</div>
                    <div class="cart-info">
                        <h3 class="cart-name">${escapeHtml(item.name)}</h3>
                        ${item.condition_label ? `<p class="muted small">${escapeHtml(item.condition_label)}</p>` : ''}
                        <div class="price price-sm">
                            <span class="price-now">${formatMoney(item.price)}</span>
                            ${retailPrice > Number(item.price) ? `<span class="price-was">${formatMoney(retailPrice)}</span>` : ''}
                        </div>
                        <div class="cart-controls">
                            <div class="qty" role="group" aria-label="Quantity for ${escapeHtml(item.name)}">
                                <button type="button" data-qty="decrease" data-id="${item.product_id}" aria-label="Decrease quantity">−</button>
                                <span aria-live="polite">${item.quantity}</span>
                                <button type="button" data-qty="increase" data-id="${item.product_id}" aria-label="Increase quantity" ${item.quantity >= max ? 'disabled' : ''}>+</button>
                            </div>
                            <button type="button" class="link-btn" data-remove-id="${item.product_id}">Remove</button>
                        </div>
                    </div>
                    <strong class="cart-line-total">${formatMoney(Number(item.price) * Number(item.quantity))}</strong>
                </article>`;
        }).join('');

        updateCartBadge(state.cart);
        renderAddOns();
        loadAddOns();
        if (quoteKey !== state.quoteKey) scheduleQuote();
    };

    /* Promotions: automatic sales and typed codes, priced by the server. */
    const currentQuoteKey = () => JSON.stringify([
        state.cart.map((item) => [Number(item.product_id), Number(item.quantity)]),
        deliveryMethod(),
        state.promoCode,
        state.usePoints,
    ]);

    /* Rewards points: spend them here, and see what this order will earn. */
    const renderRewards = (quote) => {
        const loyalty = quote?.loyalty || null;
        refs.rewardsBox.classList.toggle('hidden', !loyalty || state.cart.length === 0);
        if (!loyalty) return;

        const canUse = Number(loyalty.max_redeemable) > 0;
        refs.rewardsUseRow.classList.toggle('hidden', !canUse);
        refs.rewardsUse.checked = state.usePoints && canUse;
        refs.rewardsUseText.textContent = `Use ${formatPoints(loyalty.max_redeemable)} points for −${formatMoney(loyalty.max_redeem_value)}`;
        refs.rewardsBalanceText.textContent = ` · you have ${formatPoints(loyalty.balance)}`;

        const earn = Number(loyalty.points_to_earn || 0);
        refs.rewardsEarnText.textContent = earn > 0
            ? `You'll earn ${formatPoints(earn)} points when this order is paid.`
            : '';
        refs.rewardsEarnText.classList.toggle('hidden', earn <= 0);
    };

    refs.rewardsUse.addEventListener('change', () => {
        state.usePoints = refs.rewardsUse.checked;
        render();
    });

    const savePromo = (code) => {
        state.promoCode = code;
        try {
            if (code) localStorage.setItem(PROMO_KEY, code); else localStorage.removeItem(PROMO_KEY);
        } catch { /* ignore */ }
    };

    const setPromoMessage = (message, type) => {
        refs.promoMessage.textContent = message || '';
        refs.promoMessage.className = `promo-message ${type || ''} ${message ? '' : 'hidden'}`;
    };

    const renderPromo = (quote) => {
        const promotion = quote?.promotion || null;
        const codeApplied = Boolean(promotion && promotion.code && promotion.code === state.promoCode);
        refs.promoApplied.classList.toggle('hidden', !promotion);
        refs.promoEntry.classList.toggle('hidden', codeApplied);
        if (promotion) {
            refs.promoAppliedCode.textContent = promotion.code || promotion.name;
            refs.promoAppliedLabel.textContent = promotion.label + (promotion.description ? ` · ${promotion.description}` : '');
        }
        // Automatic sales can't be removed; a typed code can.
        refs.promoRemove.classList.toggle('hidden', !codeApplied);

        if (state.promoError) setPromoMessage(state.promoError, 'error');
        else if (!quote) return;
        else if (quote.notice) setPromoMessage(quote.notice, 'info');
        else setPromoMessage('', '');
    };

    const scheduleQuote = () => {
        clearTimeout(state.quoteTimer);
        state.quoteTimer = setTimeout(fetchQuote, 200);
    };

    const fetchQuote = async () => {
        const key = currentQuoteKey();
        if (state.cart.length === 0) {
            state.quote = null;
            state.quoteKey = key;
            return;
        }
        try {
            const response = await fetch('/checkout/quote', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': getCsrfToken() },
                body: JSON.stringify({
                    delivery_method: deliveryMethod(),
                    promo_code: state.promoCode || null,
                    use_points: state.usePoints,
                    items: state.cart.map((item) => ({ product_id: Number(item.product_id), quantity: Number(item.quantity) })),
                }),
            });
            if (!response.ok || key !== currentQuoteKey()) return;
            const json = await response.json();
            if (json.data?.promo_error) {
                // Drop a code that doesn't work so it can't block checkout; keep the reason on screen.
                state.promoError = json.data.promo_error;
                savePromo('');
                render();
                return;
            }
            state.quote = json.data || null;
            state.quoteKey = key;
            render();
        } catch {
            /* keep showing undiscounted totals; checkout re-prices on the server */
        }
    };

    const applyPromo = () => {
        const code = refs.promoInput.value.trim().toUpperCase();
        if (!code) {
            setPromoMessage('Enter a promo code first.', 'error');
            return;
        }
        state.promoError = '';
        savePromo(code);
        refs.promoInput.value = '';
        render();
    };

    refs.promoApply.addEventListener('click', applyPromo);
    refs.promoInput.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            applyPromo();
        }
    });
    refs.promoRemove.addEventListener('click', () => {
        state.promoError = '';
        savePromo('');
        setPromoMessage('', '');
        render();
    });

    /* "Add these too": small in-stock extras not already in the cart. */
    const renderAddOns = () => {
        const inCart = new Set(state.cart.map((item) => Number(item.product_id)));
        const suggestions = state.addOns.filter((product) => !inCart.has(Number(product.id)));
        const show = state.cart.length > 0 && suggestions.length > 0;

        refs.addOns.classList.toggle('hidden', !show);
        if (!show) {
            refs.addOnsList.innerHTML = '';
            return;
        }

        refs.addOnsList.innerHTML = suggestions.map((product) => {
            const image = productImage(product);
            const retail = Number(product.retail_price || 0);
            return `
                <article class="addon-card">
                    <a class="addon-thumb" href="/p/${encodeURIComponent(product.slug)}">
                        ${image ? `<img src="${escapeHtml(image)}" alt="" loading="lazy">` : placeholderMarkup(product.name)}
                        ${Number(product.savings_percent) > 0 ? `<span class="badge-save">-${Number(product.savings_percent)}%</span>` : ''}
                    </a>
                    <a class="addon-name" href="/p/${encodeURIComponent(product.slug)}">${escapeHtml(product.name)}</a>
                    <div class="price price-sm">
                        <span class="price-now">${formatMoney(product.price)}</span>
                        ${retail > 0 ? `<span class="price-was"><span class="sr-only">Retail price </span>${formatMoney(retail)}</span>` : ''}
                    </div>
                    <button type="button" class="btn btn-outline btn-sm btn-block" data-addon-id="${product.id}" aria-label="Add ${escapeHtml(product.name)} to cart">+ Add</button>
                </article>`;
        }).join('');
    };

    const loadAddOns = async () => {
        if (state.cart.length === 0) return;
        const ids = state.cart.map((item) => Number(item.product_id)).sort((a, b) => a - b);
        const key = ids.join(',');
        if (key === state.addOnsKey) return;
        state.addOnsKey = key;

        try {
            const response = await fetch(`/api/products/add-ons?limit=4&exclude=${encodeURIComponent(key)}`, { headers: { Accept: 'application/json' } });
            if (!response.ok || state.addOnsKey !== key) return;
            const json = await response.json();
            state.addOns = Array.isArray(json.data) ? json.data : [];
            renderAddOns();
        } catch {
            /* suggestions are optional: keep the cart working without them */
        }
    };

    refs.addOnsList.addEventListener('click', (event) => {
        const button = event.target.closest('[data-addon-id]');
        if (!button) return;
        const product = state.addOns.find((row) => Number(row.id) === Number(button.dataset.addonId));
        if (!product || Number(product.available_quantity) <= 0) return;

        state.cart.push({
            product_id: Number(product.id),
            name: product.name,
            slug: product.slug,
            price: Number(product.price || 0),
            retail_price: Number(product.retail_price || 0),
            image: productImage(product),
            condition_label: product.condition_label || '',
            quantity: 1,
            available_quantity: Number(product.available_quantity),
        });
        persist();
    });

    const persist = () => {
        saveCart(state.cart);
        render();
    };

    refs.items.addEventListener('click', (event) => {
        const qtyButton = event.target.closest('[data-qty]');
        if (qtyButton) {
            const item = state.cart.find((row) => Number(row.product_id) === Number(qtyButton.dataset.id));
            if (!item) return;
            if (qtyButton.dataset.qty === 'increase') {
                item.quantity = Math.min(Number(item.available_quantity || 99), Number(item.quantity) + 1);
            } else {
                item.quantity = Number(item.quantity) - 1;
                if (item.quantity <= 0) state.cart = state.cart.filter((row) => row !== item);
            }
            persist();
            return;
        }
        const removeButton = event.target.closest('[data-remove-id]');
        if (removeButton) {
            state.cart = state.cart.filter((row) => Number(row.product_id) !== Number(removeButton.dataset.removeId));
            persist();
        }
    });

    refs.form.addEventListener('change', (event) => {
        if (event.target.name === 'delivery_method' || event.target.name === 'payment_method') render();
    });

    refs.clear.addEventListener('click', async () => {
        const yes = await confirmDialog({
            title: 'Clear your cart?',
            message: 'All items will be removed from your cart.',
            ok: 'Clear cart',
            cancel: 'Keep items',
            tone: 'danger',
        });
        if (!yes) return;
        state.cart = [];
        clearStatus();
        persist();
    });

    refs.form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (state.cart.length === 0 || state.submitting) return;

        if (!refs.form.reportValidity()) return;

        const notes = refs.notes.value.trim();
        const method = deliveryMethod();

        const payload = {
            customer_name: refs.name.value.trim(),
            customer_email: refs.email.value.trim(),
            customer_phone: refs.phone.value.trim() || null,
            delivery_method: method,
            shipping_address: method === 'pickup' ? (refs.address.value.trim() || null) : refs.address.value.trim(),
            payment_method: paymentMethod(),
            notes: notes || null,
            promo_code: state.promoCode || null,
            redeem_points: state.usePoints && state.quote?.points_redeemed ? Number(state.quote.points_redeemed) : 0,
            items: state.cart.map((item) => ({ product_id: Number(item.product_id), quantity: Number(item.quantity) })),
        };

        clearStatus();
        state.submitting = true;
        refs.button.disabled = true;
        refs.button.textContent = 'Placing order…';

        try {
            const response = await fetch('/checkout', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': getCsrfToken() },
                body: JSON.stringify(payload),
            });
            const json = await response.json().catch(() => ({}));

            if (!response.ok) {
                const validation = json.errors ? Object.values(json.errors).flat().join(' ') : '';
                setStatus(validation || json.error || json.message || 'We could not place your order. Please try again.', 'error');
                return;
            }

            const orderNumber = json?.data?.order_number || '';
            savePromo('');
            state.cart = [];
            saveCart(state.cart);
            updateCartBadge(state.cart);
            window.location.href = `/order-confirmation?order_number=${encodeURIComponent(orderNumber)}`;
        } catch {
            setStatus('Network problem while placing your order. Please check your connection and try again.', 'error');
        } finally {
            state.submitting = false;
            refs.button.textContent = 'Place order';
            refs.button.disabled = state.cart.length === 0;
        }
    });

    render();
}

/* ------------------------------------------------------------------ *
 * Order confirmation
 * ------------------------------------------------------------------ */

const confirmationPage = document.getElementById('confirmationPage');

if (confirmationPage) {
    // "Upload a new one" reopens the GCash proof form after a proof was sent.
    confirmationPage.addEventListener('click', (event) => {
        const link = event.target.closest('[data-show-proof-form]');
        if (!link) return;
        event.preventDefault();
        const section = document.getElementById('gcashProof');
        section?.classList.remove('hidden');
        document.getElementById('confirmationActions')?.classList.add('hidden');
        section?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
}

/* ------------------------------------------------------------------ *
 * Order tracking
 * ------------------------------------------------------------------ */

const trackOrderPage = document.getElementById('trackOrderPage');

if (trackOrderPage) {
    const form = document.getElementById('trackOrderForm');
    const orderInput = document.getElementById('trackOrderNumber');
    const emailInput = document.getElementById('trackEmail');
    const status = document.getElementById('trackStatus');
    const result = document.getElementById('trackResult');
    const button = document.getElementById('trackSubmitButton');

    const STEPS = [
        { key: 'placed', label: 'Order placed' },
        { key: 'paid', label: 'Payment confirmed' },
        { key: 'preparing', label: 'Preparing' },
        { key: 'out', label: 'On the way / ready' },
        { key: 'done', label: 'Completed' },
    ];

    const stepIndex = (order) => {
        switch (order.status) {
            case 'completed': return 4;
            case 'shipped': return 3;
            case 'processing':
            case 'packed': return 2;
            case 'paid': return 1;
            default: return order.payment_status === 'paid' ? 1 : 0;
        }
    };

    const DELIVERY_LABELS = { local_delivery: 'Free local delivery', pickup: 'Pickup', shipping: 'Shipping' };

    const paymentText = (order) => {
        if (order.payment_method === 'cod') {
            const label = order.delivery_method === 'pickup' ? 'Cash on pickup' : 'Cash on delivery';
            return order.payment_status === 'paid' ? `${label} · Paid` : label;
        }
        if (order.payment_status === 'pending' && order.payment?.proof_submitted) return 'GCash · Proof received, checking';
        return `GCash · ${humanize(order.payment_status)}`;
    };
    const needsProof = (order) => order.status === 'pending_payment'
        && order.payment_method !== 'cod'
        && !order.payment?.proof_submitted
        && (!order.expires_at || new Date(order.expires_at) > new Date());

    const closedText = (order) => {
        if (order.status === 'expired') {
            return "This order was closed because we didn't receive payment before the payment window ended. The items went back on sale and you weren't charged. Already paid? Message us with your GCash reference number.";
        }
        if (order.cancelled_by === 'customer') {
            return `You cancelled this order${order.cancel_reason ? `: ${order.cancel_reason}` : ''}.`;
        }
        return 'This order was cancelled. If you already paid, please message us and we\'ll sort it out.';
    };

    const setStatus = (message, type) => {
        status.textContent = message;
        status.className = `form-status ${type}`;
    };

    const renderTracking = (order) => {
        const cancelled = ['cancelled', 'expired'].includes(order.status);
        const current = stepIndex(order);
        const items = Array.isArray(order.items) ? order.items : [];

        result.innerHTML = `
            <div class="track-head">
                <div>
                    <p class="muted small">Order</p>
                    <p class="track-number">${escapeHtml(order.order_number)}</p>
                </div>
                <span class="status-pill ${cancelled ? 'is-bad' : current >= 1 ? 'is-good' : 'is-wait'}">${escapeHtml(order.status === 'expired' ? 'Closed · not paid' : humanize(order.status))}</span>
            </div>
            ${cancelled
                ? `<p class="notice">${escapeHtml(closedText(order))}</p>`
                : `<ol class="timeline">${STEPS.map((step, i) => `
                    <li class="${i < current ? 'done' : i === current ? 'current' : ''}">${step.label}</li>`).join('')}</ol>`}
            ${!cancelled && order.shipment?.tracking_number
                ? `<p class="my-order-note">${escapeHtml(order.shipment.courier || 'Courier')} tracking no. <strong class="tracking-number">${escapeHtml(order.shipment.tracking_number)}</strong></p>`
                : ''}
            ${needsProof(order) ? `<p class="notice">Waiting for your GCash payment. <a class="btn btn-primary btn-sm" href="/order-confirmation?order_number=${encodeURIComponent(order.order_number)}">Pay &amp; upload proof</a></p>` : ''}
            ${items.length ? `<ul class="track-items">${items.map((item) => `
                <li><span>${escapeHtml(item.product_name)} × ${Number(item.quantity)}</span><span>${formatMoney(item.subtotal)}</span></li>`).join('')}</ul>` : ''}
            <dl class="summary-lines">
                <div class="summary-line"><dt>Delivery</dt><dd>${escapeHtml(DELIVERY_LABELS[order.delivery_method] || humanize(order.delivery_method))}${Number(order.pricing?.shipping_fee) > 0 ? ` · ${formatMoney(order.pricing.shipping_fee)}` : ''}</dd></div>
                <div class="summary-line"><dt>Payment</dt><dd>${escapeHtml(paymentText(order))}</dd></div>
                <div class="summary-line"><dt>Placed</dt><dd>${order.created_at ? new Date(order.created_at).toLocaleString() : '—'}</dd></div>
                <div class="summary-line summary-total"><dt>Total</dt><dd>${formatMoney(order.pricing?.total)}</dd></div>
            </dl>`;
        result.classList.remove('hidden');
    };

    const params = new URLSearchParams(window.location.search);
    if (params.get('order_number')) orderInput.value = params.get('order_number');
    if (params.get('email')) emailInput.value = params.get('email');

    const track = async () => {
        status.className = 'form-status hidden';
        result.classList.add('hidden');
        button.disabled = true;
        button.textContent = 'Checking…';

        try {
            const response = await fetch('/api/orders/track', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({ order_number: orderInput.value.trim(), email: emailInput.value.trim() }),
            });
            const json = await response.json().catch(() => ({}));
            if (!response.ok) {
                setStatus(response.status === 404
                    ? "We couldn't find that order. Double-check the order number and email."
                    : (json.message || 'Something went wrong. Please try again.'), 'error');
                return;
            }
            renderTracking(json.data || {});
        } catch {
            setStatus('Network problem while looking up your order. Please try again.', 'error');
        } finally {
            button.disabled = false;
            button.textContent = 'Track order';
        }
    };

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        track();
    });

    if (orderInput.value && emailInput.value) track();
}
