{{-- Rich text editor: bold, italic, headings, lists and links. Saves HTML that the server cleans (App\Support\RichText). --}}
@php
    $value = old_empty_or_null($field['name'], '') ?? $field['value'] ?? $field['default'] ?? '';
    $html = \App\Support\RichText::toHtml($value);
    $id = 'rt-'.\Illuminate\Support\Str::random(6);
@endphp

@include('crud::fields.inc.wrapper_start')
    <label for="{{ $id }}-editor">{!! $field['label'] !!}</label>
    <div class="rt" data-rich-text>
        <div class="rt-toolbar" role="toolbar" aria-label="Formatting">
            <button type="button" class="rt-btn" data-cmd="bold" title="Bold (Ctrl+B)" aria-label="Bold"><strong>B</strong></button>
            <button type="button" class="rt-btn" data-cmd="italic" title="Italic (Ctrl+I)" aria-label="Italic"><em>I</em></button>
            <button type="button" class="rt-btn" data-cmd="underline" title="Underline (Ctrl+U)" aria-label="Underline"><u>U</u></button>
            <button type="button" class="rt-btn" data-cmd="strikeThrough" title="Strikethrough" aria-label="Strikethrough"><s>S</s></button>
            <span class="rt-sep" aria-hidden="true"></span>
            <button type="button" class="rt-btn" data-block="h3" title="Heading" aria-label="Heading">H</button>
            <button type="button" class="rt-btn" data-block="h4" title="Small heading" aria-label="Small heading"><small>H</small></button>
            <button type="button" class="rt-btn" data-block="blockquote" title="Callout" aria-label="Callout"><i class="la la-quote-left"></i></button>
            <span class="rt-sep" aria-hidden="true"></span>
            <button type="button" class="rt-btn" data-cmd="insertUnorderedList" title="Bulleted list" aria-label="Bulleted list"><i class="la la-list-ul"></i></button>
            <button type="button" class="rt-btn" data-cmd="insertOrderedList" title="Numbered list" aria-label="Numbered list"><i class="la la-list-ol"></i></button>
            <span class="rt-sep" aria-hidden="true"></span>
            <button type="button" class="rt-btn" data-link title="Link (Ctrl+K)" aria-label="Link"><i class="la la-link"></i></button>
            <button type="button" class="rt-btn" data-cmd="removeFormat" data-clear title="Clear formatting" aria-label="Clear formatting"><i class="la la-eraser"></i><span class="rt-btn-text">Clear</span></button>
        </div>
        <div
            id="{{ $id }}-editor"
            class="rt-editor form-control"
            contenteditable="true"
            role="textbox"
            aria-multiline="true"
            data-placeholder="{{ $field['placeholder'] ?? '' }}"
        >{!! $html !!}</div>
        <textarea name="{{ $field['name'] }}" class="d-none" hidden>{{ $html }}</textarea>
    </div>
    @if (isset($field['hint']))
        <p class="help-block">{!! $field['hint'] !!}</p>
    @endif
@include('crud::fields.inc.wrapper_end')

