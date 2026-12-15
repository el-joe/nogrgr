/**
 * Rich-text field (content::admin.partials.rich-editor): toolbar + contenteditable
 * mirrored into the hidden textarea. Used by Admin › Website content, Vendor › Store
 * pages and the vendor page builder. The server sanitises the saved HTML again
 * (EmailHtmlSanitizer); the client clean-up here only keeps pasted content tidy.
 *
 *  - B / I, H2 / H3, lists, quote toggle; × clears formatting (inline + heading/quote).
 *  - Link: inline popover (http(s), mailto, tel, site-relative "/…"; never javascript:),
 *    edits or removes the link under the caret.
 *  - Active state via aria-pressed; Ctrl/Cmd + B / I / K.
 */
const ALLOWED_TAGS = new Set(['P', 'BR', 'STRONG', 'B', 'EM', 'I', 'U', 'S', 'H2', 'H3', 'UL', 'OL', 'LI', 'BLOCKQUOTE', 'CODE', 'PRE', 'A', 'HR']);
const DROPPED_TAGS = new Set(['SCRIPT', 'STYLE', 'IFRAME', 'OBJECT', 'EMBED', 'FORM', 'INPUT', 'BUTTON', 'TEXTAREA', 'SELECT', 'SVG', 'MATH', 'LINK', 'META', 'BASE', 'HEAD', 'TITLE', 'TEMPLATE', 'NOSCRIPT', 'IMG', 'VIDEO', 'AUDIO']);
const BLOCK_TAGS = new Set(['H1', 'H4', 'H5', 'H6', 'DIV', 'SECTION', 'ARTICLE', 'HEADER', 'FOOTER', 'TABLE', 'TR']);

/**
 * Normalises a link typed by the user; returns null when it is not allowed.
 * "example.com" becomes "https://example.com".
 */
