/**
 * Vendor › Your store › Pages (VEN-033 / 033a), loaded for [data-page="vendor-store-pages"]:
 * the list needs nothing beyond the shared datatable / switches / confirm dialog; the
 * create / edit page gets the rich-text editors and the title → slug helper shared with
 * Admin › Website pages (panels/admin/content.js), and the footer column select follows
 * the "Show in footer" switch.
 */
import initContent from '../admin/content.js';

function bindFooterSlot(root) {
    const toggle = root.querySelector('[data-footer-toggle]');
    const slot = root.querySelector('[data-footer-slot]');

    if (toggle && slot) {
        toggle.addEventListener('change', () => {
            slot.hidden = !toggle.checked;
        });
    }
}

export default function initStorePages(root) {
    initContent(root ?? document);
    bindFooterSlot(root ?? document);
}
