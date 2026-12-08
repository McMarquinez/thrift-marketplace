{{-- Product photos: existing thumbnails (cover / remove) + multi-file upload with preview. --}}
@php
    /** @var \App\Models\Product|null $entry */
    $images = isset($entry) && $entry
        ? $entry->images()->reorder()->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id')->get()
        : collect();
    $resolve = fn ($path) => \App\Models\ProductImage::urlFor($path);
    $oldRemoved = array_map('intval', (array) old('remove_photos', []));
    $oldCover = old('cover_photo', optional($images->firstWhere('is_primary', true))->id);
@endphp

@include('crud::fields.inc.wrapper_start')
    <label class="form-label">{!! $field['label'] !!}</label>

    @if($images->isNotEmpty())
        <div class="pp-grid">
            @foreach($images as $image)
                <div class="pp-item {{ in_array($image->id, $oldRemoved, true) ? 'is-removed' : '' }}">
                    <img src="{{ $resolve($image->path) }}" alt="{{ $image->alt_text }}" loading="lazy">
                    <label class="pp-cover" title="Use as cover photo">
                        <input type="radio" name="cover_photo" value="{{ $image->id }}" @checked((string) $oldCover === (string) $image->id)>
                        <span>Cover</span>
                    </label>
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
        <span class="pp-drop-text">JPG, PNG or WebP, up to 10&nbsp;MB each. Phone photos are resized automatically.</span>
        <input id="pp-input" type="file" name="new_photos[]" accept="image/jpeg,image/png,image/webp" multiple>
    </label>
    <div id="pp-preview" class="pp-grid pp-preview"></div>

    @if(isset($field['hint']))
        <p class="help-block">{!! $field['hint'] !!}</p>
    @endif

    @foreach(['new_photos', 'new_photos.*', 'remove_photos', 'cover_photo'] as $key)
        @error($key)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
    @endforeach
@include('crud::fields.inc.wrapper_end')

@push('crud_fields_scripts')
<script>
    (function () {
        const input = document.getElementById('pp-input');
        const preview = document.getElementById('pp-preview');
        if (!input || !preview) return;

        input.addEventListener('change', function () {
            preview.innerHTML = '';
            Array.from(input.files || []).forEach(function (file) {
                if (!file.type.startsWith('image/')) return;
                const item = document.createElement('div');
                item.className = 'pp-item is-new';
                const img = document.createElement('img');
                img.alt = '';
                img.src = URL.createObjectURL(file);
                img.onload = function () { URL.revokeObjectURL(img.src); };
                const tag = document.createElement('span');
                tag.className = 'pp-new-tag';
                tag.textContent = 'New';
                item.append(img, tag);
                preview.appendChild(item);
            });
        });
    })();
</script>
@endpush
