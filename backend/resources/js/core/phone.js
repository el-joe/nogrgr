/**
 * intl-tel-input on every phone field: <input type="tel" data-phone name="phone">.
 * Light hook: the widget (intl-tel-input + its stylesheet, ~50 KB) is imported only when
 * the root actually holds a phone field, so pages without one never download it.
 */
export function initPhoneInputs(root = document) {
    if (!root.querySelector('input[data-phone]:not([data-phone-ready])')) {
        return;
    }

    import('./phone-widget.js').then(({ mountPhoneInputs }) => mountPhoneInputs(root));
}
