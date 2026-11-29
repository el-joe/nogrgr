/**
 * Souqify product page extras (the rest is the shared catalog / motion modules):
 *  - free-shipping box: remaining weight and fill follow the cart ([data-sqd-ship]);
 *  - review preview cards: avatar initials and "Read more" on clamped text ([data-sqd-reviews]).
 */
import { context } from '../../catalog/context';
import { http } from '../../../core/http';

function weightText(box, grams) {
    return grams >= 1000
        ? box.dataset.kg.replace(':value', String(Number((grams / 1000).toFixed(2))))
        : box.dataset.g.replace(':value', String(grams));
}

function bindFreeShipping(root) {
    const box = root.querySelector('[data-sqd-ship]:not([data-ready])');

    if (!box) {
        return;
    }

    box.dataset.ready = '';
    const threshold = Number(box.dataset.sqdShip);
    const update = (cart) => {
        const weight = Number(cart?.free_shipping?.weight_grams ?? cart?.shipping?.weight_grams ?? 0);
        const remaining = Math.max(0, threshold - weight);
        box.querySelector('[data-ship-title]').textContent = remaining > 0
            ? box.dataset.more.replace(':remaining', weightText(box, remaining))
            : box.dataset.done;
        box.querySelector('[data-ship-count] bdi').textContent = `${weightText(box, weight)} / ${weightText(box, threshold)}`;
        box.querySelector('.sqd-ship-bar > span').style.setProperty('--w', `${Math.min(100, (weight / threshold) * 100)}%`);
    };

    document.addEventListener('sf:cart-updated', (event) => update(event.detail.cart));

    const url = context().routes.cart_items?.replace(/\/items$/, '');

    if (url) {
        http.get(url, null, { silent: true, toast: false, followRedirect: false })
            .then((response) => response?.data && update(response.data))
            .catch(() => {});
    }
}

function decorate(card, preview) {
    if (card.__sqd) {
        return;
    }

    card.__sqd = true;
    const initials = card.querySelector('[data-initials]');
    const body = card.querySelector('[data-body]');

    if (initials) {
        initials.textContent = (card.querySelector('[data-author]')?.textContent ?? '')
            .trim().split(/\s+/).slice(0, 2).map((word) => word.charAt(0)).join('');
    }

    if (!preview || !body) {
        return;
    }

    body.dataset.collapsed = '';

    requestAnimationFrame(() => {
        if (body.scrollHeight <= body.clientHeight + 6) {
            body.removeAttribute('data-collapsed');
            return;
        }

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'sqd-more';
        button.textContent = preview.dataset.more;
        button.setAttribute('aria-expanded', 'false');
        button.addEventListener('click', () => {
            const open = body.toggleAttribute('data-collapsed') === false;
            button.setAttribute('aria-expanded', String(open));
            button.textContent = open ? preview.dataset.less : preview.dataset.more;
        });
        body.after(button);
    });
}

function watchReviews(list, preview) {
    if (!list || list.__sqdWatch) {
        return;
    }

    list.__sqdWatch = true;
    const run = () => list.querySelectorAll(':scope > article').forEach((card) => decorate(card, preview));
    new MutationObserver(run).observe(list, { childList: true });
    run();
}

export function initSouqifyProduct(root = document) {
    if (!root.querySelector('.sqd')) {
        return;
    }

    bindFreeShipping(root);
    const preview = root.querySelector('[data-sqd-reviews]');
    watchReviews(preview, preview);
    watchReviews(document.querySelector('[data-reviews-list]'), null);
}