@push('crud_fields_styles')
<style>
    .rt { border: 1px solid var(--tblr-border-color, #e2e7e4); border-radius: 8px; background: #fff; overflow: hidden; }
    .rt:focus-within { border-color: var(--tblr-primary, #0f5c47); box-shadow: 0 0 0 3px rgba(15, 92, 71, 0.12); }
    .rt-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 2px; padding: 4px; border-bottom: 1px solid var(--tblr-border-color, #e2e7e4); background: var(--tblr-gray-100, #f1f4f2); }
    .rt-btn { display: inline-flex; align-items: center; justify-content: center; gap: 4px; min-width: 32px; height: 32px; padding: 0 8px; border: 0; border-radius: 6px; background: transparent; color: inherit; font-size: 15px; line-height: 1; cursor: pointer; }
    .rt-btn:hover { background: rgba(21, 33, 29, 0.07); }
    .rt-btn.is-active { background: var(--tblr-primary-bg-subtle, #e6f2ed); color: var(--tblr-primary, #0f5c47); }
    .rt-btn .la { font-size: 18px; }
    .rt-btn-text { font-size: 12px; }
    .rt-sep { width: 1px; height: 20px; margin: 0 4px; background: var(--tblr-border-color, #e2e7e4); }
    .rt-editor.form-control { min-height: 180px; max-height: 480px; overflow-y: auto; border: 0; border-radius: 0; box-shadow: none !important; padding: 12px 14px; line-height: 1.55; }
    .rt-editor:empty::before { content: attr(data-placeholder); color: var(--tblr-muted, #66736e); pointer-events: none; }
    .rt-editor p { margin: 0 0 0.6em; }
    .rt-editor h3 { font-size: 1.15rem; margin: 0.8em 0 0.4em; }
    .rt-editor h4 { font-size: 1rem; margin: 0.8em 0 0.3em; }
    .rt-editor ul, .rt-editor ol { margin: 0 0 0.6em; padding-left: 1.4em; }
    .rt-editor blockquote { margin: 0 0 0.6em; padding: 6px 12px; border-left: 3px solid var(--tblr-primary, #0f5c47); background: var(--tblr-gray-100, #f1f4f2); border-radius: 0 6px 6px 0; }
    .rt-editor a { text-decoration: underline; }
    [data-bs-theme=dark] .rt { background: transparent; }
    [data-bs-theme=dark] .rt-toolbar { background: rgba(255, 255, 255, 0.04); }
</style>
@endpush

@push('crud_fields_scripts')
<script>
(function () {
    if (window.__richTextReady) return;
    window.__richTextReady = true;

    var ALLOWED = { P: 1, BR: 1, STRONG: 1, B: 1, EM: 1, I: 1, U: 1, S: 1, STRIKE: 1, H3: 1, H4: 1, UL: 1, OL: 1, LI: 1, BLOCKQUOTE: 1, A: 1, DIV: 1 };
    var DROP = { SCRIPT: 1, STYLE: 1, META: 1, LINK: 1, TITLE: 1, IFRAME: 1, OBJECT: 1, SVG: 1, TEMPLATE: 1, IMG: 1 };
    var HEADINGS = { H1: 'H3', H2: 'H3', H5: 'H4', H6: 'H4' };

    // Pasted pages bring fonts, colors and classes: keep only the structure we allow.
    function cleanPasted(html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        (function walk(node) {
            Array.prototype.slice.call(node.childNodes).forEach(function (child) {
                if (child.nodeType === 8) { child.remove(); return; }
                if (child.nodeType !== 1) return;
                if (DROP[child.tagName]) { child.remove(); return; }
                walk(child);
                var tag = HEADINGS[child.tagName] || child.tagName;
                if (!ALLOWED[tag]) {
                    child.replaceWith.apply(child, Array.prototype.slice.call(child.childNodes));
                    return;
                }
                if (tag !== child.tagName) {
                    var renamed = doc.createElement(tag);
                    while (child.firstChild) renamed.appendChild(child.firstChild);
                    child.replaceWith(renamed);
                    child = renamed;
                }
                Array.prototype.slice.call(child.attributes).forEach(function (attr) {
                    if (!(child.tagName === 'A' && attr.name === 'href')) child.removeAttribute(attr.name);
                });
            });
        })(doc.body);
        return doc.body.innerHTML;
    }

    function init(root) {
        var editor = root.querySelector('.rt-editor');
        var input = root.querySelector('textarea');
        var buttons = root.querySelectorAll('.rt-btn');

        try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) {}

        function sync() {
            // An editor holding only an empty paragraph or <br> counts as empty.
            var empty = editor.textContent.trim() === '' && !editor.querySelector('li');
            if (empty && editor.innerHTML !== '') editor.innerHTML = '';
            input.value = editor.innerHTML;
        }

        function currentBlock() {
            var value = (document.queryCommandValue('formatBlock') || '').toLowerCase();
            return value.replace(/[<>]/g, '');
        }

        function refreshState() {
            if (!editor.contains(document.getSelection().anchorNode)) return;
            var block = currentBlock();
            buttons.forEach(function (btn) {
                var on = false;
                if (btn.dataset.cmd && !btn.hasAttribute('data-clear')) {
                    try { on = document.queryCommandState(btn.dataset.cmd); } catch (e) {}
                } else if (btn.dataset.block) {
                    on = block === btn.dataset.block;
                } else if (btn.hasAttribute('data-link')) {
                    var node = document.getSelection().anchorNode;
                    on = !!(node && (node.nodeType === 1 ? node : node.parentElement).closest('a'));
                }
                btn.classList.toggle('is-active', on);
                btn.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
        }

        function addLink() {
            var selection = document.getSelection();
            var node = selection.anchorNode;
            var existing = node && (node.nodeType === 1 ? node : node.parentElement).closest('a');
            var url = window.prompt('Link address (https://…). Leave blank to remove the link.', existing ? existing.getAttribute('href') : 'https://');
            if (url === null) return;
            url = url.trim();
            if (url === '' || url === 'https://') {
                document.execCommand('unlink');
                return;
            }
            if (!/^(https?:\/\/|mailto:|\/)/i.test(url)) url = 'https://' + url;
            if (selection.isCollapsed && !existing) {
                document.execCommand('insertHTML', false, '<a href="' + url.replace(/"/g, '&quot;') + '">' + url.replace(/</g, '&lt;') + '</a>');
            } else {
                document.execCommand('createLink', false, url);
            }
        }

        root.querySelector('.rt-toolbar').addEventListener('mousedown', function (e) {
            // Keep the text selection in the editor while clicking the toolbar.
            if (e.target.closest('.rt-btn')) e.preventDefault();
        });

        buttons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                editor.focus();
                if (btn.hasAttribute('data-link')) {
                    addLink();
                } else if (btn.dataset.block) {
                    var target = currentBlock() === btn.dataset.block ? 'p' : btn.dataset.block;
                    document.execCommand('formatBlock', false, '<' + target + '>');
                } else if (btn.hasAttribute('data-clear')) {
                    document.execCommand('removeFormat');
                    document.execCommand('unlink');
                    if (currentBlock() !== 'p') document.execCommand('formatBlock', false, '<p>');
                } else {
                    document.execCommand(btn.dataset.cmd);
                }
                sync();
                refreshState();
            });
        });

        editor.addEventListener('keydown', function (e) {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                addLink();
                sync();
            }
        });

        editor.addEventListener('paste', function (e) {
            var data = e.clipboardData;
            if (!data) return;
            var html = data.getData('text/html');
            var text = data.getData('text/plain');
            e.preventDefault();
            if (html) {
                document.execCommand('insertHTML', false, cleanPasted(html));
            } else if (text) {
                document.execCommand('insertText', false, text);
            }
            sync();
        });

        editor.addEventListener('input', sync);
        editor.addEventListener('blur', sync);
        editor.addEventListener('keyup', refreshState);
        editor.addEventListener('mouseup', refreshState);
        document.addEventListener('selectionchange', refreshState);

        // Links inside the editor shouldn't navigate away on click.
        editor.addEventListener('click', function (e) {
            if (e.target.closest('a')) e.preventDefault();
        });

        if (input.form) input.form.addEventListener('submit', sync);
        sync();
    }

    document.querySelectorAll('[data-rich-text]').forEach(init);
})();
</script>
@endpush
