/**
 * Product share modal (x-sf::share-modal, decision #211), all 13 themes. The links are built
 * server-side on the canonical product URL; this module only:
 *   - opens it from every [data-share-open] trigger (motion/sheet.js does Esc, scrim, close,
 *     focus trap, focus return, scroll lock and the swipe-down on the phone sheet);
 *   - adapts device links: Messenger app link on touch devices only, iOS "sms:&body=";
 *   - "More…" (navigator.share) on the phone sheet when the browser supports it;
 *   - Copy link: Clipboard API, fallback execCommand / select the field; Copied state 2 s,
 *     toast 2.5 s (role=status).
 */
import { openSheet } from './motion/sheet';

const PHONE = window.matchMedia('(max-width: 639.98px)');
const TOUCH = window.matchMedia('(pointer: coarse)');

function adaptTargets(modal) {
    const isIos = /iP(hone|ad|od)/.test(navigator.platform) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const sms = modal.querySelector('[data-share-target="sms"]');

    if (sms && isIos) {
        sms.href = sms.getAttribute('href').replace(/^sms:\?/, 'sms:&');
    }

    const messenger = modal.querySelector('[data-share-touch]');

    if (messenger) {
        messenger.hidden = !TOUCH.matches;
    }

    const more = modal.querySelector('[data-share-more]');

    if (more) {
        more.hidden = !(PHONE.matches && typeof navigator.share === 'function');
    }
}

async function copyText(text, input) {
    try {
        await navigator.clipboard.writeText(text);

        return true;
    } catch {
        input.focus({ preventScroll: true });
        input.select();
        input.setSelectionRange(0, text.length);

        try {
            return document.execCommand('copy');
        } catch {
            return false;
        }
    }
}

function bindCopy(modal) {
    const field = modal.querySelector('[data-share-field]');
    const button = field?.querySelector('[data-share-copy]');
    const input = field?.querySelector('[data-share-url]');
    const label = button?.querySelector('[data-share-copy-label]');
    const toast = modal.querySelector('[data-share-toast]');
    const toastText = toast?.querySelector('[data-share-toast-text]');

    if (!button || !input) {
        return;
    }

    const idle = label.textContent;
    let copiedTimer = 0;
    let toastTimer = 0;

    input.addEventListener('focus', () => input.select());

    button.addEventListener('click', async () => {
        const done = await copyText(input.value, input);

        if (!done) {
            input.focus({ preventScroll: true });
            input.select();
            showToast(button.dataset.failedLabel);

            return;
        }

        field.dataset.copied = '';
        label.textContent = button.dataset.copiedLabel;
        clearTimeout(copiedTimer);
        copiedTimer = setTimeout(() => {
            delete field.dataset.copied;
            label.textContent = idle;
        }, 2000);
        showToast(modal.dataset.toast);
    });

    function showToast(message) {
        if (!toast) {
            return;
        }

        const panel = modal.querySelector('.sf-share-panel');
        /* Desktop: 24 px above the viewport bottom; phone: 12 px above the sheet. */
        modal.style.setProperty('--sh-toast-bottom', PHONE.matches ? `${panel.offsetHeight + 12}px` : '24px');
        toastText.textContent = message;
        toast.dataset.show = '';
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => delete toast.dataset.show, 2500);
    }
}

function bindNative(modal) {
    const button = modal.querySelector('[data-share-native-open]');

    button?.addEventListener('click', async () => {
        try {
            const data = JSON.parse(modal.dataset.shareNative || '{}');
            await navigator.share({ title: data.title, text: data.title, url: data.url });
        } catch {
            /* dismissed or unsupported */
        }
    });
}

export function initShare(root = document) {
    const modal = root.querySelector('[data-share-modal]');

    if (!modal || modal.dataset.shareReady !== undefined) {
        return;
    }

    modal.dataset.shareReady = '';
    modal.dataset.toast = modal.querySelector('[data-share-copy]')?.dataset.toastLabel ?? '';

    /* Out of the page wrapper: an ancestor transform (reveal / sticky columns) would trap the fixed overlay. */
    if (modal.parentElement !== document.body) {
        document.body.append(modal);
    }

    bindCopy(modal);
    bindNative(modal);

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-share-open]');

        if (!trigger) {
            return;
        }

        event.preventDefault();
        adaptTargets(modal);
        /* Safari does not focus a clicked button: focus it so the sheet returns focus to it. */
        trigger.focus({ preventScroll: true });
        openSheet(modal);
    });
}
