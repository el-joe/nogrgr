/**
 * Helpers shared by the product action modals (decision #218): footer / tab state of the
 * large remote modal, copy to clipboard, polling with back-off while the modal is open.
 */
import { notify } from '../../../core/notify';

/* <x-ui::switch> posts a hidden 0 under the same name, so form.elements[name] is a list, not the checkbox. */
export const switchInput = (form, name) => form.querySelector(`input[type="checkbox"][name="${name}"]`);

export const busy = (button, on) => {
    if (!button) {
        return;
    }

    button.toggleAttribute('data-loading', on);
    button.setAttribute('aria-busy', on ? 'true' : 'false');
    button.disabled = on;
};

export async function copyText(text) {
    try {
        await navigator.clipboard.writeText(text);

        return true;
    } catch {
        const area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.className = 'sr-only';
        document.body.appendChild(area);
        area.select();
        let ok = false;

        try {
            ok = document.execCommand('copy');
        } catch {
            ok = false;
        }

        area.remove();

        return ok;
    }
}

export async function copyWithToast(text, okText, failText) {
    const ok = await copyText(text);
    ok ? notify.success(okText) : notify.error(failText);

    return ok;
}

/** "__KEY__" placeholders of a translated template. */
export const fill = (template, values) => Object.entries(values).reduce((text, [key, value]) => text.replaceAll(`__${key}__`, String(value)), template ?? '');

/** The modal elements a fragment's footer / header templates were moved into. */
export const modalOf = (root) => root.closest('.ui-overlay');

export const footer = (root, selector) => modalOf(root)?.querySelector(`[data-remote-footer] ${selector}`);

/**
 * Header pill tabs (main / history) of the fragment.
 */
export function bindTabs(root, onChange) {
    const modal = modalOf(root);
    const tabs = [...(modal?.querySelectorAll('[data-remote-filters] [data-pa-tab]') ?? [])];

    const select = (name) => {
        tabs.forEach((tab) => tab.setAttribute('aria-selected', tab.dataset.paTab === name ? 'true' : 'false'));
        root.querySelectorAll('[data-pa-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.paPanel !== name;
        });
        onChange?.(name);
    };

    tabs.forEach((tab) => tab.addEventListener('click', () => select(tab.dataset.paTab)));

    return { select, setCount: (count) => modal?.querySelectorAll('[data-pa-history-count]').forEach((node) => (node.textContent = String(count))) };
}

/**
 * A poller that stops when the modal closes or the fragment is replaced.
 */
export function poller(root, callback, ms = 3000) {
    let timer = null;

    const alive = () => root.isConnected && modalOf(root)?.getAttribute('aria-hidden') !== 'true';

    const stop = () => {
        clearTimeout(timer);
        timer = null;
    };

    const start = () => {
        stop();
        timer = setTimeout(async () => {
            if (!alive()) {
                stop();

                return;
            }

            const again = await callback();

            if (again && alive()) {
                start();
            }
        }, ms);
    };

    return { start, stop };
}

/** Running / ready / failed chip. */
export function setChip(chip, tone, text) {
    if (!chip) {
        return;
    }

    chip.dataset.tone = tone;
    chip.textContent = text;
}

/** Shows the footer buttons of one state: running (Cancel job / Run in background) or idle (Close). */
export function footerState(root, running) {
    footer(root, '[data-run-cancel]')?.toggleAttribute('hidden', !running);
    footer(root, '[data-run-background]')?.toggleAttribute('hidden', !running);
    footer(root, '[data-run-close]')?.toggleAttribute('hidden', running);
}
