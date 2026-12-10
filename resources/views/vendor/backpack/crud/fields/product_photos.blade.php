{{--
    Product photos: existing thumbnails (cover / crop / remove) + multi-file upload with preview.

    - Photos are shrunk in the browser before upload (max 2000px, WebP or JPEG),
      so uploads are fast on mobile data and stay under host upload limits.
      The server then makes the final 1600px photo and its smaller copies.
    - The cover can be cropped to a square: that frame is what buyers see on
      shop cards. The crop is saved as a frame, not by cutting the photo, so
      it can be changed any time.
--}}
@php
    /** @var \App\Models\Product|null $entry */
    $images = isset($entry) && $entry
        ? $entry->images()->reorder()->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id')->get()
        : collect();
    $oldRemoved = array_map('intval', (array) old('remove_photos', []));
    $oldCover = old('cover_photo', optional($images->firstWhere('is_primary', true))->id);
@endphp

@include('crud::fields.inc.wrapper_start')
    <label class="form-label">{!! $field['label'] !!}</label>

    <div id="pp-field">
        @if($images->isNotEmpty())
            <div class="pp-grid">
                @foreach($images as $image)
                    <div class="pp-item {{ in_array($image->id, $oldRemoved, true) ? 'is-removed' : '' }}"
                         data-full="{{ $image->url() }}"
                         data-thumb="{{ $image->sizeUrl('card') }}"
                         data-crop='@json($image->crop)'>
                        <img src="{{ $image->sizeUrl('card') }}" alt="{{ $image->alt_text }}" loading="lazy">
                        <label class="pp-cover" title="Use as cover photo">
                            <input type="radio" name="cover_photo" value="{{ $image->id }}" @checked((string) $oldCover === (string) $image->id)>
                            <span>Cover</span>
                        </label>
                        <button type="button" class="pp-crop" data-crop-open title="Set how the cover looks on shop cards">
                            <i class="la la-crop"></i> Crop
                        </button>
                        <label class="pp-remove" title="Remove this photo when saving">
                            <input type="checkbox" name="remove_photos[]" value="{{ $image->id }}" @checked(in_array($image->id, $oldRemoved, true))
                                   onchange="this.closest('.pp-item').classList.toggle('is-removed', this.checked)">
                            <span><i class="la la-trash"></i> Remove</span>
                        </label>
                    </div>
                @endforeach
            </div>
        @endif

        <label class="pp-drop" for="pp-input">
            <i class="la la-camera"></i>
            <span class="pp-drop-title">{{ $images->isEmpty() ? 'Add photos' : 'Add more photos' }}</span>
            <span class="pp-drop-text">JPG, PNG or WebP. Photos are made smaller automatically before upload.</span>
            <input id="pp-input" type="file" name="new_photos[]" accept="image/jpeg,image/png,image/webp" multiple>
        </label>
        <p id="pp-status" class="pp-status" role="status" aria-live="polite" hidden></p>
        <div id="pp-preview" class="pp-grid pp-preview"></div>

        <input type="hidden" name="cover_crop" id="pp-cover-crop" value="{{ old('cover_crop') }}"
               @if(old('cover_crop') && ! str_starts_with((string) old('cover_photo'), 'new:')) data-target="{{ old('cover_photo') }}" @else data-unused @endif>
    </div>

    @if(isset($field['hint']))
        <p class="help-block">{!! $field['hint'] !!} Use <strong>Crop</strong> to choose how the cover looks on shop cards.</p>
    @endif

    @foreach(['new_photos', 'new_photos.*', 'remove_photos', 'cover_photo', 'cover_crop'] as $key)
        @error($key)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
    @endforeach

    {{-- Crop dialog: a square frame matching the shop cards. Drag to move, slider or wheel to zoom. --}}
    <div id="pp-cropper" class="pp-cropper" hidden>
        <div class="pp-cropper-box" role="dialog" aria-modal="true" aria-labelledby="pp-cropper-title">
            <div class="pp-cropper-head">
                <strong id="pp-cropper-title">Crop cover photo</strong>
                <span>This square is exactly what buyers see on shop cards.</span>
            </div>
            <div class="pp-cropper-stage" id="pp-cropper-stage">
                <img id="pp-cropper-img" alt="" draggable="false">
            </div>
            <label class="pp-cropper-zoom">
                <i class="la la-search-minus" aria-hidden="true"></i>
                <input type="range" id="pp-cropper-zoom" min="1" max="4" step="0.01" value="1" aria-label="Zoom">
                <i class="la la-search-plus" aria-hidden="true"></i>
            </label>
            <div class="pp-cropper-actions">
                <button type="button" class="btn btn-link" data-crop-reset>Center</button>
                <span class="flex-fill"></span>
                <button type="button" class="btn btn-outline-secondary" data-crop-cancel>Cancel</button>
                <button type="button" class="btn btn-primary" data-crop-apply>Use this crop</button>
            </div>
        </div>
    </div>
