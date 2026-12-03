/**
 * Vendor price list modal (VEN-010a, decision #206), body: _price-list.blade.php.
 *
 *  - editing a profit type / value marks the row changed and, 250 ms later, asks the pricing
 *    preview route (POST, sheet=1) for the whole sheet with the unsaved rows applied; the
 *    rows of the edited table (every table for a product row, which the variants inherit)
 *    show a loading state until the answer. Unchanged rows also take the rule the server
 *    resolved (e.g. a country row following an edited default row).
 *  - "Apply to all variants" copies a variant row's profit to that country in every variant.
 *  - Save sends only the changed rows (PUT); 422 messages land under the inputs.
 *
 * No price maths happens here: every number comes from Commerce\Pricing on the server.
 */
import { http } from '../../core/http';
import { showErrors, clearErrors } from '../../core/form-errors';
import { closeOverlay } from '../core.js';

const PREVIEW_DELAY = 250;
const sheets = new WeakMap();

function sheet(form) {
    if (!sheets.has(form)) {
        sheets.set(form, { timer: null, run: 0, pending: new Set() });
    }

    return sheets.get(form);
}

const rowsOf = (form, section = null) =>
    [...form.querySelectorAll(section === null ? '[data-price-row]' : `[data-price-row][data-section="${CSS.escape(section)}"]`)];

function rowRule(row) {
    return {
        profit_type: row.querySelector('[data-profit-type]')?.value ?? 'percentage',
        profit_value: row.querySelector('[data-profit-value]')?.value ?? '',
    };
}

/** {variantKey: {countryKey: rule}} of the changed rows only. */
function changedRows(form) {
    const pricing = {};

    form.querySelectorAll('[data-price-row][data-dirty]').forEach((row) => {
        pricing[row.dataset.section] ??= {};
        pricing[row.dataset.section][row.dataset.key] = rowRule(row);
    });

    return pricing;
}

function markDirty(form, row) {
    row.dataset.dirty = '';
    form.dataset.dirty = '';
}

function setRule(row, rule) {
    const type = row.querySelector('[data-profit-type]');
    const value = row.querySelector('[data-profit-value]');

    if (type && document.activeElement !== type && type.value !== rule.profit_type) {
        type.value = rule.profit_type;
    }

    const formatted = String(Number(rule.profit_value));

    if (value && document.activeElement !== value && value.value !== formatted) {
        value.value = formatted;
    }
}

function setCell(row, name, text) {
    const cell = row.querySelector(`[data-cell="${name}"]`);

    if (cell && cell.textContent !== text) {
        cell.textContent = text;
        cell.classList.remove('is-updated');
        // Restart the short highlight so a changed figure is noticed.
        void cell.offsetWidth;
        cell.classList.add('is-updated');
    }
}

function apply(form, sections) {
    sections.forEach((section) => {
        section.rows.forEach((data) => {
            const row = form.querySelector(`[data-price-row][data-section="${CSS.escape(section.key)}"][data-key="${CSS.escape(String(data.key))}"]`);

            if (!row) {
                return;
            }

            setCell(row, 'cost', data.cost);
            setCell(row, 'sale', data.sale);
            setCell(row, 'shipping', data.shipping);
            setCell(row, 'customer', data.customer);

            if (!row.hasAttribute('data-dirty')) {
                setRule(row, data);
            }
        });
    });
}

function setLoading(rows, loading) {
    rows.forEach((row) => {
        row.toggleAttribute('data-loading', loading);
        row.setAttribute('aria-busy', loading ? 'true' : 'false');
    });
}

async function preview(form) {
    const state = sheet(form);
    const run = ++state.run;
    const affected = [...state.pending];
    state.pending.clear();

    try {
        const payload = await http.post(form.dataset.previewUrl, { sheet: 1, pricing: changedRows(form) }, { silent: true, toast: false });

        if (state.run !== run) {
            return;
        }

        clearErrors(form);
        apply(form, payload?.data?.sections ?? []);
    } catch (error) {
        if (state.run === run && error?.status === 422) {
            showErrors(form, error.errors);
        }
    } finally {
        if (state.run === run) {
            setLoading(rowsOf(form), false);
        } else {
            setLoading(affected, false);
        }
    }
}

function schedule(form, rows) {
    const state = sheet(form);
    rows.forEach((row) => state.pending.add(row));
    setLoading(rows, true);
    clearTimeout(state.timer);
    state.timer = setTimeout(() => preview(form), PREVIEW_DELAY);
}

/** Rows a change re-prices: a product row is inherited by every variant, a variant row only by its table. */
function affectedBy(form, row) {
    return row.dataset.section === 'product' ? rowsOf(form) : rowsOf(form, row.dataset.section);
}

function onEdit(event) {
    const target = event.target;

    if (!(target instanceof Element) || !target.matches('[data-profit-type], [data-profit-value]')) {
        return;
    }

    const form = target.closest('[data-price-sheet]');
    const row = target.closest('[data-price-row]');

    if (!form || !row || form.hasAttribute('data-readonly')) {
        return;
    }

    markDirty(form, row);
    schedule(form, affectedBy(form, row));
}

function applyToAllVariants(button) {
    const form = button.closest('[data-price-sheet]');
    const source = button.closest('[data-price-row]');

    if (!form || !source) {
        return;
    }

    const rule = rowRule(source);
    const targets = [...form.querySelectorAll(`[data-price-row][data-key="${CSS.escape(source.dataset.key)}"]`)].filter((row) => row.dataset.section !== 'product');

    targets.forEach((row) => {
        row.querySelector('[data-profit-type]').value = rule.profit_type;
        row.querySelector('[data-profit-value]').value = rule.profit_value;
        markDirty(form, row);
    });

    schedule(form, rowsOf(form).filter((row) => row.dataset.section !== 'product'));
}

async function save(form) {
    if (form.hasAttribute('data-readonly')) {
        return;
    }

    const modal = form.closest('.ui-overlay');
    const pricing = changedRows(form);

    if (Object.keys(pricing).length === 0) {
        if (modal) {
            closeOverlay(modal, { force: true });
        }

        return;
    }

    const submit = document.querySelector(`[form="${CSS.escape(form.id)}"][type="submit"]`);
    submit?.setAttribute('data-loading', '');
    clearTimeout(sheet(form).timer);

    try {
        await http.put(form.dataset.saveUrl, { pricing }, { form });
        delete form.dataset.dirty;

        if (modal) {
            closeOverlay(modal, { force: true });
        }

        if (document.querySelector('[data-product-edit]')) {
            window.location.reload();
        } else {
            document.querySelectorAll('[data-datatable-card]').forEach((card) => card.dispatchEvent(new CustomEvent('datatable:reload', { detail: { keepPage: true } })));
        }
    } catch {
        /* 422 messages are rendered under the inputs by the http client. */
    } finally {
        submit?.removeAttribute('data-loading');
    }
}

export default function initPriceSheet() {
    if (document.documentElement.dataset.priceSheetBound) {
        return;
    }

    document.documentElement.dataset.priceSheetBound = '1';
    document.addEventListener('input', onEdit);
    document.addEventListener('change', onEdit);
    document.addEventListener('click', (event) => {
        const button = event.target instanceof Element ? event.target.closest('[data-apply-all-variants]') : null;

        if (button) {
            event.preventDefault();
            applyToAllVariants(button);
        }
    });
    document.addEventListener('submit', (event) => {
        const form = event.target;

        if (form instanceof HTMLFormElement && form.matches('[data-price-sheet]')) {
            event.preventDefault();
            save(form);
        }
    });
}
