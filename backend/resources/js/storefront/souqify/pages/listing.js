/**
 * Souqify product listing (Figma 1:75532 / m 1:76311), same behaviour as the Elora listing:
 *  - long filter groups: "Show more" / "Show less" and a search box that also finds the
 *    hidden values; "In stock" / "Out of stock" exclude each other;
 *  - price range slider: the two thumbs never cross, labels and the filled track follow;
 *  - untouched price bounds and empty fields never reach the URL;
 *  - phone sheet: "Show n results" counts the selection before it is applied;
 *  - phone cart bar: "n items in cart – total" and the quantity of the next "add to cart";
 *  - the grid dims while a filter / pill navigation is on its way; option picker.
 * Load on scroll comes from catalog/auto-more.js ([data-load-more][data-auto]).
 */
import { http } from '../../../core/http';
import { context } from '../../catalog/context';
import { money } from '../../commerce/api';
import { initVariantPicker } from '../../catalog/variant-picker';

const STEP = 20;

function bindGroups(form) {
    form.querySelectorAll('.sqp-group').forEach((group) => {
        const body = group.querySelector('.sqp-group-body');
        const more = group.querySelector('[data-sqp-more]');
        const less = group.querySelector('[data-sqp-less]');
        const input = group.querySelector('[data-sqp-search]');
        const none = group.querySelector('[data-sqp-none]');

        more?.addEventListener('click', () => {
            const hidden = [...body.querySelectorAll('.sqp-check[data-more]')];
            hidden.slice(0, STEP).forEach((row) => {
                row.removeAttribute('data-more');
                row.setAttribute('data-revealed', '');
            });
            more.hidden = hidden.length <= STEP;
            less.hidden = false;
        });
        less?.addEventListener('click', () => {
            body.querySelectorAll('.sqp-check[data-revealed]').forEach((row) => {
                row.removeAttribute('data-revealed');

                if (!row.querySelector('input:checked')) {
                    row.setAttribute('data-more', '');
                }
            });
            more.hidden = false;
            less.hidden = true;
            more.focus({ preventScroll: true });
            group.scrollIntoView({ block: 'nearest' });
        });
        input?.addEventListener('input', () => {
            const term = input.value.trim().toLocaleLowerCase();
            let shown = 0;
            body.toggleAttribute('data-searching', term !== '');
            body.querySelectorAll('[data-sqp-value]').forEach((row) => {
                const match = !term || row.dataset.sqpValue.includes(term);
                row.hidden = !match;
                shown += match ? 1 : 0;
            });

            if (none) {
                none.hidden = shown > 0;
            }
        });
        input?.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
            }
        });
    });
}

function bindPrice(box) {
    const from = box.querySelector('input[name="min"]');
    const to = box.querySelector('input[name="max"]');
    const locale = `${document.documentElement.lang || 'en'}-u-nu-latn`;
    let format;

    try {
        format = new Intl.NumberFormat(locale, { style: 'currency', currency: box.dataset.currency, maximumFractionDigits: 0 });
    } catch {
        format = { format: (value) => `${value} ${box.dataset.currency}` };
    }

    const paint = () => {
        const low = Number(from.min);
        const span = Number(from.max) - low || 1;
        box.querySelector('.sqp-range').style.setProperty('--from', `${((Number(from.value) - low) / span) * 100}%`);
        box.querySelector('.sqp-range').style.setProperty('--to', `${((Number(to.value) - low) / span) * 100}%`);
    };

    [from, to].forEach((input) => input.addEventListener('input', () => {
        if (Number(from.value) > Number(to.value)) {
            (input === from ? from : to).value = (input === from ? to : from).value;
        }

        box.querySelector('[data-sqp-out="min"]').textContent = format.format(Number(from.value));
        box.querySelector('[data-sqp-out="max"]').textContent = format.format(Number(to.value));
        paint();
    }));
    paint();
}

/** Fields that would only add noise to the URL: empty values and untouched price bounds. */
function isNoise(field) {
    if (!field.name) {
        return false;
    }

    if (field.type === 'range') {
        return field.value === (field.name === 'min' ? field.min : field.max);
    }

    return field.value === '' && field.type !== 'hidden';
}

