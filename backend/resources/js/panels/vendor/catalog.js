/**
 * Vendor catalog pages (VEN-010 … 016), loaded for [data-page="vendor-catalog"].
 *
 *  - remote modals: price list (VEN-010a), shipping details (010e), edit request (013a),
 *    new product preview (011a), select markets (015a / 015b), request detail (013)
 *  - price list: product + per-variant sheet (price-sheet.js, decision #206); bulk markup
 *    for selected product cards as a queued apply with progress polling
 *  - product edit pricing tab: live row preview + summary; Content tab "Translate with AI"
 *    (VEN-012b) and the product action modals of the card ⋯ menu / header (decision #218,
 *    product-actions/: social posts, AI price data, translate, share)
 *  - new products: add one / selected / all
 *  - product sort: drag & drop (SortableJS) + keyboard moves, save order
 *  - own product form: variants repeater, countries picker; markets / country search
 *  - list pages (count chips, photo search, bulk toggles, view toggle, inventory editor):
 *    catalog-lists.js
 *
 * No price maths happens here: every number comes from the server.
 */
import { http } from '../../core/http';
import { t } from '../../core/i18n';
import { notify } from '../../core/notify';
import { loadSortable, closeOverlay, confirmDialog } from '../core.js';
import { bindRemoteModals } from '../remote-modal.js';
import { notifyChanged } from '../ui/live.js';
import { htmlToText, initRichEditors, toggleRich } from '../ui/rich-editor.js';
import initProductActions from './product-actions/index.js';
import initCatalogLists from './catalog-lists.js';
import initPriceSheet from './price-sheet.js';

const debounce = (callback, wait = 300) => {
    let timer;

    return (...args) => {
        clearTimeout(timer);
        timer = setTimeout(() => callback(...args), wait);
    };
};

/*
 * Store flash sale form (VEN-041a): asks the server which picked products the typed
 * percent would sell at a loss for the store and lists them in [data-share-warning].
 * Advice only — it never blocks saving; the maths stays in Commerce\Pricing.
 */
const shareCheckTimers = new WeakMap();
const shareCheckRuns = new WeakMap();

async function checkFlashSaleShare(form) {
    const box = form.querySelector('[data-share-warning]');

    if (!box) {
        return;
    }

    const run = (shareCheckRuns.get(form) ?? 0) + 1;
    shareCheckRuns.set(form, run);

    const body = new FormData();
    body.append('discount_percentage', form.elements.discount_percentage?.value ?? '');
    form.querySelectorAll('select[name="products[]"] option:checked').forEach((option) => body.append('products[]', option.value));
    form.querySelectorAll('select[name="country_ids[]"] option:checked').forEach((option) => body.append('country_ids[]', option.value));

    let warnings = [];

    try {
        warnings = (await http.post(form.dataset.shareCheckUrl, body, { silent: true, toast: false }))?.data?.warnings ?? [];
    } catch {
        // A half-typed percent is not an error for the vendor: keep the last advice.
        return;
    }

    if (shareCheckRuns.get(form) !== run) {
        return;
    }

    const title = box.querySelector('[data-share-warning-title]');
    const list = box.querySelector('[data-share-warning-list]');

    title.textContent = warnings.length === 1 ? title.dataset.one : title.dataset.many.replace(':count', String(warnings.length));
    list.replaceChildren(...warnings.map((warning) => {
        const item = document.createElement('li');
        item.textContent = warning.text;

        return item;
    }));
    box.hidden = warnings.length === 0;
}

function scheduleFlashSaleShareCheck(target) {
    const form = target.closest?.('form[data-share-check-url]');

    if (!form || !target.matches('[name="discount_percentage"], [name="products[]"], [name="country_ids[]"]')) {
        return;
    }

    clearTimeout(shareCheckTimers.get(form));
    shareCheckTimers.set(form, setTimeout(() => checkFlashSaleShare(form), 350));
}

