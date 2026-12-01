/**
 * Vendor catalog list pages (B5 / B6: products 12:12968, own products 12:13819, inventory
 * 12:17880), loaded by catalog.js:
 *  - count chips [data-quick-filters] set the status / stock filter of their table;
 *  - search by photo [data-image-search] → POST photo → image_ids[] filter (ranked ids);
 *  - bulk show / hide / feature [data-bulk-toggle] on the selected cards;
 *  - export links [data-export-for] carry the table's current filters;
 *  - cards / table view toggle [data-view-toggle] (table drawn from the rows' `meta`);
 *  - inventory editor [data-inventory-form]: PATCH stock / min_stock / manage_stock and the
 *    card refreshes in place (stock box, low / out-of-stock chip).
 * Every number shown comes from the server.
 */
import { http } from '../../core/http';
import { notify } from '../../core/notify';
import { $ } from '../../core/select2-lib.js';
import { collectFilters } from '../ui/filters';

const STORAGE_KEY = 'vnd-catalog-view';

const escapeHtml = (value) => {
    const element = document.createElement('span');
    element.textContent = value ?? '';

    return element.innerHTML;
};

const cardOf = (target) => document.getElementById(target)?.closest('[data-datatable-card]');
const filterField = (target, name) => document.querySelector(`[data-filters="${CSS.escape(target)}"] [name="${name}"]`);
const reload = (target, keepPage = true) => cardOf(target)?.dispatchEvent(new CustomEvent('datatable:reload', { detail: { keepPage } }));

/* ---------- Count chips (quick filters) ---------- */

function syncQuickFilters(group) {
    const target = group.dataset.quickFilters;
    const status = filterField(target, 'status')?.value ?? '';
    const stock = filterField(target, 'stock')?.value ?? '';

    group.querySelectorAll('[data-quick-filter]').forEach((chip) => {
        const field = chip.dataset.field;
        const on = field ? (field === 'status' ? status : stock) === chip.dataset.value && (field === 'status' ? stock === '' : status === '') : status === '' && stock === '';
        chip.setAttribute('aria-pressed', String(on));
    });
}

function applyQuickFilter(chip) {
    const group = chip.closest('[data-quick-filters]');
    const target = group.dataset.quickFilters;
    const values = { status: '', stock: '' };

    if (chip.dataset.field) {
        values[chip.dataset.field] = chip.dataset.value;
    }

    let last = null;

    Object.entries(values).forEach(([name, value]) => {
        const select = filterField(target, name);

        if (!select) {
            return;
        }

        $(select).val(value).trigger('change.select2');
        last = select;
    });

    last?.dispatchEvent(new Event('change', { bubbles: true }));
    syncQuickFilters(group);
}

/* ---------- Search by photo ---------- */

function setImageIds(box, ids, label) {
    const select = box.querySelector('[data-image-search-ids]');
    select.innerHTML = ids.map((id) => `<option value="${escapeHtml(String(id))}" selected>${escapeHtml(String(id))}</option>`).join('');
    const active = box.querySelector('[data-image-search-active]');
    active.classList.toggle('hidden', ids.length === 0 && !label);
    active.classList.toggle('inline-flex', ids.length > 0 || Boolean(label));
    box.querySelector('[data-image-search-label]').textContent = label ?? '';
    select.dispatchEvent(new Event('change', { bubbles: true }));
}

async function imageSearch(input) {
    const box = input.closest('[data-image-search]');
    const file = input.files?.[0];

    if (!box || !file) {
        return;
    }

    const trigger = box.querySelector('[data-image-search-trigger]');
    const spinner = box.querySelector('[data-image-search-spinner]');
    const data = new FormData();
    data.append('image', file);
    trigger.setAttribute('aria-busy', 'true');
    spinner?.classList.remove('hidden');

    try {
        const payload = await http.post(box.dataset.url, data, { silent: true });
        const ids = payload?.data?.ids ?? [];

        if (ids.length === 0) {
            notify.info(payload.message);
            return;
        }

        notify.success(payload.message);
        setImageIds(box, ids, `${file.name} · ${payload.message}`);
    } catch (error) {
        notify.error(error?.payload?.message || error?.message || '');
    } finally {
        input.value = '';
        trigger.removeAttribute('aria-busy');
        spinner?.classList.add('hidden');
    }
}

/* ---------- Bulk show / hide / feature ---------- */

async function bulkToggle(button) {
    const card = button.closest('[data-datatable-card]');
    const ids = card ? [...card.querySelectorAll('input[data-dt-select]:checked')].map((box) => box.value) : [];

    if (ids.length === 0) {
        return;
    }

    button.setAttribute('data-loading', '');

    try {
        await Promise.all(ids.map((id) => http.patch(button.dataset.urlTemplate.replace('__ID__', encodeURIComponent(id)), { [button.dataset.field]: Number(button.dataset.value) }, { toast: false })));
        notify.success(button.dataset.doneLabel ?? '');
    } catch {
        // http shows the error toast
    } finally {
        button.removeAttribute('data-loading');
        card.dispatchEvent(new CustomEvent('datatable:reload', { detail: { keepPage: true } }));
    }
}

