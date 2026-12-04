/**
 * Loads the variant picker (catalog/variant-picker.js) off the critical path: right away
 * when the page has a [data-variant-picker] trigger, otherwise on the first click on one
 * (cards added later by "load more" / AJAX). A click that lands before the module is in
 * is held and opened by the picker itself, so the first click behaves like every other.
 */
export function initVariantPicker() {
    if (!document.querySelector('[data-variant-modal]')) {
        return;
    }

    let ready = false;
    let loading = null;
    const load = (trigger) =>
        (loading ??= import('./variant-picker')).then(({ initVariantPicker: init, openVariantPicker }) => {
            init();
            ready = true;

            if (trigger) {
                openVariantPicker(trigger);
            }
        });

    document.addEventListener('click', (event) => {
        const trigger = ready ? null : event.target.closest('[data-variant-picker]');

        if (!trigger || event.defaultPrevented || event.metaKey || event.ctrlKey || event.shiftKey || event.button > 0) {
            return;
        }

        event.preventDefault();
        load(trigger);
    });

    if (document.querySelector('[data-variant-picker]')) {
        load();
    }
}