function bindForm(form) {
    bindGroups(form);
    form.querySelectorAll('[data-sqp-price]').forEach(bindPrice);

    /* Capture phase: runs before the autosubmit timer reads the form. */
    form.addEventListener('change', (event) => {
        const field = event.target;

        if (field.dataset.sqpExclusive && field.checked) {
            form.querySelectorAll(`[data-sqp-exclusive="${field.dataset.sqpExclusive}"]`).forEach((other) => {
                if (other !== field) {
                    other.checked = false;
                }
            });
        }
    }, true);

    form.addEventListener('submit', () => {
        [...form.elements].filter(isNoise).forEach((field) => {
            field.disabled = true;
            field.dataset.sqpBlank = '';
        });
        document.querySelector('.sqp-main')?.setAttribute('data-busy', '');
    });
}

function bindCount(form) {
    const label = form.querySelector('[data-sqp-count]');

    if (!label) {
        return;
    }

    let timer = null;
    let ticket = 0;

    form.addEventListener('change', (event) => {
        if (event.target.matches('[data-sqp-search]')) {
            return;
        }

        clearTimeout(timer);
        timer = setTimeout(async () => {
            const url = new URL(form.action, window.location.href);
            url.search = '';
            [...form.elements]
                .filter((field) => field.name && !isNoise(field) && (!['checkbox', 'radio'].includes(field.type) || field.checked))
                .forEach((field) => url.searchParams.append(field.name, field.value));
            url.searchParams.set('fragment', '1');
            const mine = ++ticket;
            label.setAttribute('aria-busy', 'true');

            try {
                const payload = await http.get(url.toString(), null, { toast: false });

                if (mine === ticket) {
                    label.textContent = label.dataset.template.replace('__n__', String(payload.total ?? 0));
                }
            } catch {
                /* The count is only a preview: the button still applies the filters. */
            } finally {
                label.removeAttribute('aria-busy');
            }
        }, 300);
    });
}

function bindCartBar(bar) {
    const label = bar.querySelector('[data-sqp-cart-label]');
    const input = bar.querySelector('[data-qty]');
    const [less, more] = bar.querySelectorAll('[data-sqp-qty]');
    const max = Number(input.dataset.max) || 10;

    bar.addEventListener('click', (event) => {
        const step = event.target.closest('[data-sqp-qty]');

        if (step) {
            const next = Math.min(max, Math.max(1, Number(input.value) + Number(step.dataset.sqpQty)));
            input.value = String(next);
            less.disabled = next <= 1;
            more.disabled = next >= max;
        }
    });

    const show = (cart) => {
        if (!cart || typeof cart.items_count !== 'number') {
            return;
        }

        bar.hidden = cart.items_count === 0;
        label.textContent = bar.dataset.template
            .replace('__n__', String(cart.items_count))
            .replace('__t__', money(cart.totals?.items_total));
    };

    /* Read with X-Currency so the total is shown in the display currency. */
    const url = context().routes.cart_items?.replace(/\/items$/, '');
    const refresh = () => url && http
        .get(url, null, { silent: true, toast: false, followRedirect: false, headers: { 'X-Currency': context().currency ?? '' } })
        .then((response) => show(response?.data))
        .catch(() => {});

    document.addEventListener('sf:cart-updated', refresh);
    document.addEventListener('sf:cart-changed', refresh);
    refresh();
}

function once(root, selector, bind) {
    root.querySelectorAll(selector).forEach((node) => {
        if (!node.__sqp) {
            node.__sqp = true;
            bind(node);
        }
    });
}

let restored = false;

export function initSouqifyListing(root = document) {
    if (!root.querySelector('.sqp')) {
        return;
    }

    initVariantPicker();
    once(root, '[data-sqp-form]', (form) => {
        bindForm(form);
        bindCount(form);
    });
    once(root, '[data-sqp-cartbar]', bindCartBar);
    once(root, '[data-sqp-nav]', (link) => link.addEventListener('click', (event) => {
        if (!event.defaultPrevented && !event.metaKey && !event.ctrlKey && !event.shiftKey) {
            document.querySelector('.sqp-main')?.setAttribute('data-busy', '');
        }
    }));

    if (!restored) {
        restored = true;
        /* Back/forward cache: undo the busy and disabled states set while leaving. */
        window.addEventListener('pageshow', (event) => {
            if (!event.persisted) {
                return;
            }

            document.querySelector('.sqp-main')?.removeAttribute('data-busy');
            document.querySelectorAll('[data-sqp-form]').forEach((form) => {
                form.removeAttribute('aria-busy');
                form.querySelectorAll('[data-sqp-blank]').forEach((field) => {
                    field.disabled = false;
                });
            });
        });
    }
}
