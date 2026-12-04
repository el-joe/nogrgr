/**
 * Error state retry + pill groups (x-ui::error-state, modal filter pills).
 *
 *   <button data-retry>            reloads the page, or with data-retry-table="<id>"
 *                                  reloads that DataTable, or with data-retry-event="name"
 *                                  dispatches a bubbling `name` event so a widget refetches.
 *   <div data-pill-group><button data-pill aria-pressed="true">…</button>…</div>
 *                                  single-select pills; dispatches `pill:change` { value }.
 *   <form data-validate-blur>      (x-ui::form) checks a field's native constraints when it
 *                                  loses focus and shows / clears its inline error.
 */
import { reloadDataTable } from '../lazy-libs';
import { clearFieldError, errorKey } from '../../core/form-errors';

function validateOnBlur(field) {
    const form = field.form;

    if (!form || !field.name || field.type === 'hidden' || !field.willValidate) {
        return;
    }

    if (field.checkValidity()) {
        clearFieldError(form, field);

        return;
    }

    const key = errorKey(field.name);
    let target = form.querySelector(`[data-error-for="${CSS.escape(key)}"]`);

    if (!target) {
        target = document.createElement('p');
        target.dataset.errorFor = key;
        target.className = 'ui-error mt-1.5 text-xs text-danger';
        target.setAttribute('role', 'alert');
        (field.closest('[data-field]') ?? field).insertAdjacentElement('afterend', target);
    }

    target.textContent = field.validationMessage;
    target.hidden = false;
    field.setAttribute('aria-invalid', 'true');
}

let bound = false;

export function initStates() {
    if (bound) {
        return;
    }

    bound = true;

    document.addEventListener('focusout', (event) => {
        if (event.target.matches?.('form[data-validate-blur] :is(input, textarea, select)') && event.target.value !== '') {
            validateOnBlur(event.target);
        }
    });

    document.addEventListener('click', (event) => {
        const retry = event.target.closest?.('[data-retry]');

        if (retry) {
            event.preventDefault();

            if (retry.dataset.retryTable) {
                const host = document.getElementById(retry.dataset.retryTable);
                const table = host?.matches('table') ? host : host?.querySelector('table[data-datatable]');

                if (table) {
                    reloadDataTable(table);
                }
            } else if (retry.dataset.retryEvent) {
                retry.dispatchEvent(new CustomEvent(retry.dataset.retryEvent, { bubbles: true }));
            } else {
                window.location.reload();
            }

            return;
        }

        const pill = event.target.closest?.('[data-pill-group] [data-pill]');

        if (pill) {
            const group = pill.closest('[data-pill-group]');
            group.querySelectorAll('[data-pill]').forEach((item) => item.setAttribute('aria-pressed', String(item === pill)));
            group.dispatchEvent(new CustomEvent('pill:change', { bubbles: true, detail: { value: pill.dataset.pill } }));
        }
    });
}
