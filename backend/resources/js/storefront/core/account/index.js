/**
 * Storefront account + checkout address step. Loaded on demand by the storefront core
 * when a page carries one of the hooks below, so the home pages do not pay for it.
 */
import { initPhones } from './phone';
import { initComboboxes } from './combobox';
import { initCities } from './city';
import { initMap } from './map';
import { initAccountForms } from './forms';
import { initAddressBooks } from './address-book';
import { initCheckoutSteps } from './checkout';
import { initOrders } from './orders';
import { initReturns } from './returns';
import { initVerify } from './verify';
import { initMenuPages } from './menu-pages';

export function initAccount(root = document) {
    initAccountForms(root);
    // Checkout steps first: they mount their modal (template) before the fields are enhanced.
    initCheckoutSteps(root);
    initAddressBooks(root);
    initPhones(document);
    initComboboxes(document);

    /* Souqify checkout modal: a Select2 country list instead of the combobox. */
    if (document.querySelector('[data-sf-select2]')) {
        import('./country-select2').then(({ initCountrySelect2 }) => initCountrySelect2(document));
    }
    initCities(document);
    document.querySelectorAll('form[data-address-form]').forEach(initMap);
    initOrders(root);
    initReturns(root);
    initVerify(root);
    initMenuPages(root);
}
