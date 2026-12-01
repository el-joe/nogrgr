/**
 * Checkout address box (Elora / Souqify shells): "Change Address" expands the saved
 * addresses (radio cards + add), picking one (or the list re-rendering after an add /
 * edit / delete) folds it back to the selected-address box.
 *
 * Hooks: [data-fold-addresses][data-collapsed] around [data-address-list], its
 * [data-fold-toggle] button, inside the [data-fold-step] address step.
 */
export function bindFoldingAddresses(root = document) {
    root.querySelectorAll('[data-fold-addresses]:not([data-ready])').forEach((group) => {
        group.dataset.ready = '';
        const toggle = group.querySelector('[data-fold-toggle]');
        const step = group.closest('[data-fold-step]');
        const fold = (collapsed) => {
            group.toggleAttribute('data-collapsed', collapsed);
            toggle?.setAttribute('aria-expanded', String(!collapsed));
        };
        const sync = () => {
            const has = group.querySelector('[data-address-list] [data-address-card]') !== null;

            if (toggle) {
                toggle.hidden = !has;
            }

            if (!has) {
                fold(true);
            }
        };

        toggle?.addEventListener('click', () => fold(!group.hasAttribute('data-collapsed')));
        group.addEventListener('change', (event) => {
            if (event.target.matches('[data-address-radio]')) {
                fold(true);
            }
        });
        step?.addEventListener('address-book:change', () => {
            sync();
            fold(true);
        });
        new MutationObserver(sync).observe(group.querySelector('[data-address-list]'), { childList: true });
    });
}