/* ---------- Export with the current filters ---------- */

function exportWithFilters(link) {
    const url = new URL(link.href, window.location.href);
    const filters = collectFilters(link.dataset.exportFor);
    [...url.searchParams.keys()].forEach((key) => url.searchParams.delete(key));
    Object.entries(filters).forEach(([name, value]) => {
        if (Array.isArray(value)) {
            value.forEach((item) => url.searchParams.append(`${name}[]`, item));
        } else {
            url.searchParams.set(name === 'search' ? 'q' : name, value);
        }
    });
    window.location.assign(url.toString());
}

/* ---------- Cards / table view ---------- */

function readView() {
    try {
        return window.localStorage.getItem(STORAGE_KEY) === 'table' ? 'table' : 'cards';
    } catch {
        return 'cards';
    }
}

function storeView(view) {
    try {
        window.localStorage.setItem(STORAGE_KEY, view);
    } catch {
        // per-viewer convenience only
    }
}

function renderMetaTable(toggle) {
    const target = toggle.dataset.viewToggle;
    const card = cardOf(target);
    const table = document.getElementById(target);

    if (!card || !table || !$.fn.dataTable?.isDataTable(table)) {
        return;
    }

    const labels = JSON.parse(toggle.dataset.labels || '{}');
    const rows = $(table).DataTable().rows().data().toArray().filter((row) => row?.meta);
    let host = card.querySelector('[data-meta-table]');

    if (!host) {
        host = document.createElement('div');
        host.dataset.metaTable = '';
        host.className = 'vnd-meta-table overflow-x-auto';
        (table.closest('.dt-container') ?? table).after(host);
    }

    const body = rows
        .map(({ meta }) => {
            const stock = meta.manage_stock === false || meta.stock === null ? escapeHtml(labels.untracked) : escapeHtml(Number(meta.stock).toLocaleString(document.documentElement.lang));
            const chips = [
                `<span class="vnd-status-pill" data-tone="${meta.is_active ? 'success' : 'neutral'}">${escapeHtml(meta.is_active ? labels.active : labels.hidden)}</span>`,
                meta.is_featured ? `<span class="vnd-status-pill" data-tone="brand">${escapeHtml(labels.featured)}</span>` : '',
                meta.low_stock ? `<span class="vnd-status-pill" data-tone="warning">${escapeHtml(labels.low)}</span>` : '',
            ].join('');
            const image = meta.image ? `<img src="${escapeHtml(meta.image)}" alt="" loading="lazy" class="size-12 shrink-0 rounded-lg bg-subtle object-contain">` : '<span class="size-12 shrink-0 rounded-lg bg-subtle"></span>';

            return `<tr>
                <td><div class="flex items-center gap-3">${image}<div class="grid min-w-[180px] max-w-[340px] whitespace-normal"><a href="${escapeHtml(meta.edit_url)}" class="line-clamp-2 font-medium text-ink hover:text-ink-brand">${escapeHtml(meta.name)}</a><span class="text-xs text-ink-muted" dir="ltr">${escapeHtml(meta.sku ?? '')}</span></div></div></td>
                <td class="font-semibold text-ink" dir="ltr">${escapeHtml(meta.price ?? meta.door_price ?? '—')}</td>
                <td dir="ltr">${stock}</td>
                <td><div class="flex flex-wrap gap-1">${chips}</div></td>
                <td dir="ltr">${escapeHtml(String(meta.sold ?? 0))}</td>
                <td class="text-end"><a href="${escapeHtml(meta.edit_url)}" class="font-medium text-ink-brand hover:underline">${escapeHtml(labels.edit)}</a></td>
            </tr>`;
        })
        .join('');

    card.toggleAttribute('data-view-empty', rows.length === 0);
    host.innerHTML = rows.length
        ? `<table class="w-full text-sm"><thead><tr><th>${escapeHtml(labels.product)}</th><th>${escapeHtml(labels.price)}</th><th>${escapeHtml(labels.stock)}</th><th>${escapeHtml(labels.status)}</th><th>${escapeHtml(labels.sold)}</th><th class="text-end">${escapeHtml(labels.actions)}</th></tr></thead><tbody>${body}</tbody></table>`
        : '';
}

function applyView(toggle, view) {
    const card = cardOf(toggle.dataset.viewToggle);

    if (!card) {
        return;
    }

    card.dataset.view = view;
    toggle.querySelectorAll('[data-view]').forEach((button) => button.setAttribute('aria-pressed', String(button.dataset.view === view)));

    if (view === 'table') {
        renderMetaTable(toggle);
    }
}

