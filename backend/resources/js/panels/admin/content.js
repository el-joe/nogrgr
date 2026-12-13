/**
 * Admin › Website content (blog categories / posts, static pages, FAQs).
 *
 *  - [data-rich-editor]   rich-text fields (panels/ui/rich-editor.js; server sanitises the HTML).
 *  - [data-slug-source]   the English title fills [data-slug-target] until the slug is edited.
 *  - [data-faq-sort]      drag & drop FAQ order (SortableJS), saved on drop.
 */
import { http } from '../../core/http.js';
import { notify } from '../../core/notify.js';
import { loadSortable } from '../core.js';
import { initRichEditors } from '../ui/rich-editor.js';

function slugify(value) {
    return value
        .toString()
        .normalize('NFKD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 120);
}

function bindSlug(root) {
    const source = root.querySelector('[data-slug-source] input, input[data-slug-source]');
    const target = root.querySelector('[data-slug-target] input, input[data-slug-target]');

    if (!source || !target) {
        return;
    }

    let touched = target.value.trim() !== '';
    target.addEventListener('input', () => {
        touched = target.value.trim() !== '';
    });
    source.addEventListener('input', () => {
        if (!touched) {
            target.value = slugify(source.value);
        }
    });
}

async function bindFaqSort(root) {
    const list = root.querySelector('[data-faq-sort]');

    if (!list) {
        return;
    }

    const Sortable = await loadSortable();

    Sortable.create(list, {
        handle: '[data-faq-handle]',
        animation: 180,
        onEnd: async () => {
            const ids = [...list.querySelectorAll('[data-id]')].map((item) => Number(item.dataset.id));

            try {
                const payload = await http.post(list.dataset.faqSort, { ids });
                notify.success(payload?.message);
            } catch {
                // http.js already shows the error toast
            }
        },
    });
}

export default function initContent(root = document) {
    initRichEditors(root);
    bindSlug(root);
    bindFaqSort(root);
}
