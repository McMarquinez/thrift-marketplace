{{--
    Ctrl+Enter (Cmd+Enter on Mac) saves the form from any field, the rich text
    editor included. It presses the main Save button, so the chosen save action,
    the spinner and the double-submit guard all work as with a click.
    When adding, Ctrl+Shift+Enter saves and opens a blank form for the next one
    (ProductCrudController::store reads _save_shortcut).
--}}
@php($creating = ! isset($entry))
@push('crud_fields_scripts')
<script>
(function () {
    if (window.__saveShortcutReady) return;
    window.__saveShortcutReady = true;

    var isMac = /Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent);
    var creating = @json($creating);
    var saveButton = document.querySelector('#saveActions button[type="submit"]');
    var form = saveButton && saveButton.form;
    if (!form) return;

    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || !(isMac ? e.metaKey : e.ctrlKey) || e.altKey || e.repeat) return;
        if (e.shiftKey && !creating) return;
        // Only from inside this form, or with nothing focused (the page body).
        if (!form.contains(document.activeElement) && document.activeElement !== document.body) return;
        // An open dialog (photo crop, confirm) owns the keyboard.
        if (document.querySelector('.modal.show')) return;
        e.preventDefault();

        // Sent only with this one submit; removed straight after, so a submit the
        // browser blocks (a required field left empty) doesn't leave it behind.
        var marker = null;
        if (e.shiftKey) {
            marker = document.createElement('input');
            marker.type = 'hidden';
            marker.name = '_save_shortcut';
            marker.value = 'new';
            form.appendChild(marker);
        }
        if (form.requestSubmit) form.requestSubmit(saveButton);
        else saveButton.click();
        if (marker) marker.remove();
    });
})();
</script>
@endpush
