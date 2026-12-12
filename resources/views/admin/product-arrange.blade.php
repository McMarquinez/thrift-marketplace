@extends(backpack_view('blank'))

@php
    $money = fn ($v) => '₱'.number_format((float) $v, 2);
@endphp

@section('header')
    <section class="dash-head">
        <div>
            <h1 class="dash-title">Arrange products</h1>
            <p class="dash-sub">Drag products into the order the shop shows them under <strong>Featured</strong>. New products start at the top.</p>
        </div>
        <div class="dash-actions">
            <a href="{{ backpack_url('product') }}" class="btn btn-outline-secondary"><i class="la la-list me-1"></i> All products</a>
        </div>
    </section>
@endsection

@section('content')
    @if ($products->isEmpty())
        <div class="card"><div class="card-body dash-empty">No products to arrange yet.</div></div>
    @else
        <form id="arrangeForm" method="POST" action="{{ route('admin.product.arrange.save') }}">
            @csrf
            <div class="card arr-bar">
                <div class="card-body d-flex flex-wrap align-items-center gap-2">
                    <p class="text-muted mb-0 me-auto">
                        <i class="la la-info-circle"></i>
                        Drag a card, or focus it and use the arrow keys. Items that are sold or reserved still show after the ones buyers can get.
                    </p>
                    <span class="text-warning fw-semibold d-none" id="arrDirty"><i class="la la-exclamation-circle"></i> Not saved yet</span>
                    <button type="button" class="btn btn-outline-secondary" id="arrUndo" disabled><i class="la la-undo me-1"></i> Undo changes</button>
                    <button type="submit" class="btn btn-primary" id="arrSave" disabled><i class="la la-save me-1"></i> Save order</button>
                </div>
            </div>

            <ol class="arr-grid" id="arrGrid" aria-label="Products in shop order">
                @foreach ($products as $product)
                    @php
                        $url = $product->coverImageUrl();
                        $state = $product->availabilityState();
                    @endphp
                    <li class="arr-card" tabindex="0" data-id="{{ $product->id }}"
                        aria-label="{{ $product->name }}" aria-roledescription="sortable item">
                        <input type="hidden" name="order[]" value="{{ $product->id }}">
                        <span class="arr-grip" title="Drag to move" aria-hidden="true"><i class="la la-grip-vertical"></i></span>
                        <span class="arr-pos" aria-hidden="true">{{ $loop->iteration }}</span>
                        <div class="arr-photo">
                            @if ($url)
                                <img src="{{ $url }}" alt="" loading="lazy" draggable="false">
                            @else
                                <i class="la la-camera"></i>
                            @endif
                            <div class="arr-badges">
                                @if ($product->status === \App\Models\Product::STATUS_DRAFT)
                                    <span class="badge bg-secondary text-white">Draft</span>
                                @endif
                                @if ($state === 'sold')
                                    <span class="badge bg-dark text-white">Sold</span>
                                @elseif ($state === 'reserved')
                                    <span class="badge bg-warning text-white">Reserved</span>
                                @endif
                            </div>
                        </div>
                        <div class="arr-info">
                            <div class="arr-name" title="{{ $product->name }}">{{ $product->name }}</div>
                            <div class="arr-meta">
                                <span class="fw-semibold">{{ $money($product->price) }}</span>
                                <span class="text-muted">{{ $product->sku }}</span>
                            </div>
                            <div class="arr-moves">
                                <button type="button" class="btn btn-sm btn-link px-1" data-move="top" title="Move to the top"><i class="la la-angle-double-up"></i> Top</button>
                                <button type="button" class="btn btn-sm btn-link px-1" data-move="bottom" title="Move to the bottom"><i class="la la-angle-double-down"></i> Bottom</button>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ol>
            <div class="visually-hidden" aria-live="polite" id="arrLive"></div>
        </form>
    @endif
@endsection