function reloadTables(root = document) {
    root.querySelectorAll('[data-datatable-card]').forEach((card) => card.dispatchEvent(new CustomEvent('datatable:reload', { detail: { keepPage: true } })));
}

function selectedIds(tableId) {
    const card = document.getElementById(tableId)?.closest('[data-datatable-card]');

    return card ? [...card.querySelectorAll('input[data-dt-select]:checked')].map((input) => input.value) : [];
}

/* ---------- Bulk markup (VEN-010a) ---------- */

async function pollRun(form, run) {
    const box = form.querySelector('[data-run-progress]');
    const update = (state) => {
        if (!box) {
            return;
        }

        box.hidden = false;
        box.querySelector('[data-run-label]').textContent = state.label;
        box.querySelector('[data-run-count]').textContent = `${state.processed} / ${state.total}`;
        box.querySelector('[data-run-bar]').style.width = `${state.percent}%`;
    };

    let state = run;
    update(state);

    while (!state.finished) {
        await new Promise((resolve) => setTimeout(resolve, 1000));

        try {
            state = (await http.get(state.url, { silent: true, toast: false }))?.data ?? state;
        } catch {
            break;
        }

        update(state);
    }

    if (state.status === 'completed') {
        notify.success(t('catalog.markup_applied'));
        const modal = form.closest('.ui-overlay');

        if (modal) {
            closeOverlay(modal, { force: true });
        }

        if (document.querySelector('[data-product-edit]')) {
            window.location.reload();
        } else {
            reloadTables();
        }
    }
}

async function applyPriceList(form) {
    const data = new FormData(form);

    if (form.dataset.bulkTarget) {
        const ids = selectedIds(form.dataset.bulkTarget);

        if (ids.length === 0) {
            notify.error(t('catalog.select_products'));
            return;
        }

        ids.forEach((id) => data.append('product_ids[]', id));
    }

    const submit = document.querySelector(`[form="${form.id}"][type="submit"]`);
    submit?.setAttribute('data-loading', '');

    try {
        const payload = await http.post(form.dataset.applyUrl, data, { form });
        await pollRun(form, payload.data);
    } catch {
        /* Field errors are rendered by the http client. */
    } finally {
        submit?.removeAttribute('data-loading');
    }
}

/* ---------- Product edit pricing tab (VEN-012a) ---------- */

const previewPricing = debounce(async (form) => {
    try {
        const data = new FormData(form);
        // The edit form spoofs PUT; the preview route is POST (a PUT there answered 405).
        data.delete('_method');
        const payload = await http.post(form.dataset.previewUrl, data, { silent: true, toast: false });
        const rows = payload?.data?.rows ?? [];

        form.querySelectorAll('[data-price-row]').forEach((row) => {
            const data = rows[Number(row.dataset.priceRow)];

            if (data) {
                row.querySelector('[data-cell="price"]').textContent = data.price;
                row.querySelector('[data-cell="profit"]').textContent = data.profit;
            }
        });

        const summary = payload?.data?.summary ?? {};
        ['average', 'markup', 'profit'].forEach((key) => {
            const cell = form.querySelector(`[data-summary="${key}"]`);

            if (cell) {
                cell.textContent = summary[key] ?? '—';
            }
        });
    } catch {
        /* Errors show on save. */
    }
}, 400);

/* ---------- Edit request modal (VEN-013a) ---------- */

function syncEditRequestForm(form) {
    const select = form.querySelector('[data-request-field-select]');
    const key = select?.value ?? '';
    const images = key === 'images';
    const value = form.querySelector('[data-request-value]');
    const host = form.querySelector('[data-request-rich]');
    const rich = key.startsWith('description:');
    const currentValues = JSON.parse(form.querySelector('[data-request-current-values]')?.textContent || '{}');

    form.querySelector('[data-request-images]').hidden = !images;
    form.querySelector('[data-request-value-wrap]').hidden = images;

    if (host.hidden === rich) {
        value.value = rich ? value.value : htmlToText(value.value);
        toggleRich(host, value, rich);
    }

    const diff = form.querySelector('[data-request-diff]');
    const text = (html) => (rich ? htmlToText(html) : html);

    if (diff) {
        diff.hidden = images;
        diff.querySelector('[data-request-current]').textContent = text(currentValues[key]) || '—';
        diff.querySelector('[data-request-preview]').textContent = text(value.value) || '—';
    }
}

