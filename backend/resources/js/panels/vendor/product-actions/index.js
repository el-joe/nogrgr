/**
 * Product action modals of the vendor product card ⋯ menu and product page header
 * (decision #218): their bodies are remote fragments (panels/remote-modal.js); every load
 * fires `remote-modal:loaded`, and the fragment root says which behaviour to wire.
 */
import bindPrice from './price';
import bindShare from './share';
import bindSocial from './social';
import bindTranslate from './translate';

const BINDERS = {
    'data-pa-social': bindSocial,
    'data-pa-price': bindPrice,
    'data-pa-translate': bindTranslate,
    'data-pa-share': bindShare,
};

export default function initProductActions() {
    if (document.documentElement.dataset.productActionsBound !== undefined) {
        return;
    }

    document.documentElement.dataset.productActionsBound = '';
    document.addEventListener('remote-modal:loaded', (event) => {
        const root = event.detail?.body?.querySelector('.pa-root');

        if (!root) {
            return;
        }

        Object.entries(BINDERS).forEach(([attribute, bind]) => {
            if (root.hasAttribute(attribute)) {
                bind(root);
            }
        });
    });

    // Notification deep links (?ai=price|social) open the tool once the page is wired.
    const open = new URLSearchParams(window.location.search).get('ai');

    if (open === 'price' || open === 'social') {
        setTimeout(() => document.querySelector(`[data-ai-tool-open="${open}"][data-remote-modal]`)?.click(), 0);
    }
}
