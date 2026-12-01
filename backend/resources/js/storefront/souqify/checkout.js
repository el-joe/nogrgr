/**
 * Souqify checkout (themes/souqify/pages/checkout): "Change Address" folding, and the
 * delivery option card + free-delivery trust card follow every re-quote (the
 * `checkout:shipping` event commerce/checkout.js sends to the address step). Everything
 * else is the shared checkout (commerce/checkout.js, core/account/checkout.js).
 */
import { bindFoldingAddresses } from '../core/account/fold-addresses';

function followQuote(step) {
    const put = (selector, value) => {
        const node = document.querySelector(selector);

        if (node) {
            node.textContent = value ?? '';
        }
    };

    step.addEventListener('checkout:shipping', (event) => {
        const option = event.detail?.state === 'ok' ? event.detail.option : null;

        if (option) {
            put('[data-sqc-option-price]', option.price);
            put('[data-sqc-option-name]', option.name);
            put('[data-sqc-option-note]', option.note);
        }

        const box = document.querySelector('[data-sqc-free]');

        if (box) {
            put('[data-sqc-free-title]', option?.free ? box.dataset.freeTitle : box.dataset.paidTitle);
            put('[data-sqc-free-text]', option ? (option.free ? box.dataset.freeText : option.price) : box.dataset.noneText);
        }
    });
}

export function initSouqifyCheckout(root = document) {
    const step = root.querySelector('.sqc[data-checkout-address]');

    if (!step || step.__sqc) {
        return;
    }

    step.__sqc = true;
    bindFoldingAddresses(root);
    followQuote(step);
}
