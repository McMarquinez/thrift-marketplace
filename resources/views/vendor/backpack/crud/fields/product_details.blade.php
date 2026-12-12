{{--
    Item details (Color, Size, ...) as name/value rows. Tap a quick-add chip to
    add a row with the name filled in, then tap a suggested value or type one.
    $field['suggestions']: name => list of values (presets plus what the shop already uses).
--}}
@php
    $old = old($field['name']);
    $rows = \App\Models\Product::normalizeDetails(is_array($old) ? $old : ($field['value'] ?? []));
    // Keep half-filled rows after a failed save so nothing typed is lost.
    if (is_array($old)) {
        $rows = array_values(array_filter(array_map(fn ($r) => ['name' => (string) ($r['name'] ?? ''), 'value' => (string) ($r['value'] ?? '')], $old), fn ($r) => $r['name'] !== '' || $r['value'] !== ''));
    }
    $suggestions = $field['suggestions'] ?? [];
    $fieldName = $field['name'];
@endphp

@include('crud::fields.inc.wrapper_start')
    <label>{!! $field['label'] !!}</label>
    <div class="pd" data-product-details data-name="{{ $fieldName }}" data-suggestions='@json($suggestions, JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_AMP)'>
        <input type="hidden" name="details_shown" value="1">

        <div class="pd-quick" aria-label="Quick add">
            <span class="pd-quick-label">Quick add</span>
            @foreach (array_keys($suggestions) as $name)
                <button type="button" class="pd-chip" data-add="{{ $name }}"><i class="la la-plus" aria-hidden="true"></i>{{ $name }}</button>
            @endforeach
            <button type="button" class="pd-chip pd-chip-ghost" data-add=""><i class="la la-plus" aria-hidden="true"></i>Other…</button>
        </div>

        <div class="pd-rows" data-rows>
            @foreach ($rows as $i => $row)
                <div class="pd-row" data-row>
                    <input type="text" class="form-control pd-name" name="{{ $fieldName }}[{{ $i }}][name]" value="{{ $row['name'] }}" placeholder="Detail, e.g. Color" maxlength="60" aria-label="Detail name">
                    <input type="text" class="form-control pd-value" name="{{ $fieldName }}[{{ $i }}][value]" value="{{ $row['value'] }}" placeholder="Value" maxlength="255" aria-label="Value">
                    <button type="button" class="pd-remove" data-remove title="Remove" aria-label="Remove this detail"><i class="la la-times"></i></button>
                    <div class="pd-picks" data-picks></div>
                </div>
            @endforeach
        </div>
        <p class="pd-empty" data-empty @if ($rows) hidden @endif>No details yet. Tap a chip above to add one.</p>

        <template data-row-template>
            <div class="pd-row" data-row>
                <input type="text" class="form-control pd-name" placeholder="Detail, e.g. Color" maxlength="60" aria-label="Detail name">
                <input type="text" class="form-control pd-value" placeholder="Value" maxlength="255" aria-label="Value">
                <button type="button" class="pd-remove" data-remove title="Remove" aria-label="Remove this detail"><i class="la la-times"></i></button>
                <div class="pd-picks" data-picks></div>
            </div>
        </template>
    </div>
    @if (isset($field['hint']))
        <p class="help-block">{!! $field['hint'] !!}</p>
    @endif
@include('crud::fields.inc.wrapper_end')

