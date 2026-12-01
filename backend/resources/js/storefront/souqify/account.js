/**
 * Souqify account pages (css/storefront/souqify-account.css). Cancel, return, review,
 * re-order, wishlist remove, filters and load more come from the shared account modules
 * (core/account/*) through their data-* hooks; this module adds what is Souqify's own.
 *  - favorites: products with options open the shared variant picker;
 *  - order list and account pages: the phone status / section strip drags with the mouse and keeps the current tab in view.
 */
import { initVariantPicker } from '../catalog/variant-picker';
import { initEloraAccount } from '../elora/pages/account';

export function initSouqifyAccount(root = document) {
    if (root.querySelector('.sqa')) {
        initVariantPicker();
    }

    if (root.querySelector('.sqa-strip')) {
        initEloraAccount(root);
    }
}
