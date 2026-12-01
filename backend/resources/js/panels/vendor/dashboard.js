/**
 * Vendor dashboard widgets (VEN-009a / c / d / f, Figma 12:11267): add to store (VEN-011
 * import; "Add to store & create your Ad" then opens the AI Advertising Studio on the new
 * store product, read from the opportunities widget endpoint), "Add to trending"
 * (featured toggle), the "Add to flash sale" remote modal (VEN-041b), join a hidden
 * platform promotion, the new-product preview modal, Swiper rails (touch + mouse drag),
 * the performance period switch (loading / error / retry without a page reload), the
 * Build-your-brand option toggle and the live store preview (scaled frame, loading /
 * error states, country switcher).
 */
import { http } from '../../core/http';
import { t } from '../../core/i18n.js';
import { notify } from '../../core/notify';
import { closeOverlay } from '../core.js';
import { bindRemoteModals } from '../remote-modal.js';
import { initCharts } from '../ui/charts.js';
import { initRails } from './rails.js';

const PREVIEW_WIDTH = 1280;
const PREVIEW_TIMEOUT = 15000;

function markAdded(card, label) {
    if (!card) {
        return;
    }

    card.classList.add('is-added');
    card.querySelector('[data-added-ribbon]')?.removeAttribute('hidden');
    card.querySelectorAll('[data-dashboard-import], [data-import-one]').forEach((button) => {
        button.setAttribute('disabled', '');
        button.setAttribute('aria-disabled', 'true');
        const text = button.querySelector('[data-label]') ?? [...button.childNodes].reverse().find((node) => node.nodeType === Node.TEXT_NODE && node.textContent.trim() !== '');

        if (text && label) {
            text.textContent = label;
        }
    });
}

async function importOne(button, label) {
    if (button.hasAttribute('disabled')) {
        return;
    }

    button.setAttribute('data-loading', '');

    try {
        await http.post(button.dataset.url, { ids: [button.dataset.id] });
        markAdded(button.closest('[data-dashboard-card]'), label);

        if (button.hasAttribute('data-then-ad')) {
            await openStudioFor(button);
        }
    } catch {
        // http shows the error toast; the button stays usable for a retry.
    } finally {
        button.removeAttribute('data-loading');
    }
}

/*
 * Store product id of a just-imported central product: the opportunities widget JSON
 * (insight.store_product_id) or, for "New in products", the store products list searched
 * by name (data-store-lookup-url, rows carry meta.name).
 */
async function storeProductIdFor(button) {
    const widgetUrl = button.closest('[data-widget-url]')?.dataset.widgetUrl;

    if (widgetUrl) {
        const response = await http.get(widgetUrl);
        const rows = response?.data?.data ?? [];

        return (Array.isArray(rows) ? rows : []).find((item) => String(item.id) === String(button.dataset.id))?.insight?.store_product_id ?? null;
    }

    const lookupUrl = button.closest('[data-store-lookup-url]')?.dataset.storeLookupUrl;
    const name = button.dataset.productName ?? '';

    if (!lookupUrl || name === '') {
        return null;
    }

    const response = await http.get(lookupUrl, { draw: 1, start: 0, length: 10, q: name, sort: 'newest' }, { toast: false });
    const rows = Array.isArray(response?.data) ? response.data : [];

    return (rows.find((row) => row?.meta?.name === name) ?? rows[0])?.id ?? null;
}

/* After "Add to store & create your Ad": find the new store product id, then open the studio. */
async function openStudioFor(button) {
    const storeId = await storeProductIdFor(button);

    if (!storeId) {
        return;
    }

    const opener = document.createElement('button');
    opener.type = 'button';
    opener.hidden = true;
    opener.dataset.adStudioOpen = '';
    opener.dataset.productId = String(storeId);
    opener.dataset.productName = button.dataset.productName ?? '';
    opener.dataset.productImage = button.dataset.productImage ?? '';
    document.body.appendChild(opener);
    opener.click();
    opener.remove();
}

/* "Invite a merchant": the native share sheet, else copy the referral link. */
async function shareLink(button) {
    const url = button.dataset.link;

    if (navigator.share) {
        try {
            await navigator.share({ title: button.dataset.title, url });
        } catch {
            // dismissed
        }

        return;
    }

    try {
        await navigator.clipboard.writeText(url);
        notify.success(t('ui.copied'));
    } catch {
        notify.error(t('http.server_error'));
    }
}

async function toggleTrending(button) {
    if (button.hasAttribute('data-loading') || button.getAttribute('aria-pressed') === 'true') {
        return;
    }

    button.setAttribute('data-loading', '');

    try {
        await http.patch(button.dataset.url, { is_featured: 1 });
        button.setAttribute('aria-pressed', 'true');
        const label = button.querySelector('[data-label]');

        if (label && button.dataset.doneLabel) {
            label.textContent = button.dataset.doneLabel;
        }
    } catch {
        // toast already shown
    } finally {
        button.removeAttribute('data-loading');
    }
}

function addedLabel(element) {
    return element.closest('[data-added-label]')?.dataset.addedLabel ?? document.querySelector('[data-added-label]')?.dataset.addedLabel ?? '';
}