export function normaliseUrl(value) {
    let url = String(value ?? '').trim();

    if (url === '') {
        return null;
    }

    if (/^[a-z0-9-]+(\.[a-z0-9-]+)+([/?#].*)?$/i.test(url)) {
        url = `https://${url}`;
    }

    if (/^https?:\/\//i.test(url)) {
        try {
            const parsed = new URL(url);

            return parsed.hostname.includes('.') || parsed.hostname === 'localhost' ? url : null;
        } catch {
            return null;
        }
    }

    if (/^mailto:[^\s@]+@[^\s@]+\.[^\s@]+$/i.test(url)) {
        return url;
    }

    if (/^tel:\+?[0-9 ()\-.]{3,}$/i.test(url)) {
        return url.replace(/\s+/g, '');
    }

    if (/^\/(?!\/)[^\s]*$/.test(url)) {
        return url;
    }

    return null;
}

const MEDIA_ATTRIBUTES = { IMG: ['src', 'alt', 'title'], TABLE: [], THEAD: [], TBODY: [], TR: [], TH: ['colspan', 'rowspan'], TD: ['colspan', 'rowspan'] };

/**
 * Allow-list clean-up of HTML (mirrors the server sanitiser). Pasted content loses
 * tables and images; `media` keeps them (existing content put into the editor).
 */
export function cleanHtml(html, { media = false } = {}) {
    const doc = new DOMParser().parseFromString(`<body>${html}</body>`, 'text/html');

    const walk = (node) => {
        [...node.childNodes].forEach((child) => {
            if (child.nodeType === Node.COMMENT_NODE) {
                child.remove();

                return;
            }

            if (child.nodeType !== Node.ELEMENT_NODE) {
                return;
            }

            const tag = child.tagName;

            if (media && Object.hasOwn(MEDIA_ATTRIBUTES, tag)) {
                walk(child);
                [...child.attributes].forEach((attribute) => {
                    if (!MEDIA_ATTRIBUTES[tag].includes(attribute.name) || (attribute.name === 'src' && !/^https?:\/\//i.test(attribute.value))) {
                        child.removeAttribute(attribute.name);
                    }
                });

                return;
            }

            if (DROPPED_TAGS.has(tag)) {
                child.remove();

                return;
            }

            walk(child);

            if (tag === 'H1') {
                const h2 = doc.createElement('h2');
                h2.append(...child.childNodes);
                child.replaceWith(h2);

                return;
            }

            if (!ALLOWED_TAGS.has(tag)) {
                // Unwrap, keeping a paragraph break for block containers.
                if (BLOCK_TAGS.has(tag) && child.textContent.trim() !== '' && ![...child.children].some((c) => ALLOWED_TAGS.has(c.tagName) && c.tagName !== 'BR' && /^(P|H2|H3|UL|OL|BLOCKQUOTE|PRE)$/.test(c.tagName))) {
                    const p = doc.createElement('p');
                    p.append(...child.childNodes);
                    child.replaceWith(p);
                } else {
                    child.replaceWith(...child.childNodes);
                }

                return;
            }

            [...child.attributes].forEach((attribute) => {
                const keep = tag === 'A' && attribute.name === 'href' && normaliseUrl(attribute.value) !== null;

                if (!keep) {
                    child.removeAttribute(attribute.name);
                }
            });
        });
    };

    walk(doc.body);

    return doc.body.innerHTML;
}

function escapeHtml(text) {
    return text.replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
}

function textToHtml(text) {
    return text
        .replace(/\r\n?/g, '\n')
        .split(/\n{2,}/)
        .map((paragraph) => `<p>${escapeHtml(paragraph).replace(/\n/g, '<br>')}</p>`)
        .join('');
}

/** Text of an HTML value, for previews. */
export function htmlToText(html) {
    return new DOMParser().parseFromString(String(html ?? '').replace(/<(br|\/p|\/li|\/h[1-6]|\/div|\/tr|\/td|\/th)\b[^>]*>/gi, '$&\n'), 'text/html').body.textContent.trim();
}

/** "<p><br></p>" left by an emptied editor is no value. */
function areaHtml(area) {
    return area.textContent.trim() === '' && !area.querySelector('img, table, hr') ? '' : area.innerHTML;
}

/**
 * Lets `host` (a wrapper of a rich editor without a name) edit `textarea` while `on`:
 * for modals whose one value field is HTML for some records only. The textarea stays the
 * posted field; call again after changing its value.
 */
export function toggleRich(host, textarea, on) {
    const editor = host.querySelector('[data-rich-editor]');
    const area = editor.querySelector('[data-editor-area]');
    const input = editor.querySelector('[data-editor-input]');
    bindEditor(editor);

    if (!host.dataset.richBound) {
        host.dataset.richBound = '1';
        input.addEventListener('input', () => {
            textarea.value = input.value;
            textarea.dispatchEvent(new Event('input', { bubbles: true }));
        });
    }

    host.hidden = !on;
    textarea.hidden = on;
    textarea.labels.forEach((label) => (label.hidden = on));
    area.innerHTML = !on ? '' : /<\/?[a-z][^>]*>/i.test(textarea.value) ? cleanHtml(textarea.value, { media: true }) : textToHtml(textarea.value);
    input.value = areaHtml(area);
}

function bindEditor(editor) {
    const area = editor.querySelector('[data-editor-area]');
    const input = editor.querySelector('[data-editor-input]');

    if (!area || !input || editor.dataset.editorBound) {
        return;
    }

    editor.dataset.editorBound = '1';

    // The browser's own serialisation, so a focus + blur alone is not an edit.
    input.value = areaHtml(area);

    const buttons = [...editor.querySelectorAll('[data-editor-command]')];
    const popover = editor.querySelector('[data-editor-link]');
    const linkInput = popover?.querySelector('[data-editor-link-input]');
    const linkError = popover?.querySelector('[data-editor-link-error]');
    const linkRemove = popover?.querySelector('[data-editor-link-remove]');
    let savedRange = null;
    let editingLink = null;

    const sync = () => {
        const html = areaHtml(area);

        if (input.value !== html) {
            input.value = html;
            input.dispatchEvent(new Event('input', { bubbles: true }));
        }
    };

    const selectionRange = () => {
        const selection = window.getSelection();

        if (!selection || selection.rangeCount === 0) {
            return null;
        }

        const range = selection.getRangeAt(0);

        return area.contains(range.commonAncestorContainer) ? range : null;
    };

    const closestInArea = (node, selector) => {
        const element = node?.nodeType === Node.ELEMENT_NODE ? node : node?.parentElement;
        const match = element?.closest(selector);

        return match && area.contains(match) && match !== area ? match : null;
    };

    const restoreRange = () => {
        area.focus();

        if (savedRange) {
            const selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(savedRange);
        }
    };

    const exec = (command, value = null) => document.execCommand(command, false, value);

    const unwrap = (element) => {
        const hasBlocks = [...element.children].some((child) => /^(P|H2|H3|UL|OL|PRE|BLOCKQUOTE)$/.test(child.tagName));

        if (hasBlocks) {
            element.replaceWith(...element.childNodes);
        } else {
            const p = document.createElement('p');
            p.append(...element.childNodes);
            element.replaceWith(p);
        }
    };

    const toggleBlock = (tag) => {
        const range = selectionRange();
        const current = closestInArea(range?.startContainer, tag);

        if (tag === 'blockquote' && current) {
            unwrap(current);
        } else {
            exec('formatBlock', current ? '<p>' : `<${tag}>`);
        }
    };

    const updateState = () => {
        const range = selectionRange();

        buttons.forEach((button) => {
            let active = false;

            if (range) {
                switch (button.dataset.editorCommand) {
                    // DOM ancestry, not queryCommandState: headings are bold by style, not by markup.
                    case 'bold': active = Boolean(closestInArea(range.startContainer, 'b, strong')); break;
                    case 'italic': active = Boolean(closestInArea(range.startContainer, 'i, em')); break;
                    case 'ul': active = Boolean(closestInArea(range.startContainer, 'ul')); break;
                    case 'ol': active = Boolean(closestInArea(range.startContainer, 'ol')); break;
                    case 'h2': active = Boolean(closestInArea(range.startContainer, 'h2')); break;
                    case 'h3': active = Boolean(closestInArea(range.startContainer, 'h3')); break;
                    case 'quote': active = Boolean(closestInArea(range.startContainer, 'blockquote')); break;
                    case 'link': active = Boolean(closestInArea(range.startContainer, 'a')); break;
                    default: break;
                }
            }

            if (button.dataset.editorCommand !== 'clear') {
                button.setAttribute('aria-pressed', active ? 'true' : 'false');
            }
        });
    };

    const closeLink = (refocus = true) => {
        if (!popover || popover.hidden) {
            return;
        }

        popover.hidden = true;
        linkError.hidden = true;
        editingLink = null;

        if (refocus) {
            restoreRange();
        }
    };

    const openLink = () => {
        if (!popover) {
            return;
        }

        const range = selectionRange();
        savedRange = range ? range.cloneRange() : null;
        editingLink = range ? closestInArea(range.startContainer, 'a') : null;
        linkInput.value = editingLink?.getAttribute('href') ?? '';
        linkRemove.hidden = !editingLink;
        linkError.hidden = true;
        linkInput.removeAttribute('aria-invalid');
        popover.hidden = false;
        linkInput.focus();
        linkInput.select();
    };

    const applyLink = () => {
        const url = normaliseUrl(linkInput.value);

        if (!url) {
            linkError.hidden = false;
            linkInput.setAttribute('aria-invalid', 'true');
            linkInput.focus();

            return;
        }

        const anchor = editingLink;
        closeLink();

        if (anchor) {
            anchor.setAttribute('href', url);
        } else if (!savedRange || savedRange.collapsed) {
            exec('insertHTML', `<a href="${escapeHtml(url)}">${escapeHtml(url.replace(/^(mailto:|tel:)/i, ''))}</a>`);
        } else {
            exec('createLink', url);
        }

        sync();
        updateState();
    };

    const removeLink = () => {
        const anchor = editingLink;
        closeLink();

        if (anchor) {
            anchor.replaceWith(...anchor.childNodes);
        }

        sync();
        updateState();
    };

    const run = (command) => {
        if (command === 'link') {
            openLink();

            return;
        }

        area.focus();

        switch (command) {
            case 'bold': exec('bold'); break;
            case 'italic': exec('italic'); break;
            case 'h2': toggleBlock('h2'); break;
            case 'h3': toggleBlock('h3'); break;
            case 'quote': toggleBlock('blockquote'); break;
            case 'ul': exec('insertUnorderedList'); break;
            case 'ol': exec('insertOrderedList'); break;
            case 'clear': {
                exec('removeFormat');
                exec('unlink');
                const range = selectionRange();
                const block = closestInArea(range?.startContainer, 'h2, h3, blockquote');

                if (block?.tagName === 'BLOCKQUOTE') {
                    unwrap(block);
                } else if (block) {
                    exec('formatBlock', '<p>');
                }
                break;
            }
            default: break;
        }

        sync();
        updateState();
    };

    area.addEventListener('focus', () => {
        exec('defaultParagraphSeparator', 'p');
        exec('styleWithCSS', false);
    });
    area.addEventListener('input', sync);
    area.addEventListener('blur', sync);
    area.addEventListener('keyup', updateState);
    area.addEventListener('mouseup', updateState);
    document.addEventListener('selectionchange', () => {
        if (document.activeElement === area) {
            updateState();
        }
    });

    area.addEventListener('keydown', (event) => {
        if (!(event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey) {
            return;
        }

        const command = { b: 'bold', i: 'italic', k: 'link' }[event.key.toLowerCase()];

        if (command) {
            // The panel's global Ctrl/Cmd + K (search) must not take the focus from the editor.
            event.preventDefault();
            event.stopPropagation();
            run(command);
        }
    });

    area.addEventListener('paste', (event) => {
        const data = event.clipboardData;

        if (!data) {
            return;
        }

        event.preventDefault();
        const html = data.getData('text/html');
        exec('insertHTML', html ? cleanHtml(html) : textToHtml(data.getData('text/plain')));
        sync();
    });

    area.addEventListener('drop', (event) => {
        // Dropped HTML/files would bypass the paste clean-up; plain text drops still work.
        if (event.dataTransfer?.types.includes('text/html') || event.dataTransfer?.files.length) {
            event.preventDefault();
        }
    });

    buttons.forEach((button) => {
        button.addEventListener('mousedown', (event) => event.preventDefault());
        button.addEventListener('click', () => run(button.dataset.editorCommand));
    });

    if (popover) {
        popover.querySelector('[data-editor-link-apply]')?.addEventListener('click', applyLink);
        popover.querySelector('[data-editor-link-cancel]')?.addEventListener('click', () => closeLink());
        linkRemove?.addEventListener('click', removeLink);
        linkInput.addEventListener('input', () => {
            linkError.hidden = true;
            linkInput.removeAttribute('aria-invalid');
        });
        linkInput.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                applyLink();
            } else if (event.key === 'Escape') {
                event.preventDefault();
                closeLink();
            }
        });
        document.addEventListener('mousedown', (event) => {
            if (!popover.hidden && !popover.contains(event.target) && !event.target.closest?.('[data-editor-command="link"]')) {
                closeLink(false);
            }
        });
    }

    updateState();
}

export function initRichEditors(root = document) {
    root.querySelectorAll('[data-rich-editor]').forEach(bindEditor);

    const forms = root.matches?.('form[data-content-form]') ? [root] : [...root.querySelectorAll('form[data-content-form]')];

    forms.forEach((form) => {
        if (form.dataset.editorSubmitBound) {
            return;
        }

        form.dataset.editorSubmitBound = '1';
        form.addEventListener('submit', () => {
            form.querySelectorAll('[data-rich-editor]').forEach((editor) => {
                const area = editor.querySelector('[data-editor-area]');
                const input = editor.querySelector('[data-editor-input]');

                if (area && input) {
                    input.value = area.innerHTML;
                }
            });
        }, { capture: true });
    });
}