/* ---------- Inventory editor ---------- */

function refreshInventoryCard(form, data) {
    const card = form.closest('[data-inventory-card]');

    if (!card) {
        return;
    }

    const chip = card.querySelector('[data-stock-chip]');
    const out = data.manage_stock && Number(data.stock) <= 0;
    const showChip = out || Boolean(data.low_stock);

    if (chip) {
        chip.classList.toggle('hidden', !showChip);
        chip.textContent = out ? chip.dataset.out : chip.dataset.low;
    }

    const box = card.querySelector('.ui-product-price-light strong');

    if (box) {
        box.textContent = data.manage_stock ? Number(data.stock).toLocaleString(document.documentElement.lang) : '∞';
        box.classList.toggle('text-danger', out);
    }

    const stock = form.querySelector('input[name="stock"]');

    if (stock && data.stock !== null && data.stock !== undefined) {
        stock.value = String(data.stock);
    }
}

function setStockFieldsEnabled(form, enabled) {
    const fields = form.querySelector('[data-stock-fields]');
    fields?.classList.toggle('opacity-50', !enabled);
    fields?.querySelectorAll('input').forEach((input) => (input.disabled = !enabled));
    const save = form.querySelector('[data-stock-save]');

    if (save) {
        save.disabled = !enabled;
    }
}

async function saveInventory(form, payload) {
    const save = form.querySelector('[data-stock-save]');
    save?.setAttribute('data-loading', '');

    try {
        const response = await http.patch(form.action, payload, { form });
        refreshInventoryCard(form, response?.data ?? {});

        return true;
    } catch {
        return false;
    } finally {
        save?.removeAttribute('data-loading');
    }
}

function inventoryPayload(form) {
    const payload = {};

    form.querySelectorAll('[data-stock-fields] input').forEach((input) => {
        if (input.value === '' && input.name !== 'min_stock') {
            return;
        }

        const match = input.name.match(/^variants\[(\d+)]$/);

        if (match) {
            payload.variants ??= {};
            payload.variants[match[1]] = Number(input.value);
        } else {
            payload[input.name] = input.value === '' ? null : Number(input.value);
        }
    });

    return payload;
}

/* ---------- Boot ---------- */

export default function initCatalogLists(root = document) {
    root.querySelectorAll('[data-quick-filters]').forEach((group) => {
        syncQuickFilters(group);
        cardOf(group.dataset.quickFilters)?.addEventListener('datatable:drawn', () => syncQuickFilters(group));
    });

    root.querySelectorAll('[data-view-toggle]').forEach((toggle) => {
        applyView(toggle, readView());
        cardOf(toggle.dataset.viewToggle)?.addEventListener('datatable:drawn', () => {
            if (cardOf(toggle.dataset.viewToggle)?.dataset.view === 'table') {
                renderMetaTable(toggle);
            }
        });
    });

    root.addEventListener('click', (event) => {
        const chip = event.target.closest('[data-quick-filter]');

        if (chip) {
            applyQuickFilter(chip);
            return;
        }

        const view = event.target.closest('[data-view-toggle] [data-view]');

        if (view) {
            storeView(view.dataset.view);
            applyView(view.closest('[data-view-toggle]'), view.dataset.view);
            return;
        }

        const clear = event.target.closest('[data-image-search-clear]');

        if (clear) {
            setImageIds(clear.closest('[data-image-search]'), [], null);
            return;
        }

        const toggle = event.target.closest('[data-bulk-toggle]');

        if (toggle) {
            bulkToggle(toggle);
            return;
        }

        const exportLink = event.target.closest('a[data-export-for]');

        if (exportLink) {
            event.preventDefault();
            exportWithFilters(exportLink);
        }
    });

    root.addEventListener('change', async (event) => {
        const target = event.target;

        if (target.matches('[data-image-search-input]')) {
            imageSearch(target);
            return;
        }

        if (target.matches('[data-filter][name="status"], [data-filter][name="stock"]')) {
            document.querySelectorAll('[data-quick-filters]').forEach(syncQuickFilters);
        }

        if (target.matches('[data-inventory-form] [data-manage-stock]')) {
            const form = target.closest('[data-inventory-form]');
            const enabled = target.checked;
            setStockFieldsEnabled(form, enabled);

            if (!(await saveInventory(form, { manage_stock: enabled }))) {
                target.checked = !enabled;
                setStockFieldsEnabled(form, !enabled);
            }
        }
    });

    root.addEventListener('submit', (event) => {
        const form = event.target.closest('[data-inventory-form]');

        if (!form) {
            return;
        }

        event.preventDefault();
        saveInventory(form, inventoryPayload(form));
    });
}
