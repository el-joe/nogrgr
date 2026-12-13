/**
 * Souqify inner-page behaviour (listing, product, cart, checkout, account). Everything
 * else (cart API, fragments, reviews, variants, sheets, rails, gallery, swipe-remove)
 * comes from the shared catalog / commerce / core modules through their data-* hooks.
 *  - listing: the desktop filter sidebar applies on change ([data-sq-autosubmit]); the rest
 *    of the listing behaviour is in souqify/pages/listing.js;
 *  - cart lines: − / + steppers ([data-sq-step]) drive the shared quantity input;
 *  - product: the − n + stepper drives the [data-qty] input read by the cart script; the
 *    "Add to cart – total" label shows the selected variant's unit price × quantity; product share opens the
 *    share modal (core/share.js, #211); listing / checkout bar share (Web Share API,
 *    clipboard fallback); delivery chart columns get their height ([data-height]);
 *  - server fragments: data-* → CSS vars again after every swap (meters, bars);
 *  - order details: the "Tracking" tab opens the Souqify tracking page;
 *  - listing: filter changes / pagination mark the grid busy (skeleton fade);
 *  - mini cart drawer (souqify/pages/mini-cart.js).
 */
import { applyDataVars } from '../catalog/ui';
import { notify } from '../../core/notify';
import { initSouqifyListing } from './pages/listing';
import { initSouqifyMiniCart } from './pages/mini-cart';
import { initSouqifyProduct } from './pages/product';

function bindAutosubmit(root) {
    root.querySelectorAll('form[data-sq-autosubmit]:not([data-ready])').forEach((form) => {
        form.dataset.ready = '';
        let timer = null;

        form.addEventListener('change', (event) => {
            if (event.target.matches('[data-sqp-search]')) {
                return;
            }

            clearTimeout(timer);
            timer = setTimeout(() => {
                form.setAttribute('aria-busy', 'true');
                document.getElementById('sq-listing-grid')?.setAttribute('aria-busy', 'true');
                form.requestSubmit();
            }, 250);
        });
    });
}

function bindSteppers() {
    if (document.__sqSteppers) {
        return;
    }

    document.__sqSteppers = true;

    /* Cart lines: − / + set the shared [data-cart-qty] input and fire its change. */
    document.addEventListener('click', (event) => {
        const step = event.target.closest('[data-sq-step]');

        if (step) {
            const input = step.closest('[data-sq-stepper]')?.querySelector('[data-cart-qty]');

            if (!input) {
                return;
            }

            const next = Math.min(Number(input.max) || 99, Math.max(1, Number(input.value) + Number(step.dataset.sqStep)));

            if (next !== Number(input.value)) {
                input.value = String(next);
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }

            return;
        }

        /* Product page: − / + set the [data-qty] input the cart script reads. */
        const mirror = event.target.closest('[data-sq-qty-mirror] [data-step]');

        if (mirror) {
            const box = mirror.closest('[data-sq-qty-mirror]');
            const input = box.querySelector('input');
            const max = Number(box.dataset.max) || 10;
            const next = Math.min(max, Math.max(1, Number(input.value) + Number(mirror.dataset.step)));
            input.value = String(next);
            box.querySelector('[data-step="-1"]').disabled = next <= 1;
            box.querySelector('[data-step="1"]').disabled = next >= max;
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }
    });
}

function bindShare() {
    if (document.__sqShare) {
        return;
    }

    document.__sqShare = true;
    document.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-sq-share]');

        if (!button) {
            return;
        }

        const url = button.dataset.shareUrl || window.location.href;

        if (navigator.share) {
            try {
                await navigator.share({ title: button.dataset.shareTitle, url });
            } catch {
                /* dismissed */
            }

            return;
        }

        try {
            await navigator.clipboard.writeText(url);
            notify.success(button.dataset.shareDone);
        } catch {
            window.prompt(button.getAttribute('aria-label') ?? '', url);
        }
    });
}

/**
 * The add-to-cart label shows the line total: unit price × quantity of the selected variant
 * (flash price included), pre-formatted per qty by the server (#sf-product line_totals) so
 * the display currency formatting stays the server's. The stepper max follows the variant stock.
 */
function bindPriceMirror(root) {
    const page = root.querySelector('[data-product-page]');
    const mirror = page?.querySelector('[data-sq-price-mirror]');
    const price = page?.querySelector('[data-price]');
    const button = page?.querySelector('[data-add-to-cart]');
    const box = page?.querySelector('[data-sq-qty-mirror]');
    const input = box?.querySelector('input');

    if (!mirror || !price || mirror.__sq) {
        return;
    }

    mirror.__sq = true;
    let data = {};

    try {
        data = JSON.parse(document.getElementById('sf-product')?.textContent || '{}');
    } catch {
        /* no island: plain unit price */
    }

    const totals = data.line_totals ?? {};
    const sync = () => {
        const id = button?.dataset.variantId || '';
        const variant = (data.variants ?? []).find((item) => String(item.id) === id);

        if (box && input) {
            box.dataset.cap ??= box.dataset.max;
            const max = Math.max(1, Math.min(10, variant ? (variant.stock ?? 10) : Number(box.dataset.cap) || 10));
            const qty = Math.min(max, Math.max(1, Math.round(Number(input.value)) || 1));
            box.dataset.max = String(max);
            input.max = String(max);
            input.value = String(qty);
            box.querySelector('[data-step="-1"]').disabled = qty <= 1;
            box.querySelector('[data-step="1"]').disabled = qty >= max;
        }

        const qty = Number(input?.value) || 1;
        const line = (totals[id] ?? totals[0])?.[qty - 1];
        mirror.textContent = ` – ${line ?? price.textContent.trim()}`;
        mirror.hidden = Boolean(button?.disabled);
    };
    new MutationObserver(sync).observe(price, { childList: true, characterData: true, subtree: true });

    if (button) {
        new MutationObserver(sync).observe(button, { attributes: true, attributeFilter: ['disabled', 'data-variant-id'] });
    }

    input?.addEventListener('change', sync);
    input?.addEventListener('input', sync);
    sync();
}

function applyHeights(root) {
    root.querySelectorAll('[data-height]').forEach((bar) => bar.style.setProperty('--h', `${Number(bar.dataset.height) || 0}%`));
}

/** Fragments swapped in by the cart / checkout scripts → re-apply data-* CSS variables. */
function watchFragments(root) {
    root.querySelectorAll('[data-cart-region], [data-cart-summary-region], [data-checkout-summary-region]').forEach((region) => {
        if (region.__sqWatch) {
            return;
        }

        region.__sqWatch = true;
        new MutationObserver(() => {
            applyDataVars(region);
            applyHeights(region);
        }).observe(region, { childList: true });
    });
}

/** Order details: "Tracking" navigates to the Souqify tracking page instead of switching in place. */
function bindOrderTabs() {
    if (document.__sqOrderTabs) {
        return;
    }

    document.__sqOrderTabs = true;
    document.addEventListener('click', (event) => {
        const tab = event.target.closest('[data-order-tab="tracking"]');

        if (tab && !event.metaKey && !event.ctrlKey) {
            event.stopPropagation();
        }
    }, true);
}

export function initSouqifyPages(root = document) {
    bindAutosubmit(root);
    initSouqifyListing(root);
    initSouqifyProduct(root);
    bindSteppers();
    bindShare();
    watchFragments(root);
    bindOrderTabs();
    bindPriceMirror(root);
    applyHeights(root);
    initSouqifyMiniCart();
}
