/**
 * <form data-ajax> submits through the http client (JSON contract, 422 field errors).
 * Inside [data-success-url] a successful submit without a server redirect goes there.
 * A 422 carrying `confirm` {field, title, message, items, confirm_label, cancel_label} is a
 * question, not an error: the form fires `ajax:confirm` (the panels open their confirm
 * dialog, panels/ui/confirm.js) and `detail.accept()` re-submits with `<field>=1`.
 */
import { http } from './http';

export function bindAjaxForms(root = document) {
    root.addEventListener('submit', async (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement) || !form.matches('[data-ajax]')) {
            return;
        }

        event.preventDefault();
        const submit = event.submitter?.form === form ? event.submitter : form.querySelector('[type="submit"]');

        // No double submits while a request is in flight.
        if (submit?.hasAttribute('data-loading')) {
            return;
        }

        submit?.setAttribute('data-loading', '');
        submit?.setAttribute('aria-busy', 'true');

        try {
            const method = form.querySelector('input[name="_method"]')?.value ?? form.getAttribute('method') ?? 'POST';
            // getAttribute: a field named "action" shadows form.action (e.g. refund action modals).
            const url = new URL(form.getAttribute('action') || window.location.href, window.location.href).href;
            // The clicked submit button's name / value is sent too (e.g. approve / reject on one form).
            const data = new FormData(form, event.submitter?.form === form ? event.submitter : undefined);
            // A confirmation flag is good for this one request only.
            form.querySelectorAll('input[data-confirm-flag]').forEach((input) => input.remove());
            if (submit) {
                submit.disabled = true; // after FormData captured the button's name / value
            }

            const payload = await http.request(method, url, { data, form });
            form.dispatchEvent(new CustomEvent('ajax:success', { detail: payload, bubbles: true }));

            // A modal form opened as a full page (panels/remote-modal-page) returns to its list.
            const successUrl = form.closest('[data-success-url]')?.dataset.successUrl;

            if (successUrl && !payload?.redirect) {
                delete form.dataset.dirty;
                window.location.assign(successUrl);
            }
        } catch (error) {
            const confirm = error?.status === 422 ? error.payload?.confirm : null;

            if (confirm?.field) {
                form.dispatchEvent(new CustomEvent('ajax:confirm', { detail: { ...confirm, accept: () => resubmitConfirmed(form, confirm.field) }, bubbles: true }));
                return;
            }

            form.dispatchEvent(new CustomEvent('ajax:error', { detail: error, bubbles: true }));
        } finally {
            if (submit) {
                submit.disabled = false;
            }

            submit?.removeAttribute('data-loading');
            submit?.removeAttribute('aria-busy');
        }
    });
}

/**
 * Re-sends the form once with `<field>=1` (the user confirmed); later submits ask again.
 */
function resubmitConfirmed(form, field) {
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = field;
    input.value = '1';
    input.dataset.confirmFlag = '';
    form.append(input);
    form.requestSubmit();
}
