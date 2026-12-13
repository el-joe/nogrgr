/**
 * Vendor › Requests (page key "vendor-requests"): request lists, new request forms and the
 * detail page with the shared live conversation (../request-thread.js).
 *  - List queues (./queue.js): live "N requests found.", "download report" with the active
 *    filters, KPI swipe row with mouse drag.
 *  - confirm:done inside [data-reload-on-change] (cancel request) → reload the page.
 *  - [data-gateway-pick] radio cards submit their payment form's gateway field.
 *  - form[data-pay-portions] (deposit / full amount radios): the Pay button shows the chosen amount.
 *  - [data-remote-modal] "New request" opens the request form modal (QA-FINAL-005).
 *  - [data-product-picker] "Link to Existing Product" search list (Figma 12:16108).
 *  - [data-market-picker] Target Markets chips + search + flag check list (Figma 12:14977);
 *    delegated, because the product / brand form arrives in a remote modal.
 */
import { bindThread } from '../request-thread.js';
import { bindRemoteModals } from '../remote-modal.js';
import { http } from '../../core/http';
import { initQueue } from './queue.js';

const PICKER_DEBOUNCE = 250;

function bindProductPicker(picker) {
    const url = picker.dataset.url;
    const value = picker.querySelector('[data-picker-value]');
    const search = picker.querySelector('[data-picker-search]');
    const box = picker.querySelector('[data-picker-box]');
    const list = picker.querySelector('[data-picker-list]');
    const empty = picker.querySelector('[data-picker-empty]');
    const error = picker.querySelector('[data-picker-error]');
    const skeleton = picker.querySelector('[data-picker-skeleton]');
    const status = picker.querySelector('[data-picker-status]');
    let term = '';
    let page = 1;
    let more = false;
    let loading = false;
    let request = 0;
    let timer = null;

    const setState = (state) => {
        box.dataset.state = state;
        skeleton.hidden = state !== 'loading';
        empty.hidden = state !== 'empty';
        error.hidden = state !== 'error';
        list.hidden = state !== 'ready';
    };

    const optionFor = (item) => {
        const option = document.createElement('li');
        option.role = 'option';
        option.id = `${list.id}-${item.id}`;
        option.dataset.id = String(item.id);
        option.tabIndex = -1;
        option.className = 'vnd-req-picker-option';
        option.textContent = item.text;
        option.setAttribute('aria-selected', String(String(item.id) === value.value));

        return option;
    };

    const load = async (reset) => {
        if (reset) {
            page = 1;
            setState('loading');
        }

        const ticket = ++request;
        loading = true;

        try {
            const data = await http.get(url, { q: term, page: String(page) }, { silent: true });

            if (ticket !== request) {
                return;
            }

            if (reset) {
                list.replaceChildren();
            }

            (data.results || []).forEach((item) => list.appendChild(optionFor(item)));
            more = Boolean(data.pagination?.more);
            setState(list.children.length ? 'ready' : 'empty');
        } catch {
            if (ticket === request) {
                setState('error');
            }
        } finally {
            if (ticket === request) {
                loading = false;
            }
        }
    };

    const pick = (option) => {
        const same = option.dataset.id === value.value;
        value.value = same ? '' : option.dataset.id;
        list.querySelectorAll('[role="option"]').forEach((item) => item.setAttribute('aria-selected', String(!same && item === option)));
        search.setAttribute('aria-activedescendant', same ? '' : option.id);
        status.textContent = same ? status.dataset.clearedText : status.dataset.selectedText.replace(':product', option.textContent);
        value.dispatchEvent(new Event('change', { bubbles: true }));
        picker.querySelector('[data-error-for="product_id"]')?.setAttribute('hidden', '');
    };

    search.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            term = search.value.trim();
            load(true);
        }, PICKER_DEBOUNCE);
    });

    search.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            list.querySelector('[role="option"]')?.focus();
        }
    });

    search.addEventListener('search', () => {
        if (search.value === '' && term !== '') {
            term = '';
            load(true);
        }
    });

    list.addEventListener('click', (event) => {
        const option = event.target.closest('[role="option"]');

        if (option) {
            pick(option);
        }
    });

    list.addEventListener('keydown', (event) => {
        const option = event.target.closest('[role="option"]');

        if (!option) {
            return;
        }

        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            pick(option);
        } else if (event.key === 'ArrowDown') {
            event.preventDefault();
            option.nextElementSibling?.focus();
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            (option.previousElementSibling || search).focus();
        }
    });

    list.addEventListener(
        'scroll',
        () => {
            if (more && !loading && list.scrollTop + list.clientHeight >= list.scrollHeight - 24) {
                page += 1;
                load(false);
            }
        },
        { passive: true },
    );

    picker.querySelector('[data-picker-retry]')?.addEventListener('click', () => load(true));

    /* After a successful submit the form resets: clear the pick too. */
    picker.closest('form')?.addEventListener('reset', () => {
        value.value = '';
        list.querySelectorAll('[role="option"]').forEach((item) => item.setAttribute('aria-selected', 'false'));
    });

    load(true);
}