@push('after_styles')
    <style>
        .arr-bar { position: sticky; top: 0.5rem; z-index: 5; }
        .arr-grid {
            list-style: none; margin: 0; padding: 0;
            display: grid; gap: 0.75rem;
            grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
        }
        .arr-card {
            position: relative; display: flex; flex-direction: column;
            background: var(--tblr-bg-surface, #fff);
            border: 1px solid var(--tblr-border-color, #e6e7e9); border-radius: 10px;
            overflow: hidden; cursor: grab; user-select: none;
            transition: box-shadow 0.15s ease, border-color 0.15s ease;
        }
        .arr-card:hover { border-color: var(--tblr-primary); }
        .arr-card:focus-visible { outline: 2px solid var(--tblr-primary); outline-offset: 2px; }
        .arr-card.is-dragging {
            position: fixed; z-index: 1050; pointer-events: none; cursor: grabbing;
            box-shadow: 0 12px 28px rgba(0,0,0,0.22); transform: rotate(1.5deg) scale(1.03);
        }
        .arr-card.is-moved { border-color: var(--tblr-warning, #f59f00); }
        .arr-placeholder {
            border: 2px dashed var(--tblr-primary); border-radius: 10px;
            background: color-mix(in srgb, var(--tblr-primary) 8%, transparent);
        }
        .arr-grip {
            position: absolute; top: 6px; right: 6px; z-index: 2;
            width: 30px; height: 30px; border-radius: 8px;
            display: grid; place-items: center;
            background: rgba(255,255,255,0.92); color: #333; font-size: 1.1rem;
            touch-action: none; cursor: grab;
        }
        .arr-pos {
            position: absolute; top: 6px; left: 6px; z-index: 2;
            min-width: 26px; height: 26px; padding: 0 6px; border-radius: 13px;
            display: grid; place-items: center;
            background: rgba(0,0,0,0.65); color: #fff; font-size: 0.75rem; font-weight: 700;
        }
        .arr-photo {
            position: relative; aspect-ratio: 1; background: var(--tblr-bg-surface-secondary, #f6f8fb);
            display: grid; place-items: center; color: var(--tblr-muted); font-size: 2rem;
        }
        .arr-photo img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .arr-badges { position: absolute; left: 6px; bottom: 6px; display: flex; gap: 4px; font-size: 0.75rem; }
        .arr-info { padding: 0.5rem 0.6rem 0.35rem; min-width: 0; }
        .arr-name { font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .arr-meta { display: flex; justify-content: space-between; gap: 0.5rem; font-size: 0.8rem; }
        .arr-meta .text-muted { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .arr-moves { display: flex; justify-content: space-between; margin-top: 0.15rem; }
        .arr-moves .btn { font-size: 0.75rem; text-decoration: none; }
    </style>
@endpush

@push('after_scripts')
    <script>
        (() => {
            const grid = document.getElementById('arrGrid');
            if (!grid) return;
            const form = document.getElementById('arrangeForm');
            const save = document.getElementById('arrSave');
            const undo = document.getElementById('arrUndo');
            const dirtyNote = document.getElementById('arrDirty');
            const live = document.getElementById('arrLive');

            const cards = () => Array.from(grid.querySelectorAll('.arr-card'));
            const original = cards().map((c) => c.dataset.id);
            let submitting = false;

            const refresh = () => {
                const now = cards();
                now.forEach((card, i) => {
                    card.querySelector('.arr-pos').textContent = String(i + 1);
                    card.classList.toggle('is-moved', original[i] !== card.dataset.id);
                });
                const dirty = now.some((card, i) => original[i] !== card.dataset.id);
                save.disabled = !dirty;
                undo.disabled = !dirty;
                dirtyNote.classList.toggle('d-none', !dirty);
                return dirty;
            };

            const announce = (card) => {
                const list = cards();
                live.textContent = `${card.getAttribute('aria-label')}: position ${list.indexOf(card) + 1} of ${list.length}`;
            };

            // ---- Buttons and keys ----
            const moveTo = (card, where) => {
                const list = cards();
                const i = list.indexOf(card);
                if (where === 'top') grid.prepend(card);
                else if (where === 'bottom') grid.append(card);
                else if (where === 'prev' && i > 0) list[i - 1].before(card);
                else if (where === 'next' && i < list.length - 1) list[i + 1].after(card);
                refresh();
                announce(card);
            };

            grid.addEventListener('click', (event) => {
                const button = event.target.closest('[data-move]');
                if (!button) return;
                const card = button.closest('.arr-card');
                moveTo(card, button.dataset.move);
                card.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                card.focus({ preventScroll: true });
            });

            grid.addEventListener('keydown', (event) => {
                const card = event.target.closest('.arr-card');
                if (!card || event.target !== card) return;
                const where = { ArrowLeft: 'prev', ArrowUp: 'prev', ArrowRight: 'next', ArrowDown: 'next', Home: 'top', End: 'bottom' }[event.key];
                if (!where) return;
                event.preventDefault();
                moveTo(card, where);
                card.focus();
                card.scrollIntoView({ block: 'nearest' });
            });

            undo.addEventListener('click', () => {
                const byId = new Map(cards().map((c) => [c.dataset.id, c]));
                original.forEach((id) => grid.append(byId.get(id)));
                refresh();
            });

            // ---- Drag (mouse anywhere on the card; touch and pen by the grip so the page still scrolls) ----
            let drag = null;

            const startDrag = (state, event) => {
                const { card } = state;
                const rect = card.getBoundingClientRect();
                const placeholder = document.createElement('li');
                placeholder.className = 'arr-placeholder';
                placeholder.style.height = rect.height + 'px';
                card.before(placeholder);
                Object.assign(card.style, { width: rect.width + 'px', height: rect.height + 'px', left: rect.left + 'px', top: rect.top + 'px' });
                card.classList.add('is-dragging');
                state.placeholder = placeholder;
                state.offsetX = event.clientX - rect.left;
                state.offsetY = event.clientY - rect.top;
                state.started = true;
                document.body.style.cursor = 'grabbing';
                autoScroll();
            };

            const autoScroll = () => {
                if (!drag?.started) return;
                const edge = 70;
                const y = drag.lastY;
                if (y < edge) window.scrollBy(0, -Math.ceil((edge - y) / 4));
                else if (y > window.innerHeight - edge) window.scrollBy(0, Math.ceil((y - (window.innerHeight - edge)) / 4));
                placeAt(drag.lastX, drag.lastY);
                requestAnimationFrame(autoScroll);
            };

            const placeAt = (x, y) => {
                const target = document.elementFromPoint(x, y)?.closest('.arr-card');
                if (!target || target === drag.card || !grid.contains(target)) return;
                const rect = target.getBoundingClientRect();
                // Grid flows left to right: right half of a card means after it.
                const after = x > rect.left + rect.width / 2;
                after ? target.after(drag.placeholder) : target.before(drag.placeholder);
            };

            grid.addEventListener('pointerdown', (event) => {
                const card = event.target.closest('.arr-card');
                if (!card || event.button !== 0 || event.target.closest('button, a')) return;
                if (event.pointerType !== 'mouse' && !event.target.closest('.arr-grip')) return;
                drag = { card, id: event.pointerId, x0: event.clientX, y0: event.clientY, lastX: event.clientX, lastY: event.clientY, started: false };
                card.setPointerCapture(event.pointerId);
            });

            grid.addEventListener('pointermove', (event) => {
                if (!drag || event.pointerId !== drag.id) return;
                drag.lastX = event.clientX;
                drag.lastY = event.clientY;
                if (!drag.started) {
                    if (Math.hypot(event.clientX - drag.x0, event.clientY - drag.y0) < 5) return;
                    startDrag(drag, event);
                }
                event.preventDefault();
                drag.card.style.left = (event.clientX - drag.offsetX) + 'px';
                drag.card.style.top = (event.clientY - drag.offsetY) + 'px';
                placeAt(event.clientX, event.clientY);
            });

            const endDrag = (event) => {
                if (!drag || event.pointerId !== drag.id) return;
                const { card, started, placeholder } = drag;
                drag = null;
                if (!started) return;
                placeholder.replaceWith(card);
                card.classList.remove('is-dragging');
                card.removeAttribute('style');
                document.body.style.cursor = '';
                refresh();
                announce(card);
            };
            grid.addEventListener('pointerup', endDrag);
            grid.addEventListener('pointercancel', endDrag);
            grid.addEventListener('dragstart', (event) => event.preventDefault());

            // ---- Save ----
            form.addEventListener('submit', () => { submitting = true; });
            window.addEventListener('beforeunload', (event) => {
                if (!submitting && !save.disabled) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            });

            refresh();
        })();
    </script>
@endpush
