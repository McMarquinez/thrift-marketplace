{{-- Slug that follows another field (the name) until someone edits it by hand. --}}
@php
    $value = old_empty_or_null($field['name'], '') ?? $field['value'] ?? $field['default'] ?? '';
    $source = $field['source'] ?? 'name';
@endphp

@include('crud::fields.inc.wrapper_start')
    <label>{!! $field['label'] !!}</label>
    <input
        type="text"
        name="{{ $field['name'] }}"
        value="{{ $value }}"
        data-auto-slug-source="{{ $source }}"
        data-auto-slug-new="{{ isset($entry) ? '0' : '1' }}"
        @include('crud::fields.inc.attributes')
    >
    @if (isset($field['hint']))
        <p class="help-block">{!! $field['hint'] !!}</p>
    @endif
@include('crud::fields.inc.wrapper_end')

@push('crud_fields_scripts')
<script>
(function () {
    function slugify(text) {
        return text.normalize('NFKD').replace(/[̀-ͯ]/g, '')
            .toLowerCase().replace(/&/g, ' and ').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
    }

    document.querySelectorAll('input[data-auto-slug-source]').forEach(function (slug) {
        var form = slug.form;
        var source = form && form.querySelector('[name="' + slug.dataset.autoSlugSource + '"]');
        if (!source) return;

        // New products: follow the name until edited. Existing products keep
        // their slug (it is a live link) unless it is cleared.
        var auto = slug.value === '' || (slug.dataset.autoSlugNew === '1' && slug.value === slugify(source.value));

        source.addEventListener('input', function () {
            if (auto) slug.value = slugify(source.value);
        });
        slug.addEventListener('input', function () {
            auto = slug.value === '';
        });
        slug.addEventListener('change', function () {
            if (slug.value !== '') slug.value = slugify(slug.value) || slug.value;
            else { auto = true; slug.value = slugify(source.value); }
        });
    });
})();
</script>
@endpush
