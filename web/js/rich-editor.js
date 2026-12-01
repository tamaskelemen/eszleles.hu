/**
 * A simple editor for the posts: bold, italic, lists and links over a contenteditable box. It replaces a
 * <textarea data-rich-editor> and keeps its value in sync, so the form posts the HTML. The server sanitizes it
 * (Post::purify()), links typed in the text become clickable there.
 *
 * Pasted text loses its formatting (Word, web pages), only the text and its line breaks stay.
 *
 * <textarea data-rich-editor="headings"> has heading buttons too (the knowledge base, KnowledgeArticle::ALLOWED_HTML).
 */
(function richEditor() {
    'use strict';

    var BUTTONS = [
        {command: 'bold', icon: 'fa-bold', label: 'Félkövér (Ctrl+B)'},
        {command: 'italic', icon: 'fa-italic', label: 'Dőlt (Ctrl+I)'},
        {command: 'insertUnorderedList', icon: 'fa-list-ul', label: 'Felsorolás'},
        {command: 'insertOrderedList', icon: 'fa-list-ol', label: 'Számozott lista'},
        {command: 'createLink', icon: 'fa-link', label: 'Link'},
        {command: 'unlink', icon: 'fa-chain-broken', label: 'Link törlése'}
    ];

    var HEADING_BUTTONS = [
        {command: 'formatBlock', value: 'h2', text: 'H2', label: 'Fejezetcím (a tartalomjegyzékbe kerül)'},
        {command: 'formatBlock', value: 'h3', text: 'H3', label: 'Alcím'},
        {command: 'formatBlock', value: 'p', icon: 'fa-paragraph', label: 'Sima bekezdés'},
        {command: 'formatBlock', value: 'blockquote', icon: 'fa-quote-right', label: 'Idézet, kiemelt megjegyzés'}
    ];

    function init(textarea) {
        var toolbar = document.createElement('div');
        var box = document.createElement('div');
        var wrapper = document.createElement('div');

        wrapper.className = 'rich-editor';
        toolbar.className = 'rich-editor__toolbar';
        toolbar.setAttribute('role', 'toolbar');
        toolbar.setAttribute('aria-label', 'Formázás');

        box.className = 'rich-editor__box form-control';
        box.contentEditable = 'true';
        box.setAttribute('role', 'textbox');
        box.setAttribute('aria-multiline', 'true');
        if (textarea.id) {
            var label = document.querySelector('label[for="' + textarea.id + '"]');
            if (label) {
                label.id = label.id || textarea.id + '-label';
                box.setAttribute('aria-labelledby', label.id);
                label.addEventListener('click', function focusBox() {
                    box.focus();
                });
            }
        }
        if (textarea.placeholder) {
            box.dataset.placeholder = textarea.placeholder;
        }
        box.innerHTML = textarea.value;

        var buttons = textarea.dataset.richEditor === 'headings' ? BUTTONS.concat(HEADING_BUTTONS) : BUTTONS;
        buttons.forEach(function addButton(definition) {
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'rich-editor__button';
            button.title = definition.label;
            button.setAttribute('aria-label', definition.label);
            button.dataset.command = definition.command;
            if (definition.value) {
                button.dataset.value = definition.value;
            }
            button.innerHTML = definition.icon
                ? '<i class="fa ' + definition.icon + '" aria-hidden="true"></i>'
                : '<span class="rich-editor__text" aria-hidden="true">' + definition.text + '</span>';
            if (definition.command === 'formatBlock') {
                button.setAttribute('aria-pressed', 'false');
            } else if (definition.command !== 'createLink' && definition.command !== 'unlink') {
                button.setAttribute('aria-pressed', 'false');
            }
            toolbar.appendChild(button);
        });

        textarea.hidden = true;
        textarea.parentNode.insertBefore(wrapper, textarea);
        wrapper.appendChild(toolbar);
        wrapper.appendChild(box);
        wrapper.appendChild(textarea);

        try {
            document.execCommand('defaultParagraphSeparator', false, 'p');
        } catch (e) {
            // old browsers make <div>s, the server accepts those too
        }

        function sync() {
            var html = box.innerHTML;
            // an emptied box still has a <br> or an empty paragraph
            textarea.value = box.textContent.trim() === '' && !box.querySelector('li') ? '' : html;
            box.classList.toggle('rich-editor__box--empty', textarea.value === '');
        }

        function updateState() {
            toolbar.querySelectorAll('[aria-pressed]').forEach(function update(button) {
                var isOn = false;
                try {
                    isOn = button.dataset.command === 'formatBlock'
                        ? document.queryCommandValue('formatBlock').toLowerCase() === button.dataset.value
                        : document.queryCommandState(button.dataset.command);
                } catch (e) {
                    // not supported, stays off
                }
                button.setAttribute('aria-pressed', isOn ? 'true' : 'false');
            });
        }

        toolbar.addEventListener('mousedown', function keepSelection(event) {
            // the selection in the box must not be lost
            if (event.target.closest('button')) {
                event.preventDefault();
            }
        });

        toolbar.addEventListener('click', function onButton(event) {
            var button = event.target.closest('button');
            if (!button) {
                return;
            }
            box.focus();

            if (button.dataset.command === 'createLink') {
                var url = window.prompt('A link címe (https://...)', 'https://');
                if (!url || url === 'https://') {
                    return;
                }
                if (!/^(https?:\/\/|mailto:)/i.test(url)) {
                    url = 'https://' + url;
                }
                if (window.getSelection().isCollapsed) {
                    document.execCommand('insertHTML', false, '<a href="' + encodeURI(url).replace(/"/g, '%22') + '">' + escapeHtml(url) + '</a>');
                } else {
                    document.execCommand('createLink', false, url);
                }
            } else if (button.dataset.command === 'formatBlock') {
                // the brackets are needed by some browsers
                document.execCommand('formatBlock', false, '<' + button.dataset.value + '>');
            } else {
                document.execCommand(button.dataset.command, false, null);
            }

            sync();
            updateState();
        });

        box.addEventListener('paste', function pastePlain(event) {
            var clipboard = event.clipboardData || window.clipboardData;
            if (!clipboard) {
                return;
            }
            event.preventDefault();
            var text = clipboard.getData('text/plain');
            var paragraphs = text.replace(/\r\n?/g, '\n').split(/\n{2,}/);
            var html = paragraphs.map(function toHtml(paragraph) {
                return escapeHtml(paragraph).replace(/\n/g, '<br>');
            }).join('</p><p>');
            document.execCommand('insertHTML', false, paragraphs.length > 1 ? '<p>' + html + '</p>' : html);
            sync();
        });

        box.addEventListener('input', sync);
        box.addEventListener('keyup', updateState);
        box.addEventListener('mouseup', updateState);
        if (textarea.form) {
            textarea.form.addEventListener('submit', sync);
        }

        sync();
    }

    function escapeHtml(text) {
        var div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    document.querySelectorAll('textarea[data-rich-editor]').forEach(init);
})();
