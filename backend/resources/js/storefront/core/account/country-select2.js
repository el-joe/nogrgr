/**
 * Country list as Select2 (hook: [data-sf-select2] around select[data-country-select]):
 * flag + name, search, "no countries" text. The native select keeps the value and gets a
 * real `change` event on every pick, so city suggestions and the map fill keep working.
 */
import { $ } from '../../../core/select2-lib.js';

function option(state) {
    const iso2 = state.element?.dataset.iso2;

    if (!iso2) {
        return state.text;
    }

    const row = document.createElement('span');
    row.className = 'sf-select2-country';
    const flag = document.createElement('span');
    flag.className = `iti__flag iti__${iso2.toLowerCase()}`;
    flag.setAttribute('aria-hidden', 'true');
    const name = document.createElement('span');
    name.textContent = state.text;
    row.append(flag, name);

    return $(row);
}

export function initCountrySelect2(root = document) {
    root.querySelectorAll('[data-sf-select2] select:not(.select2-hidden-accessible)').forEach((select) => {
        const wrapper = select.closest('[data-sf-select2]');
        const $select = $(select);

        $select.select2({
            width: '100%',
            dir: document.documentElement.dir || 'ltr',
            dropdownParent: $(wrapper),
            placeholder: select.querySelector('option[value=""]')?.textContent ?? '',
            templateResult: option,
            templateSelection: option,
            language: { noResults: () => wrapper.dataset.emptyText ?? '' },
        });
        $select.on('select2:open', () => {
            const search = wrapper.querySelector('.select2-search__field');
            search?.setAttribute('aria-label', wrapper.dataset.searchText ?? '');
            /* jQuery 3.6+ no longer focuses it by itself. */
            requestAnimationFrame(() => search?.focus());
        });
        $select.on('select2:select select2:clear', () => select.dispatchEvent(new Event('change', { bubbles: true })));
        select.addEventListener('sf:country-set', () => $select.trigger('change.select2'));
    });
}
