/**
 * Vendor › Store design › Menus, loaded for [data-page="vendor-menus"]:
 *
 *   - add / edit modals (remote fragments: column form, link form)
 *   - link form: only the chosen destination's field shows ([data-target-field]); the
 *     footer-column select only for footer links; the "label is optional" hint follows
 *     the destination kind
 *   - drag & drop (mouse and touch): footer columns
 *     ([data-column-sort]) and links ([data-link-list]); footer column lists share one
 *     group so a link can move to another column. Saved on drop; a failed save reloads
 *     the page so the list never shows an order the server does not have.
 */
import { http } from '../../core/http.js';
import { loadSortable } from '../core.js';
import { bindRemoteModals } from '../remote-modal.js';

const LABEL_OPTIONAL = ['page', 'category', 'builtin'];

function wireLinkForm(form) {
    const typeGroup = form.querySelector('[data-menu-target-type]');
    const placement = form.querySelector('[data-menu-placement]');
    const hint = form.querySelector('[data-label-optional-help]');

    const syncType = () => {
        const type = typeGroup?.querySelector('input:checked')?.value ?? 'page';
        form.querySelectorAll('[data-target-field]').forEach((field) => {
            field.hidden = field.dataset.targetField !== type;
        });

        if (hint) {
            hint.hidden = !LABEL_OPTIONAL.includes(type);
        }
    };

    const syncPlacement = () => {
        form.querySelectorAll('[data-when-placement]').forEach((field) => {
            field.hidden = field.dataset.whenPlacement !== placement?.value;
        });
    };

    typeGroup?.addEventListener('change', syncType);
    placement?.addEventListener('change', syncPlacement);
    syncType();
    syncPlacement();
}

async function save(url, payload) {
    try {
        await http.post(url, payload);
    } catch {
        // http.js already showed the error toast; reload so the order matches the server.
        window.setTimeout(() => window.location.reload(), 1200);
    }
}

function bindSorting(root) {
    const columns = root.querySelector('[data-column-sort]');
    const lists = [...root.querySelectorAll('[data-link-list][data-sort-url]')];

    if (!columns && lists.length === 0) {
        return;
    }

    loadSortable().then((Sortable) => {
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        // Pointer-event dragging (not native HTML5 DnD): same feel for mouse, pen and touch.
        const shared = { animation: reduced ? 0 : 180, ghostClass: 'opacity-40', chosenClass: 'shadow-md', forceFallback: true, fallbackOnBody: true, fallbackClass: 'shadow-lg', delayOnTouchOnly: true, delay: 120 };

        if (columns) {
            Sortable.create(columns, {
                ...shared,
                handle: '[data-column-handle]',
                onEnd: (event) => {
                    if (event.oldIndex !== event.newIndex) {
                        save(columns.dataset.columnSort, { ids: [...columns.children].map((item) => Number(item.dataset.id)) });
                    }
                },
            });
        }

        lists.forEach((list) => {
            const placement = list.dataset.placement;

            Sortable.create(list, {
                ...shared,
                handle: '[data-drag-handle]',
                // Footer column links can move between columns; header / bottom bar stay put.
                group: placement === 'footer' ? { name: 'menu-footer-links', pull: true, put: true } : `menu-${placement}`,
                onSort: () => {
                    // Fires on both lists of a cross-column move: each saves its own order.
                    const payload = { placement, ids: [...list.querySelectorAll(':scope > li[data-id]')].map((item) => Number(item.dataset.id)) };

                    if (list.dataset.column) {
                        payload.column_id = Number(list.dataset.column);
                    }

                    if (payload.ids.length > 0) {
                        save(list.dataset.sortUrl, payload);
                    }
                },
            });
        });
    });
}

export default function initMenus(root) {
    const scope = root ?? document;

    bindRemoteModals(scope);
    bindSorting(scope);

    document.addEventListener('remote-modal:loaded', (event) => {
        const form = event.detail?.body?.querySelector('[data-menu-link-form]');

        if (form) {
            wireLinkForm(form);
        }
    });
}