/* ---------- Markets / countries pickers ---------- */

function filterCountries(container, term) {
    const query = term.trim().toLowerCase();
    let visible = 0;

    container.querySelectorAll('[data-market-option]').forEach((option) => {
        const match = query === '' || option.dataset.name.includes(query);
        option.hidden = !match;
        visible += match ? 1 : 0;
    });

    const none = container.querySelector('[data-markets-none]');

    if (none) {
        none.hidden = visible > 0;
    }
}

function syncMarketRows(form) {
    form.querySelectorAll('[data-market-country]').forEach((box) => {
        const row = form.querySelector(`[data-market-row="${box.value}"]`);

        if (row) {
            row.hidden = !box.checked;
            row.querySelectorAll('input').forEach((input) => (input.disabled = !box.checked));
        }
    });

    const all = form.querySelector('[data-markets-all]');
    const boxes = [...form.querySelectorAll('[data-market-country]')];

    if (all) {
        all.checked = boxes.length > 0 && boxes.every((box) => box.checked);
    }
}

/* ---------- New products review (VEN-011, decision #181): approve = import, reject, restore ---------- */

/* Sidebar "New products" count follows the decision (the server answers the new pending count). */
function syncPendingBadge(count) {
    if (!Number.isInteger(count)) {
        return;
    }

    document.querySelectorAll('[data-nav-badge="catalog-new"]').forEach((badge) => {
        badge.textContent = count > 99 ? '99+' : String(count);
        badge.hidden = count === 0;
    });
}

async function importProducts(url, payload) {
    try {
        const response = await http.post(url, payload);
        syncPendingBadge(response?.data?.pending);
        reloadTables();
        // Tab counts, the header line and "Add all" follow the list (live regions).
        notifyChanged();
        return true;
    } catch {
        return false;
    }
}

/* A decision button that asks first carries data-confirm-title / data-confirm-text. */
async function confirmedReview(button) {
    if (button.dataset.confirmTitle === undefined) {
        return true;
    }

    return confirmDialog({ title: button.dataset.confirmTitle, message: button.dataset.confirmText, tone: 'danger' });
}

/* ---------- Product sort (VEN-014) ---------- */

function initSort(root) {
    const list = root.querySelector('[data-sort-list]');
    const dirty = root.querySelector('[data-sort-dirty]');
    const save = document.querySelector('[data-sort-save]');

    if (!list) {
        return;
    }

    const renumber = () => {
        list.querySelectorAll('[data-sort-item]').forEach((item, index) => {
            item.querySelector('[data-sort-position]').textContent = String(index + 1);
        });
        if (dirty) {
            dirty.hidden = false;
        }
    };

    list.addEventListener('click', (event) => {
        const move = event.target.closest('[data-sort-move]');

        if (!move) {
            return;
        }

        const item = move.closest('[data-sort-item]');
        const sibling = move.dataset.sortMove === 'up' ? item.previousElementSibling : item.nextElementSibling;

        if (sibling) {
            move.dataset.sortMove === 'up' ? sibling.before(item) : sibling.after(item);
            renumber();
            move.focus();
        }
    });

    save?.addEventListener('click', async () => {
        save.setAttribute('data-loading', '');

        try {
            await http.post(root.dataset.sortUrl, { ids: [...list.querySelectorAll('[data-sort-item]')].map((item) => item.dataset.id) });
            if (dirty) {
                dirty.hidden = true;
            }
        } catch {
            /* Toast already shown (stale list → reload advised by the message). */
        } finally {
            save.removeAttribute('data-loading');
        }
    });

    if (root.dataset.readonly === undefined) {
        loadSortable().then((Sortable) => {
            Sortable.create(list, {
                handle: '[data-drag-handle]',
                draggable: '[data-sort-item]',
                animation: 150,
                ghostClass: 'opacity-40',
                onEnd: (event) => {
                    if (event.oldIndex !== event.newIndex) {
                        renumber();
                    }
                },
            });
        });
    }
}

