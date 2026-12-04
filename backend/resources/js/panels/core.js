/**
 * Shared bootstrap for admin / vendor / affiliate panels.
 */
import Alpine from 'alpinejs';
import { boot, initReveal } from '../core/index.js';
import { initThemeToggle } from '../core/theme';
import { initSelect2, initDataTables } from './lazy-libs';
import { initUi } from './ui/index.js';

export { initUi, openOverlay, closeOverlay, confirmDialog, activateTab } from './ui/index.js';

/** Lazy heavy libraries: only loaded on pages that use them. */
export const loadChart = () => import('chart.js/auto').then((module) => module.default);
export const loadSortable = () => import('sortablejs').then((module) => module.default);

/**
 * Inline Stripe card (<x-ui::stripe-card>, decision #78 b) on any panel payment form:
 * the shared module is only fetched when such a form is on the page.
 */
export function initStripeCards(root = document) {
    if (root.querySelector('form [data-stripe-card]')) {
        import('../core/payments/stripe-card.js').then(({ bindStripeCardForms }) => bindStripeCardForms(root));
    }
}

export function bootPanel(callback) {
    window.Alpine = Alpine;
    Alpine.start();

    boot(async () => {
        initThemeToggle(document);
        initUi(document);
        /* Same order as before: widgets are ready before the page module runs. */
        await initSelect2(document);
        await initDataTables(document);
        initReveal(document);
        initStripeCards(document);
        callback?.();
    });
}