function renderMarketChips(picker) {
    const chips = picker.querySelector('[data-market-chips]');
    chips.replaceChildren(
        ...[...picker.querySelectorAll('[data-market-check]:checked')].map((check) => {
            const chip = document.createElement('span');
            chip.className = 'vnd-req-chip';
            chip.textContent = check.dataset.label;
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.dataset.marketRemove = check.value;
            remove.setAttribute('aria-label', chips.dataset.removeLabel.replace(':name', check.dataset.label));
            remove.textContent = '×';
            chip.appendChild(remove);

            return chip;
        }),
    );
}

function filterMarkets(picker, term) {
    const query = term.trim().toLowerCase();
    let shown = 0;

    picker.querySelectorAll('[data-market-option]').forEach((option) => {
        const match = query === '' || option.dataset.name.includes(query);
        option.hidden = !match;
        shown += match ? 1 : 0;
    });

    picker.querySelector('[data-market-empty]').hidden = shown > 0;
}

let marketsBound = false;

function bindMarketPickers() {
    if (marketsBound) {
        return;
    }

    marketsBound = true;
    document.addEventListener('change', (event) => {
        const picker = event.target.closest?.('[data-market-picker]');

        if (picker && event.target.matches('[data-market-check]')) {
            renderMarketChips(picker);
            picker.querySelector('[data-error-for="country_ids"]')?.setAttribute('hidden', '');
        }
    });
    document.addEventListener('input', (event) => {
        const picker = event.target.closest?.('[data-market-picker]');

        if (picker && event.target.matches('[data-market-search]')) {
            filterMarkets(picker, event.target.value);
        }
    });
    document.addEventListener('click', (event) => {
        const remove = event.target.closest?.('[data-market-remove]');
        const picker = remove?.closest('[data-market-picker]');

        if (picker) {
            const check = picker.querySelector(`[data-market-check][value="${CSS.escape(remove.dataset.marketRemove)}"]`);

            if (check) {
                check.checked = false;
                check.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }
    });
    document.addEventListener('reset', (event) => {
        const picker = event.target.querySelector?.('[data-market-picker]');

        if (picker) {
            requestAnimationFrame(() => renderMarketChips(picker));
        }
    });
}

/* "1 request found." — queue.js writes the plural line; swap in the singular one for one row. */
function bindSingularCount(root) {
    const page = root.querySelector('[data-count-one]');

    page?.querySelectorAll('[data-queue-count]').forEach((line) => {
        if (page.dataset.total === '1') {
            line.textContent = page.dataset.countOne;
        }

        document.getElementById(line.dataset.queueCount)?.closest('[data-datatable-card]')?.addEventListener('datatable:drawn', (event) => {
            if (event.detail?.recordsDisplay === 1) {
                line.textContent = page.dataset.countOne;
            }
        });
    });
}

/* Payment request with a deposit: "Pay $50.00" / "Pay $100.00" follows the chosen portion. */
function bindPayPortions(form) {
    const labels = JSON.parse(form.dataset.payPortions || '{}');
    const label = form.querySelector('[data-pay-label]');

    form.addEventListener('change', (event) => {
        if (event.target?.name === 'portion' && label && labels[event.target.value]) {
            label.textContent = labels[event.target.value];
        }
    });
}

export default function initVendorRequests(root = document) {
    bindMarketPickers();
    bindRemoteModals(root);
    initQueue(root);
    bindSingularCount(root);
    root.querySelectorAll('[data-thread]').forEach(bindThread);
    root.querySelectorAll('[data-product-picker]').forEach(bindProductPicker);
    root.querySelectorAll('form[data-pay-portions]').forEach(bindPayPortions);

    document.addEventListener('confirm:done', (event) => {
        if (event.target.closest?.('[data-reload-on-change]')) {
            window.location.reload();
        }
    });
}