/* ---------- Own product form (VEN-016c) ---------- */

function initOwnForm(form) {
    initRichEditors(form);
    const section = form.querySelector('[data-variants]');
    const list = section?.querySelector('[data-variant-list]');
    const template = section?.querySelector('[data-variant-template]');
    const stock = form.querySelector('[data-product-stock]');

    const sync = () => {
        const count = list.querySelectorAll('[data-variant-row]').length;
        section.querySelector('[data-variants-empty]').hidden = count > 0;

        if (stock) {
            stock.disabled = count > 0;
        }
    };

    section?.addEventListener('click', (event) => {
        if (event.target.closest('[data-variant-add]')) {
            const index = Number(section.dataset.nextIndex || 0);
            section.dataset.nextIndex = String(index + 1);
            list.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', String(index)));
            list.lastElementChild?.querySelector('input')?.focus();
            sync();
        }

        const remove = event.target.closest('[data-variant-remove]');

        if (remove) {
            remove.closest('[data-variant-row]').remove();
            sync();
        }
    });

    /* Variant image: preview a picked file, remove / replace (delegated, so cloned rows work). */
    form.addEventListener('change', (event) => {
        const input = event.target.closest('[data-variant-image-input]');
        const file = input?.files[0];

        if (!file) {
            return;
        }

        const box = input.closest('[data-variant-image]');
        const preview = box.querySelector('[data-variant-image-preview]');
        const previous = preview.querySelector('img').src;

        if (previous.startsWith('blob:')) {
            URL.revokeObjectURL(previous);
        }

        preview.querySelector('img').src = URL.createObjectURL(file);
        preview.hidden = false;
        box.querySelector('[data-variant-image-add]').hidden = true;
        box.querySelector('[data-variant-image-flag]').value = '0';
    });

    form.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-variant-image-remove]');

        if (!remove) {
            return;
        }

        const box = remove.closest('[data-variant-image]');
        box.querySelector('[data-variant-image-input]').value = '';
        box.querySelector('[data-variant-image-flag]').value = '1';
        box.querySelector('[data-variant-image-preview]').hidden = true;
        box.querySelector('[data-variant-image-add]').hidden = false;
    });

    const all = form.querySelector('[data-countries-all]');
    const syncCountries = () => {
        form.querySelectorAll('input[name="country_ids[]"]').forEach((box) => (box.disabled = all.checked));
    };

    all?.addEventListener('change', syncCountries);

    if (all) {
        syncCountries();
    }

    if (section) {
        sync();
    }
}