@push('crud_fields_styles')
<style>
    .pd-quick { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-bottom: 10px; }
    .pd-quick-label { font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.04em; color: var(--tblr-muted, #66736e); margin-right: 4px; }
    .pd-chip, .pd-pick { display: inline-flex; align-items: center; gap: 4px; padding: 4px 10px; border: 1px solid var(--tblr-border-color, #e2e7e4); border-radius: 999px; background: #fff; color: inherit; font-size: 13px; line-height: 1.4; cursor: pointer; transition: background 0.15s, border-color 0.15s; }
    .pd-chip:hover, .pd-pick:hover { border-color: var(--tblr-primary, #0f5c47); background: var(--tblr-primary-bg-subtle, #e6f2ed); }
    .pd-chip .la { font-size: 12px; opacity: 0.7; }
    .pd-chip.is-used { background: var(--tblr-primary-bg-subtle, #e6f2ed); border-color: var(--tblr-primary-border-subtle, #b9dbcd); color: var(--tblr-primary, #0f5c47); }
    .pd-chip.is-used .la::before { content: "\f00c"; }
    .pd-chip-ghost { border-style: dashed; }
    .pd-rows { display: flex; flex-direction: column; gap: 8px; }
    .pd-row { display: grid; grid-template-columns: minmax(120px, 2fr) 5fr auto; gap: 8px; align-items: center; }
    .pd-name { font-weight: 600; }
    .pd-remove { width: 34px; height: 34px; border: 0; border-radius: 6px; background: transparent; color: var(--tblr-muted, #66736e); cursor: pointer; }
    .pd-remove:hover { background: rgba(185, 28, 28, 0.08); color: var(--tblr-danger, #b91c1c); }
    .pd-picks { grid-column: 2 / 4; display: flex; flex-wrap: wrap; gap: 4px; }
    .pd-picks:empty { display: none; }
    .pd-pick { padding: 2px 9px; font-size: 12px; }
    .pd-pick.is-picked { background: var(--tblr-primary, #0f5c47); border-color: var(--tblr-primary, #0f5c47); color: #fff; }
    .pd-empty { margin: 0; font-size: 13px; color: var(--tblr-muted, #66736e); }
    .pd-row.is-new { animation: pd-in 0.25s ease; }
    @keyframes pd-in { from { opacity: 0; transform: translateY(-4px); } }
    @media (max-width: 575px) {
        .pd-row { grid-template-columns: 1fr auto; }
        .pd-value { grid-column: 1 / 2; }
        .pd-name { grid-column: 1 / 2; }
        .pd-remove { grid-row: 1; grid-column: 2; }
        .pd-picks { grid-column: 1 / 3; }
    }
    [data-bs-theme=dark] .pd-chip, [data-bs-theme=dark] .pd-pick { background: transparent; }
</style>
@endpush

@push('crud_fields_scripts')
<script>
(function () {
    document.querySelectorAll('[data-product-details]').forEach(function (root) {
        var fieldName = root.dataset.name;
        var suggestions = JSON.parse(root.dataset.suggestions || '{}');
        var rowsBox = root.querySelector('[data-rows]');
        var template = root.querySelector('[data-row-template]');
        var empty = root.querySelector('[data-empty]');
        var chips = root.querySelectorAll('[data-add]');

        // Case-insensitive lookup, so "colour"/"color" typed by hand still gets suggestions.
        function valuesFor(name) {
            var key = Object.keys(suggestions).find(function (k) { return k.toLowerCase() === name.trim().toLowerCase(); });
            return key ? suggestions[key] : [];
        }

        function rows() {
            return Array.prototype.slice.call(rowsBox.querySelectorAll('[data-row]'));
        }

        // Inputs are numbered in order so the server receives a clean list.
        function renumber() {
            rows().forEach(function (row, i) {
                row.querySelector('.pd-name').name = fieldName + '[' + i + '][name]';
                row.querySelector('.pd-value').name = fieldName + '[' + i + '][value]';
            });
            empty.hidden = rows().length > 0;
            var used = rows().map(function (row) { return row.querySelector('.pd-name').value.trim().toLowerCase(); });
            chips.forEach(function (chip) {
                chip.classList.toggle('is-used', chip.dataset.add !== '' && used.indexOf(chip.dataset.add.toLowerCase()) !== -1);
            });
        }

        function renderPicks(row) {
            var name = row.querySelector('.pd-name').value;
            var valueInput = row.querySelector('.pd-value');
            var box = row.querySelector('[data-picks]');
            var current = valueInput.value.trim().toLowerCase();
            box.innerHTML = '';
            valuesFor(name).forEach(function (value) {
                var pick = document.createElement('button');
                pick.type = 'button';
                pick.className = 'pd-pick' + (value.toLowerCase() === current ? ' is-picked' : '');
                pick.textContent = value;
                pick.addEventListener('click', function () {
                    valueInput.value = value;
                    renderPicks(row);
                    // Next empty row, else back to the chips for the next detail.
                    var next = rows().find(function (r) { return r.querySelector('.pd-value').value.trim() === ''; });
                    if (next) next.querySelector('.pd-value').focus();
                });
                box.appendChild(pick);
            });
        }

        function wire(row) {
            var nameInput = row.querySelector('.pd-name');
            var valueInput = row.querySelector('.pd-value');
            nameInput.addEventListener('input', function () { renderPicks(row); renumber(); });
            valueInput.addEventListener('input', function () { renderPicks(row); });
            // Enter in a value adds another row instead of submitting the whole form.
            [nameInput, valueInput].forEach(function (input) {
                input.addEventListener('keydown', function (e) {
                    if (e.key !== 'Enter' || e.ctrlKey || e.metaKey) return;
                    e.preventDefault();
                    if (input === nameInput) valueInput.focus();
                    else addRow('').querySelector('.pd-name').focus();
                });
            });
            row.querySelector('[data-remove]').addEventListener('click', function () {
                row.remove();
                renumber();
            });
            renderPicks(row);
        }

        function addRow(name) {
            var row = template.content.firstElementChild.cloneNode(true);
            row.querySelector('.pd-name').value = name;
            row.classList.add('is-new');
            rowsBox.appendChild(row);
            wire(row);
            renumber();
            return row;
        }

        chips.forEach(function (chip) {
            chip.addEventListener('click', function () {
                var name = chip.dataset.add;
                // Already there and still empty: just jump to it.
                var existing = name && rows().find(function (row) {
                    return row.querySelector('.pd-name').value.trim().toLowerCase() === name.toLowerCase()
                        && row.querySelector('.pd-value').value.trim() === '';
                });
                var row = existing || addRow(name);
                row.querySelector(name ? '.pd-value' : '.pd-name').focus();
            });
        });

        rows().forEach(wire);
        renumber();
    });
})();
</script>
@endpush
