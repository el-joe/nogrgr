/**
 * Souqify offers hub: the card cart buttons of products with options open the shared variant
 * picker. Carousel, rails, countdowns, cart and favourites come from core / catalog via data-*.
 */
import { initVariantPicker } from '../catalog/variant-picker';

export function initSouqifyOffers(root = document) {
    if (root.querySelector('.sqo')) {
        initVariantPicker();
    }
}