function bindActions(page) {
    page.addEventListener('click', async (event) => {
        const trending = event.target.closest('[data-trending]');

        if (trending) {
            await toggleTrending(trending);
            return;
        }

        const share = event.target.closest('[data-partner-share]');

        if (share) {
            await shareLink(share);
            return;
        }

        const option = event.target.closest('[data-brand-option]');

        if (option) {
            const card = option.closest('[data-brand-card]');
            card.querySelectorAll('[data-brand-option]').forEach((other) => {
                const on = other === option;
                other.setAttribute('aria-pressed', String(on));
                other.setAttribute('aria-checked', String(on));
            });
            const cta = card.querySelector('[data-brand-cta]');
            cta.href = `${cta.dataset.base}?audience=${encodeURIComponent(option.dataset.brandOption)}`;
            return;
        }

        const add = event.target.closest('[data-dashboard-import], [data-import-one]');

        if (add) {
            await importOne(add, addedLabel(add));
            return;
        }

        const join = event.target.closest('[data-dashboard-join]');

        if (join && !join.hasAttribute('disabled')) {
            join.setAttribute('data-loading', '');

            try {
                await http.post(join.dataset.url, { hidden: 0 });
                join.setAttribute('disabled', '');
                join.closest('[data-dashboard-offer]')?.classList.add('opacity-70');
                const text = [...join.childNodes].reverse().find((node) => node.nodeType === Node.TEXT_NODE && node.textContent.trim() !== '');

                if (text) {
                    text.textContent = ` ${join.dataset.joinedLabel}`;
                }
            } catch {
                // toast already shown
            } finally {
                join.removeAttribute('data-loading');
            }

            return;
        }

        const previewImport = event.target.closest('[data-preview-import]');

        if (previewImport) {
            const modal = previewImport.closest('.ui-overlay');
            const id = modal?.querySelector('[data-preview-for]')?.dataset.previewFor;

            if (!id) {
                return;
            }

            try {
                await http.post(previewImport.dataset.url, { ids: [id] });
                closeOverlay(modal, { force: true });
                const button = page.querySelector(`[data-import-one][data-id="${CSS.escape(id)}"]`);
                markAdded(button?.closest('[data-dashboard-card]'), addedLabel(button ?? previewImport));
            } catch {
                // toast already shown
            }
        }
    });
}

function bindPreview(page) {
    const widget = page.querySelector('[data-storefront-preview]');
    const viewport = widget?.querySelector('[data-preview-viewport]');
    const frame = widget?.querySelector('[data-preview-frame]');

    if (!viewport || !frame) {
        return;
    }

    const loading = viewport.querySelector('[data-preview-loading]');
    const error = viewport.querySelector('[data-preview-error]');
    let timer = null;

    const scale = () => viewport.style.setProperty('--vnd-preview-scale', String(Math.min(1, viewport.clientWidth / PREVIEW_WIDTH)));
    scale();
    new ResizeObserver(scale).observe(viewport);

    const waiting = () => {
        loading.hidden = false;
        error.hidden = true;
        clearTimeout(timer);
        timer = setTimeout(() => {
            loading.hidden = true;
            error.hidden = false;
        }, PREVIEW_TIMEOUT);
    };

    frame.addEventListener('load', () => {
        clearTimeout(timer);
        loading.hidden = true;
        error.hidden = true;
    });
    frame.addEventListener('error', () => {
        clearTimeout(timer);
        loading.hidden = true;
        error.hidden = false;
    });
    waiting();

    let urls = {};

    try {
        urls = JSON.parse(widget.querySelector('[data-preview-urls]')?.textContent ?? '{}');
    } catch {
        urls = {};
    }

    widget.querySelector('[data-preview-country]')?.addEventListener('change', (event) => {
        const url = urls[event.target.value];

        if (url) {
            waiting();
            frame.src = url;
        }
    });
}

/* Period switch of "Your store's performance": swap the figures in place (skeleton → data | error + retry). */
function bindPerformance(page) {
    const section = page.querySelector('[data-performance]');

    if (!section) {
        return;
    }

    const body = section.querySelector('[data-performance-body]');
    const error = section.querySelector('[data-performance-error]');
    let pending = null;

    const load = async (href, period) => {
        pending?.abort();
        pending = new AbortController();
        section.setAttribute('aria-busy', 'true');
        error.hidden = true;

        try {
            const response = await fetch(href, { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', signal: pending.signal });

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            const html = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = html.querySelector('[data-performance]');

            if (!next) {
                throw new Error('missing');
            }

            next.querySelectorAll('[data-reveal]').forEach((element) => element.classList.add('is-revealed'));
            body.replaceChildren(...next.querySelector('[data-performance-body]').childNodes);
            section.querySelector('#performance-title + p')?.replaceWith(next.querySelector('#performance-title + p'));
            const label = next.querySelector('[data-period-trigger] span');
            section.querySelector('[data-period-trigger] span').textContent = label?.textContent ?? '';
            section.querySelectorAll('[data-period-link]').forEach((link) => link.setAttribute('aria-current', String(link.dataset.period === period)));
            initCharts(body);
            history.replaceState(history.state, '', href.split('#')[0]);
        } catch (exception) {
            if (exception?.name === 'AbortError') {
                return;
            }

            error.hidden = false;
            error.dataset.href = href;
            error.dataset.period = period;
        } finally {
            section.setAttribute('aria-busy', 'false');
        }
    };

    section.addEventListener('click', (event) => {
        const link = event.target.closest('[data-period-link]');

        if (link && !event.metaKey && !event.ctrlKey && !event.shiftKey) {
            event.preventDefault();
            load(link.href, link.dataset.period);

            return;
        }

        if (event.target.closest('[data-performance-retry]') && error.dataset.href) {
            load(error.dataset.href, error.dataset.period);
        }
    });
}

export default function initDashboard(page) {
    bindRemoteModals(page);
    bindActions(page);
    initRails(page);
    bindPerformance(page);
    bindPreview(page);
}
