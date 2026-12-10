/*
 * Admin panel: confirm dialogs and button feedback, loaded on every admin page
 * (config/backpack/ui.php → scripts).
 *
 * - <form data-confirm="Message"> asks in a modal (never the browser's confirm()).
 *   Optional: data-confirm-title, data-confirm-ok (button text),
 *   data-confirm-tone="success" | "danger" | "primary" (default "success").
 * - Every form submit shows a spinner on the button that sent it and ignores
 *   repeat clicks until the page changes. Opt out with data-no-loading.
 */
(() => {
    if (window.tmConfirm) return;

    const ICONS = {
        success: '<path d="M5 12l5 5L20 7" />',
        danger: '<path d="M12 9v4" /><path d="M12 17h.01" /><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />',
        primary: '<circle cx="12" cy="12" r="9" /><path d="M12 8h.01" /><path d="M11 12h1v4h1" />',
    };

    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    let modal = null;
    let backdrop = null;
    let resolver = null;
    let lastFocus = null;

    const build = () => {
        modal = document.createElement('div');
        modal.className = 'modal modal-blur fade';
        modal.id = 'tmConfirmModal';
        modal.tabIndex = -1;
        modal.setAttribute('role', 'dialog');
        modal.setAttribute('aria-modal', 'true');
        modal.setAttribute('aria-labelledby', 'tmConfirmTitle');
        modal.setAttribute('aria-describedby', 'tmConfirmMessage');
        modal.innerHTML = `
            <div class="modal-dialog modal-sm modal-dialog-centered" role="document">
                <div class="modal-content">
                    <div class="modal-status" data-status></div>
                    <div class="modal-body text-center py-4">
                        <svg class="icon mb-2 icon-lg d-block mx-auto" data-icon width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"></svg>
                        <h3 id="tmConfirmTitle" class="mb-1"></h3>
                        <div id="tmConfirmMessage" class="text-secondary"></div>
                    </div>
                    <div class="modal-footer">
                        <div class="w-100">
                            <div class="row g-2">
                                <div class="col"><button type="button" class="btn w-100" data-cancel>Cancel</button></div>
                                <div class="col"><button type="button" class="btn w-100" data-ok>Confirm</button></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>`;
        document.body.appendChild(modal);

        modal.querySelector('[data-cancel]').addEventListener('click', () => close(false));
        modal.querySelector('[data-ok]').addEventListener('click', () => close(true));
        modal.addEventListener('mousedown', (event) => {
            if (event.target === modal) close(false);
        });
        modal.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                close(false);
            }
            if (event.key === 'Tab') {
                // Keep focus inside the dialog.
                const buttons = [...modal.querySelectorAll('button')];
                const i = buttons.indexOf(document.activeElement);
                event.preventDefault();
                buttons[(i + (event.shiftKey ? -1 : 1) + buttons.length) % buttons.length].focus();
            }
        });
    };

    const open = ({ title = 'Are you sure?', message = '', ok = 'Confirm', tone = 'success' } = {}) => {
        if (!modal) build();
        if (resolver) resolver(false);

        const t = ICONS[tone] ? tone : 'success';
        modal.querySelector('[data-status]').className = `modal-status bg-${t}`;
        const icon = modal.querySelector('[data-icon]');
        icon.innerHTML = ICONS[t];
        icon.setAttribute("class", `icon mb-2 icon-lg d-block mx-auto text-${t}`);
        modal.querySelector('#tmConfirmTitle').textContent = title;
        modal.querySelector('#tmConfirmMessage').innerHTML = escapeHtml(message).replace(/\n/g, '<br>');
        const okButton = modal.querySelector('[data-ok]');
        okButton.textContent = ok;
        okButton.className = `btn btn-${t} w-100`;

        lastFocus = document.activeElement;
        backdrop = document.createElement('div');
        backdrop.className = 'modal-backdrop fade';
        document.body.appendChild(backdrop);
        document.body.classList.add('modal-open');
        modal.style.display = 'block';
        // Next frame so the fade-in transition runs.
        requestAnimationFrame(() => {
            backdrop.classList.add('show');
            modal.classList.add('show');
            okButton.focus();
        });

        return new Promise((resolve) => { resolver = resolve; });
    };

    const close = (result) => {
        if (!resolver) return;
        const resolve = resolver;
        resolver = null;

        modal.classList.remove('show');
        backdrop?.classList.remove('show');
        const oldBackdrop = backdrop;
        backdrop = null;
        setTimeout(() => {
            modal.style.display = 'none';
            oldBackdrop?.remove();
            if (!document.querySelector('.modal.show')) document.body.classList.remove('modal-open');
        }, 150);
        if (lastFocus && document.contains(lastFocus)) lastFocus.focus();

        resolve(result);
    };

    window.tmConfirm = open;

    /* ---------------- Forms: confirm first, then show progress ---------------- */

    const submitterOf = (form, event) => event.submitter
        || form.querySelector('[type="submit"]')
        || (form.id ? document.querySelector(`[type="submit"][form="${CSS.escape(form.id)}"]`) : null);

    const setLoading = (button) => {
        if (!button) return;
        button.classList.add('btn-loading');
        button.setAttribute('aria-busy', 'true');
        button.setAttribute('aria-disabled', 'true');
    };

    // Capture phase: decide about the confirm before anything else sees the submit.
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;

        if (form.dataset.submitting === '1') {
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }

        if (form.dataset.confirm && form.dataset.confirmed !== '1') {
            event.preventDefault();
            event.stopImmediatePropagation();
            const submitter = event.submitter || null;
            open({
                title: form.dataset.confirmTitle,
                message: form.dataset.confirm,
                ok: form.dataset.confirmOk,
                tone: form.dataset.confirmTone,
            }).then((yes) => {
                if (!yes) return;
                form.dataset.confirmed = '1';
                if (submitter && form.requestSubmit) form.requestSubmit(submitter);
                else if (form.requestSubmit) form.requestSubmit();
                else form.submit();
            });
        }
    }, true);

    // After every handler has run: if nothing cancelled the submit, it's really going. Show it.
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        const button = submitterOf(form, event);

        setTimeout(() => {
            delete form.dataset.confirmed;
            if (event.defaultPrevented || 'noLoading' in form.dataset || form.target === '_blank') return;

            form.dataset.submitting = '1';
            setLoading(button);
        }, 0);
    });

    // Back/forward cache: a page restored from history must not look busy.
    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) return;
        document.querySelectorAll('form[data-submitting]').forEach((form) => { delete form.dataset.submitting; });
        document.querySelectorAll('.btn-loading[aria-busy]').forEach((button) => {
            button.classList.remove('btn-loading');
            button.removeAttribute('aria-busy');
            button.removeAttribute('aria-disabled');
        });
    });
})();