@include('crud::fields.inc.wrapper_end')

@push('crud_fields_scripts')
<script>
    (function () {
        const field = document.getElementById('pp-field');
        const input = document.getElementById('pp-input');
        const preview = document.getElementById('pp-preview');
        const status = document.getElementById('pp-status');
        const cropField = document.getElementById('pp-cover-crop');
        if (!field || !input || !preview || !cropField) return;

        const form = input.closest('form');
        const MAX_SIDE = 2000;      // the server makes the final 1600px photo
        const QUALITY = 0.88;
        const SKIP_UNDER = 600 * 1024;

        /* ---------- Shrink photos in the browser before upload ---------- */

        let busy = null;

        const setStatus = (text) => {
            status.hidden = !text;
            status.textContent = text || '';
        };

        const toBlob = (canvas, type) => new Promise((resolve) => canvas.toBlob(resolve, type, QUALITY));

        async function shrink(file) {
            if (!file.type.startsWith('image/') || !window.createImageBitmap) return file;

            // Browsers apply the photo's EXIF rotation here, so sideways phone photos come out upright.
            const bitmap = await createImageBitmap(file, { imageOrientation: 'from-image' });
            const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));
            if (scale === 1 && file.size < SKIP_UNDER) {
                bitmap.close?.();
                return file;
            }

            const canvas = document.createElement('canvas');
            canvas.width = Math.round(bitmap.width * scale);
            canvas.height = Math.round(bitmap.height * scale);
            canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            bitmap.close?.();

            // WebP where the browser can make it (older Safari can't), else JPEG.
            let blob = await toBlob(canvas, 'image/webp');
            if (!blob || blob.type !== 'image/webp') blob = await toBlob(canvas, 'image/jpeg');
            if (!blob || blob.size >= file.size) return file;

            const ext = blob.type === 'image/webp' ? 'webp' : 'jpg';
            const name = (file.name.replace(/\.[^.]+$/, '') || 'photo') + '.' + ext;
            return new File([blob], name, { type: blob.type, lastModified: Date.now() });
        }

        async function shrinkSelection() {
            const files = Array.from(input.files || []);
            if (!files.length) return;

            setStatus('Preparing ' + files.length + ' photo' + (files.length > 1 ? 's' : '') + '…');
            const before = files.reduce((sum, f) => sum + f.size, 0);
            const shrunk = [];
            for (const file of files) {
                try {
                    shrunk.push(await shrink(file));
                } catch (e) {
                    shrunk.push(file); // the server can still handle the original
                }
            }

            const transfer = new DataTransfer();
            shrunk.forEach((f) => transfer.items.add(f));
            input.files = transfer.files;

            const after = shrunk.reduce((sum, f) => sum + f.size, 0);
            const mb = (n) => (n / 1048576).toFixed(1) + ' MB';
            setStatus(after < before
                ? 'Ready: ' + mb(before) + ' → ' + mb(after) + '. Photos will upload when you save.'
                : 'Ready. Photos will upload when you save.');
        }

        // Don't submit half-prepared photos: wait, then submit again.
        form?.addEventListener('submit', function (event) {
            if (!busy) return;
            event.preventDefault();
            const submitter = event.submitter;
            busy.then(() => (form.requestSubmit ? form.requestSubmit(submitter || undefined) : form.submit()));
        });

        /* ---------- Previews of new photos ---------- */

        input.addEventListener('change', function () {
            // A new selection replaces the old one, so a crop of an old "new" photo no longer applies.
            const checked = field.querySelector('input[name="cover_photo"]:checked');
            if (checked && checked.value.startsWith('new:')) clearCrop();

            busy = shrinkSelection().finally(() => { busy = null; renderPreviews(); });
            renderPreviews();
        });

        function renderPreviews() {
            preview.innerHTML = '';
            const hasCover = !!field.querySelector('.pp-grid:not(.pp-preview) input[name="cover_photo"]');

            Array.from(input.files || []).forEach(function (file, index) {
                if (!file.type.startsWith('image/')) return;
                const url = URL.createObjectURL(file);
                const item = document.createElement('div');
                item.className = 'pp-item is-new';
                item.dataset.full = url;
                item.dataset.thumb = url;
                item.innerHTML =
                    '<img alt="">' +
                    '<span class="pp-new-tag">New</span>' +
                    '<label class="pp-cover" title="Use as cover photo">' +
                        '<input type="radio" name="cover_photo" value="new:' + index + '"><span>Cover</span>' +
                    '</label>' +
                    '<button type="button" class="pp-crop" data-crop-open title="Set how the cover looks on shop cards"><i class="la la-crop"></i> Crop</button>';
                item.querySelector('img').src = url;
                preview.appendChild(item);

                // Without any saved photos, the first new photo becomes the cover.
                if (!hasCover && index === 0 && !field.querySelector('input[name="cover_photo"]:checked')) {
                    item.querySelector('input[name="cover_photo"]').checked = true;
                }
            });

            // Re-apply a crop already chosen for a new photo.
            const target = cropField.dataset.target;
            if (target && target.startsWith('new:') && cropField.value) {
                const radio = field.querySelector('input[name="cover_photo"][value="' + target + '"]');
                if (radio) {
                    radio.checked = true;
                    paintTile(radio.closest('.pp-item'), JSON.parse(cropField.value));
                }
            }
        }

        /* ---------- Cover crop ---------- */

        function clearCrop() {
            const target = cropField.dataset.target;
            const radio = target && field.querySelector('input[name="cover_photo"][value="' + target + '"]');
            const tile = radio && radio.closest('.pp-item');
            if (tile && tile.dataset.thumb) tile.querySelector('img').src = tile.dataset.thumb;
            cropField.value = '';
            delete cropField.dataset.target;
        }

        // A crop kept from a failed save only applies to a saved photo (new files must be picked again).
        if (cropField.hasAttribute('data-unused')) cropField.value = '';

        // Changing the cover drops a crop made for a different photo.
        field.addEventListener('change', function (event) {
            if (event.target.name === 'cover_photo' && cropField.dataset.target && cropField.dataset.target !== event.target.value) {
                clearCrop();
            }
        });

        // Show the chosen frame on the tile, so the grid matches the shop.
        function paintTile(item, crop) {
            const img = new Image();
            img.onload = function () {
                const canvas = document.createElement('canvas');
                canvas.width = canvas.height = 300;
                canvas.getContext('2d').drawImage(
                    img,
                    crop.x * img.naturalWidth, crop.y * img.naturalHeight,
                    crop.w * img.naturalWidth, crop.h * img.naturalHeight,
                    0, 0, 300, 300
                );
                item.querySelector('img').src = canvas.toDataURL('image/jpeg', 0.85);
            };
            img.src = item.dataset.full;
        }

        const cropper = document.getElementById('pp-cropper');
        const stage = document.getElementById('pp-cropper-stage');
        const cropImg = document.getElementById('pp-cropper-img');
        const zoom = document.getElementById('pp-cropper-zoom');
        // Move the dialog to <body> so no form styles or overflow clip it.
        document.body.appendChild(cropper);

        const view = { item: null, w: 0, h: 0, side: 0, min: 1, scale: 1, x: 0, y: 0 };

        function clamp() {
            const iw = view.w * view.scale;
            const ih = view.h * view.scale;
            view.x = Math.min(0, Math.max(view.side - iw, view.x));
            view.y = Math.min(0, Math.max(view.side - ih, view.y));
        }

        function draw() {
            clamp();
            cropImg.style.width = (view.w * view.scale) + 'px';
            cropImg.style.height = (view.h * view.scale) + 'px';
            cropImg.style.transform = 'translate(' + view.x + 'px,' + view.y + 'px)';
            zoom.value = String(view.scale / view.min);
        }

        // Zoom keeping the point (px, py) of the frame still.
        function zoomTo(scale, px, py) {
            scale = Math.min(view.min * 4, Math.max(view.min, scale));
            const fx = (px - view.x) / (view.w * view.scale);
            const fy = (py - view.y) / (view.h * view.scale);
            view.scale = scale;
            view.x = px - fx * view.w * scale;
            view.y = py - fy * view.h * scale;
            draw();
        }

        function center() {
            view.scale = view.min;
            view.x = (view.side - view.w * view.scale) / 2;
            view.y = (view.side - view.h * view.scale) / 2;
            draw();
        }

        function openCropper(item) {
            const radio = item.querySelector('input[name="cover_photo"]');
            view.item = item;
            cropImg.onload = function () {
                cropper.hidden = false;
                document.body.classList.add('pp-cropper-open');
                view.side = stage.clientWidth;
                view.w = cropImg.naturalWidth;
                view.h = cropImg.naturalHeight;
                view.min = view.side / Math.min(view.w, view.h);

                // Start from this photo's current frame: one chosen now, else the saved one.
                let crop = null;
                if (cropField.value && cropField.dataset.target === radio.value) {
                    crop = JSON.parse(cropField.value);
                } else if (item.dataset.crop && item.dataset.crop !== 'null' && !radio.value.startsWith('new:')) {
                    crop = JSON.parse(item.dataset.crop);
                }

                if (crop && crop.w > 0) {
                    view.scale = view.side / (crop.w * view.w);
                    view.x = -crop.x * view.w * view.scale;
                    view.y = -crop.y * view.h * view.scale;
                    draw();
                } else {
                    center();
                }
                cropper.querySelector('[data-crop-apply]').focus();
            };
            cropImg.src = item.dataset.full;
        }

        function closeCropper() {
            cropper.hidden = true;
            document.body.classList.remove('pp-cropper-open');
            view.item = null;
        }

        field.addEventListener('click', function (event) {
            const button = event.target.closest('[data-crop-open]');
            if (!button) return;
            openCropper(button.closest('.pp-item'));
        });

        cropper.querySelector('[data-crop-cancel]').addEventListener('click', closeCropper);
        cropper.querySelector('[data-crop-reset]').addEventListener('click', center);
        cropper.addEventListener('click', (event) => { if (event.target === cropper) closeCropper(); });
        document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && !cropper.hidden) closeCropper(); });

        cropper.querySelector('[data-crop-apply]').addEventListener('click', function () {
            const item = view.item;
            const radio = item.querySelector('input[name="cover_photo"]');
            const total = (n) => n * view.scale;
            const crop = {
                x: +(-view.x / total(view.w)).toFixed(5),
                y: +(-view.y / total(view.h)).toFixed(5),
                w: +(view.side / total(view.w)).toFixed(5),
                h: +(view.side / total(view.h)).toFixed(5),
            };

            // Cropping a photo makes it the cover.
            radio.checked = true;
            cropField.value = JSON.stringify(crop);
            cropField.dataset.target = radio.value;
            paintTile(item, crop);
            closeCropper();
        });

        zoom.addEventListener('input', () => zoomTo(view.min * parseFloat(zoom.value), view.side / 2, view.side / 2));

        stage.addEventListener('wheel', function (event) {
            event.preventDefault();
            const rect = stage.getBoundingClientRect();
            zoomTo(view.scale * (event.deltaY < 0 ? 1.08 : 1 / 1.08), event.clientX - rect.left, event.clientY - rect.top);
        }, { passive: false });

        // Drag with mouse or finger; two fingers pinch to zoom.
        const pointers = new Map();
        let pinch = null;

        stage.addEventListener('pointerdown', function (event) {
            stage.setPointerCapture(event.pointerId);
            pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
            if (pointers.size === 2) {
                const [a, b] = [...pointers.values()];
                pinch = { dist: Math.hypot(a.x - b.x, a.y - b.y), scale: view.scale };
            }
        });

        stage.addEventListener('pointermove', function (event) {
            const last = pointers.get(event.pointerId);
            if (!last) return;
            const now = { x: event.clientX, y: event.clientY };
            pointers.set(event.pointerId, now);

            if (pointers.size === 2 && pinch) {
                const [a, b] = [...pointers.values()];
                const rect = stage.getBoundingClientRect();
                zoomTo(pinch.scale * Math.hypot(a.x - b.x, a.y - b.y) / pinch.dist,
                    (a.x + b.x) / 2 - rect.left, (a.y + b.y) / 2 - rect.top);
            } else if (pointers.size === 1) {
                view.x += now.x - last.x;
                view.y += now.y - last.y;
                draw();
            }
        });

        const release = function (event) {
            pointers.delete(event.pointerId);
            if (pointers.size < 2) pinch = null;
        };
        stage.addEventListener('pointerup', release);
        stage.addEventListener('pointercancel', release);

        // Arrow keys nudge the frame.
        cropper.addEventListener('keydown', function (event) {
            const step = event.shiftKey ? 20 : 5;
            const moves = { ArrowLeft: [step, 0], ArrowRight: [-step, 0], ArrowUp: [0, step], ArrowDown: [0, -step] };
            if (!moves[event.key] || event.target === zoom) return;
            event.preventDefault();
            view.x += moves[event.key][0];
            view.y += moves[event.key][1];
            draw();
        });
    })();
</script>
@endpush