export default function initCatalog(page) {
    initProductActions();
    initCatalogLists(page);
    initPriceSheet();
    if (document.querySelector('[data-remote-body]')) {
        bindRemoteModals(page);
    }

    page.querySelectorAll('[data-product-sort]').forEach((root) => initSort(root));
    // Own product form (VEN-016c) and store category form (VEN-017b): countries picker.
    page.querySelectorAll('[data-own-product-form], [data-category-form]').forEach((form) => initOwnForm(form));

    document.addEventListener('submit', (event) => {
        const form = event.target;

        if (form instanceof HTMLFormElement && form.matches('[data-price-list-form]')) {
            event.preventDefault();
            applyPriceList(form);
        }
    });

    document.addEventListener('input', (event) => {
        const target = event.target;

        scheduleFlashSaleShareCheck(target);

        if (target.matches('[data-markup-input]')) {
            previewPricing(target.closest('[data-product-edit]'));
        }

        if (target.matches('[data-request-value]')) {
            syncEditRequestForm(target.closest('[data-edit-request-form]'));
        }

        if (target.matches('[data-markets-search]')) {
            filterCountries(target.closest('[data-markets], [data-country-picker]'), target.value);
        }
    });

    document.addEventListener('change', (event) => {
        const target = event.target;

        scheduleFlashSaleShareCheck(target);

        if (target.matches('[data-markup-input]')) {
            previewPricing(target.closest('[data-product-edit]'));
        }

        if (target.matches('[data-request-field-select]')) {
            syncEditRequestForm(target.closest('[data-edit-request-form]'));
        }

        if (target.matches('[data-market-country]')) {
            syncMarketRows(target.closest('[data-markets-form]'));
        }

        if (target.matches('[data-markets-all]')) {
            const form = target.closest('[data-markets-form]');
            form.querySelectorAll('[data-market-country]').forEach((box) => (box.checked = target.checked));
            syncMarketRows(form);
        }

        if (target.matches('[data-shipping-select]')) {
            target.closest('[data-shipping-details]').querySelectorAll('[data-shipping-country], [data-shipping-intro]').forEach((block) => {
                block.hidden = (block.dataset.shippingCountry ?? block.dataset.shippingIntro) !== target.value;
            });
        }
    });

    document.addEventListener('click', async (event) => {
        const remove = event.target.closest('[data-market-remove]');

        if (remove) {
            const form = remove.closest('[data-markets-form]');
            const box = form.querySelector(`[data-market-country][value="${remove.dataset.marketRemove}"]`);

            if (box) {
                box.checked = false;
                syncMarketRows(form);
            }

            return;
        }

        const one = event.target.closest('[data-import-one]');

        if (one) {
            one.setAttribute('data-loading', '');
            await importProducts(one.dataset.url, { ids: [one.dataset.id] });
            one.removeAttribute('data-loading');
            return;
        }

        const reviewOne = event.target.closest('[data-review-one]');

        if (reviewOne) {
            reviewOne.setAttribute('data-loading', '');
            await importProducts(reviewOne.dataset.url, { ids: [reviewOne.dataset.id] });
            reviewOne.removeAttribute('data-loading');
            return;
        }

        const bulk = event.target.closest('[data-bulk-review]');

        if (bulk) {
            const ids = selectedIds('new-products');

            if (ids.length > 0 && (await confirmedReview(bulk))) {
                await importProducts(bulk.dataset.url, { ids });
            }

            return;
        }

        const all = event.target.closest('[data-import-all]');

        if (all) {
            const ok = await confirmDialog({ title: all.dataset.confirmTitle, message: all.dataset.confirmText, tone: 'primary' });

            if (ok && (await importProducts(all.dataset.importAll, { all: 1 }))) {
                window.location.reload();
            }

            return;
        }

        const previewReview = event.target.closest('[data-preview-review]');

        if (previewReview) {
            const modal = previewReview.closest('.ui-overlay');
            const id = modal?.querySelector('[data-preview-for]')?.dataset.previewFor;

            if (id && (await importProducts(previewReview.dataset.url, { ids: [id] }))) {
                closeOverlay(modal, { force: true });
            }

            return;
        }

        const tab = event.target.closest('#product-edit-tabs [data-tab-key]');

        if (tab) {
            const input = document.querySelector('[data-active-tab]');

            if (input) {
                input.value = tab.dataset.tabKey;
            }
        }
    });

    /* Edit request modal body arrives after fetch: sync it once it is in the DOM. */
    new MutationObserver(() => {
        document.querySelectorAll('[data-edit-request-form]:not([data-synced])').forEach((form) => {
            form.dataset.synced = '';
            syncEditRequestForm(form);
        });
        document.querySelectorAll('[data-markets-form]:not([data-synced])').forEach((form) => {
            form.dataset.synced = '';
            syncMarketRows(form);
        });
    }).observe(document.body, { childList: true, subtree: true });
}
