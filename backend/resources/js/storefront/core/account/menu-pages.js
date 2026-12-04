/**
 * Account menu pages (reviews, coupons, browsing history, payment methods):
 *   form[data-confirm]       asks before submitting (delete review / clear history / remove card)
 *   [data-coupon-copy]       copies the coupon code
 *   [data-coupon-use]        applies the coupon to the cart (Store API) and opens the cart
 */
import { cartApi } from '../../commerce/api';

// shortcut: native confirm(), swap for the themed modal when the design adds one.
function bindConfirm(root) {
    root.addEventListener('submit', (event) => {
        const message = event.target.closest?.('form[data-confirm]')?.dataset.confirm;

        if (message && !window.confirm(message)) {
            event.preventDefault();
        }
    });
}

function bindCoupons(box) {
    const flash = (label, text) => {
        const original = label.textContent;
        label.textContent = text;
        setTimeout(() => { label.textContent = original; }, 1800);
    };

    box.addEventListener('click', async (event) => {
        const copy = event.target.closest('[data-coupon-copy]');
        const use = event.target.closest('[data-coupon-use]');

        if (copy) {
            try {
                await navigator.clipboard.writeText(copy.dataset.couponCopy);
                flash(copy.querySelector('[data-label]'), box.dataset.copied);
            } catch {
                /* clipboard blocked: the code stays visible to copy by hand */
            }
        }

        if (use) {
            const error = use.closest('[data-coupon-card]').querySelector('[data-coupon-error]');
            const label = use.textContent;
            use.disabled = true;
            use.textContent = box.dataset.applying;
            error.hidden = true;

            try {
                await cartApi.applyCoupon(use.dataset.couponUse);
                window.location.assign(box.dataset.cartUrl || '/');
            } catch (failure) {
                error.textContent = failure?.payload?.errors?.code?.[0] ?? failure?.payload?.message ?? box.dataset.error;
                error.hidden = false;
                use.disabled = false;
                use.textContent = label;
            }
        }
    });
}

export function initMenuPages(root = document) {
    if (!root.__menuConfirm) {
        root.__menuConfirm = true;
        bindConfirm(root);
    }

    root.querySelectorAll('[data-coupons]').forEach((box) => {
        if (!box.__bound) {
            box.__bound = true;
            bindCoupons(box);
        }
    });
}
