/**
 * Vendor "Share" modal (VEN-010d, decision #218, design 348:13082) [data-pa-share]:
 *  - targets / link come from the server (ShareLinks — the storefront builder, #211); a new
 *    link language, the tracking switch or an edited message asks POST …/actions/share/links
 *    again (debounced), so no share URL is built here;
 *  - Messenger only on touch devices (app link), "More…" = navigator.share on phones,
 *    iOS "sms:&body=" — the same device rules as the storefront (core/share.js);
 *  - Copy link → Copied state 2.5 s + toast; message Copy; Regenerate queues a new caption
 *    through the social posts tool and waits for it;
 *  - QR for print: local QR (vendored qrcodegen, black on white, quiet zone 4 modules),
 *    512 / 1024 / 2048 px, Download PNG / SVG, Print label (A6: name, price, QR);
 *  - disabled (hidden / unavailable product): targets dimmed, Activate product.
 */
import { http } from '../../../core/http';
import { notify } from '../../../core/notify';
import { encodeText, Ecc } from './qrcodegen';
import { busy, copyText } from './shared';

const QUIET = 4;
const TOUCH = window.matchMedia('(hover: none) and (pointer: coarse)');
const PHONE = window.matchMedia('(max-width: 639.98px)');
const IOS = /iP(hone|ad|od)/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

function qrMatrix(text) {
    return encodeText(text, Ecc.MEDIUM);
}

function drawQr(canvas, qr, pixels) {
    const modules = qr.size + QUIET * 2;
    const scale = Math.max(1, Math.floor(pixels / modules));
    const size = scale * modules;
    canvas.width = size;
    canvas.height = size;
    const context = canvas.getContext('2d');
    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, size, size);
    context.fillStyle = '#000000';

    for (let y = 0; y < qr.size; y++) {
        for (let x = 0; x < qr.size; x++) {
            if (qr.getModule(x, y)) {
                context.fillRect((x + QUIET) * scale, (y + QUIET) * scale, scale, scale);
            }
        }
    }

    return canvas;
}

function qrSvg(qr) {
    const size = qr.size + QUIET * 2;
    const parts = [];

    for (let y = 0; y < qr.size; y++) {
        for (let x = 0; x < qr.size; x++) {
            if (qr.getModule(x, y)) {
                parts.push(`M${x + QUIET},${y + QUIET}h1v1h-1z`);
            }
        }
    }

    return `<?xml version="1.0" encoding="UTF-8"?>\n<svg xmlns="http://www.w3.org/2000/svg" version="1.1" viewBox="0 0 ${size} ${size}" shape-rendering="crispEdges"><rect width="100%" height="100%" fill="#FFFFFF"/><path d="${parts.join('')}" fill="#000000"/></svg>\n`;
}

function download(href, name) {
    const link = document.createElement('a');
    link.href = href;
    link.download = name;
    document.body.appendChild(link);
    link.click();
    link.remove();
}

export default function bindShare(root) {
    const texts = root.querySelector('[data-share-texts]').dataset;
    const input = root.querySelector('[data-share-url]');
    const message = root.querySelector('[data-share-message]');
    const canvas = root.querySelector('[data-qr-canvas]');
    const messages = JSON.parse(root.dataset.messages || '{}');
    const locked = root.hasAttribute('data-locked');
    let locale = root.dataset.locale;
    let tracking = true;
    let size = 1024;
    let timer = null;
    let ticket = 0;

    const slug = () => (root.dataset.productName || 'product').toLowerCase().replace(/[^\p{L}\p{N}]+/gu, '-').replace(/^-|-$/g, '').slice(0, 60) || 'product';

    const renderQr = () => {
        try {
            drawQr(canvas, qrMatrix(input.value), 168);
        } catch {
            // A link longer than a QR can hold never happens for a product URL.
        }
    };

    const adaptTargets = () => {
        const sms = root.querySelector('[data-share-target="sms"]');

        if (sms && IOS && sms.getAttribute('href')?.startsWith('sms:?')) {
            sms.href = sms.getAttribute('href').replace(/^sms:\?/, 'sms:&');
        }

        root.querySelector('[data-share-touch]')?.toggleAttribute('hidden', !TOUCH.matches);
        root.querySelector('[data-share-more]')?.toggleAttribute('hidden', !(PHONE.matches && typeof navigator.share === 'function'));
    };

    const applyLinks = (links) => {
        input.value = links.url;

        if (!locked) {
            Object.entries(links.targets ?? {}).forEach(([network, href]) => {
                const target = root.querySelector(`[data-share-target="${network}"]`);

                if (target) {
                    target.href = href;
                }
            });
        }

        adaptTargets();
        renderQr();
    };

    const reload = async () => {
        const run = ++ticket;

        try {
            const response = await http.post(root.dataset.linksUrl, { locale, tracking: tracking ? 1 : 0, message: message.value }, { toast: false, silent: true });

            if (run === ticket && response?.data) {
                applyLinks(response.data);
            }
        } catch {
            // Keep the last good links.
        }
    };

    const reloadSoon = () => {
        clearTimeout(timer);
        timer = setTimeout(reload, 350);
    };

    const setAiChip = (on) => root.querySelector('[data-message-ai]')?.toggleAttribute('hidden', !on);

    // Copy link (field button + grid tile).
    const copyButton = root.querySelector('[data-share-copy]');
    const copyLink = async () => {
        const ok = await copyText(input.value);

        if (!ok) {
            notify.error(texts.copyFailed);

            return;
        }

        notify.success(texts.copied);
        copyButton.dataset.state = 'copied';
        copyButton.querySelector('[data-copy-label]').textContent = copyButton.dataset.copied;
        copyButton.querySelector('[data-copy-icon]').hidden = true;
        copyButton.querySelector('[data-check-icon]').hidden = false;
        root.querySelector('[data-share-field]').dataset.state = 'copied';
        setTimeout(() => {
            delete copyButton.dataset.state;
            copyButton.querySelector('[data-copy-label]').textContent = copyButton.dataset.label;
            copyButton.querySelector('[data-copy-icon]').hidden = false;
            copyButton.querySelector('[data-check-icon]').hidden = true;
            delete root.querySelector('[data-share-field]').dataset.state;
        }, 2500);
    };

    copyButton?.addEventListener('click', copyLink);
    root.querySelector('[data-share-copy-tile]')?.addEventListener('click', copyLink);
    root.querySelector('[data-share-qr-tile]')?.addEventListener('click', () => {
        root.querySelector('[data-share-qr]')?.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'center' });
        root.querySelector('[data-qr-png]')?.focus({ preventScroll: true });
    });
    root.querySelector('[data-share-native]')?.addEventListener('click', async () => {
        try {
            await navigator.share({ title: root.dataset.productName, text: message.value, url: input.value });
        } catch {
            // Dismissed by the user.
        }
    });
    root.querySelectorAll('a[data-share-target]').forEach((target) => target.addEventListener('click', (event) => {
        if (locked) {
            event.preventDefault();
        }
    }));

    // Message.
    message.addEventListener('input', () => {
        setAiChip(false);
        reloadSoon();
    });
    root.querySelector('[data-message-copy]')?.addEventListener('click', async () => {
        (await copyText(message.value)) ? notify.success(texts.messageCopied) : notify.error(texts.copyFailed);
    });
    root.querySelector('[data-message-regenerate]')?.addEventListener('click', async (event) => {
        const button = event.currentTarget;
        const spinner = root.querySelector('[data-message-spinner]');
        busy(button, true);
        spinner.hidden = false;
        message.setAttribute('aria-busy', 'true');

        try {
            await http.post(root.dataset.socialUrl, { platforms: ['facebook'], locales: [locale], with_image: 0, tone: 'friendly', hashtags: 0 }, { toast: false });
            const started = Date.now();

            while (Date.now() - started < 120000 && root.isConnected) {
                await new Promise((resolve) => setTimeout(resolve, 2500));
                const posts = (await http.get(root.dataset.socialIndex, null, { toast: false, silent: true }))?.data?.social?.posts ?? [];
                const post = posts.find((item) => item.platform === 'facebook' && item.locale === locale);

                if (post && !post.active) {
                    if (post.status === 'ready' && (post.caption || post.text)) {
                        message.value = post.caption || post.text;
                        messages[locale] = { text: message.value, ai: true };
                        setAiChip(true);
                        await reload();
                    } else {
                        notify.error(texts.captionFailed, post.error ?? '');
                    }

                    break;
                }
            }
        } catch {
            // 429 / 503 shown by the http client.
        } finally {
            busy(button, false);
            spinner.hidden = true;
            message.removeAttribute('aria-busy');
        }
    });

    // Link language + tracking.
    root.querySelectorAll('[data-share-locale]').forEach((chip) => chip.addEventListener('click', () => {
        locale = chip.dataset.shareLocale;
        root.querySelectorAll('[data-share-locale]').forEach((other) => other.setAttribute('aria-pressed', other === chip ? 'true' : 'false'));
        const saved = messages[locale];

        if (saved) {
            message.value = saved.text;
            setAiChip(saved.ai);
        }

        reload();
    }));
    root.querySelector('[data-share-tracking]')?.addEventListener('change', (event) => {
        tracking = event.target.checked;
        reload();
    });

    // QR for print.
    root.querySelectorAll('[data-qr-size]').forEach((chip) => chip.addEventListener('click', () => {
        size = Number(chip.dataset.qrSize);
        root.querySelectorAll('[data-qr-size]').forEach((other) => other.setAttribute('aria-pressed', other === chip ? 'true' : 'false'));
    }));
    root.querySelector('[data-qr-png]')?.addEventListener('click', () => {
        const big = drawQr(document.createElement('canvas'), qrMatrix(input.value), size);
        download(big.toDataURL('image/png'), `${slug()}-qr-${size}.png`);
    });
    root.querySelector('[data-qr-svg]')?.addEventListener('click', () => {
        const url = URL.createObjectURL(new Blob([qrSvg(qrMatrix(input.value))], { type: 'image/svg+xml' }));
        download(url, `${slug()}-qr.svg`);
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    });
    root.querySelector('[data-qr-print]')?.addEventListener('click', () => {
        const label = document.createElement('div');
        label.className = 'pa-print-label';
        const image = document.createElement('img');
        image.src = drawQr(document.createElement('canvas'), qrMatrix(input.value), 1024).toDataURL('image/png');
        image.alt = '';
        const name = document.createElement('p');
        name.className = 'pa-print-name';
        name.textContent = root.dataset.productName;
        const price = document.createElement('p');
        price.className = 'pa-print-price';
        price.textContent = root.dataset.productPrice || '';
        const domain = document.createElement('p');
        domain.className = 'pa-print-domain';
        domain.textContent = root.dataset.storeDomain || '';
        label.append(name, price, image, domain);
        document.body.appendChild(label);
        document.body.classList.add('pa-printing-label');
        const cleanup = () => {
            document.body.classList.remove('pa-printing-label');
            label.remove();
            window.removeEventListener('afterprint', cleanup);
        };
        window.addEventListener('afterprint', cleanup);
        image.decode().catch(() => null).finally(() => {
            window.print();
            setTimeout(cleanup, 1000);
        });
    });

    // Disabled product: Activate product (the card's own active switch route).
    root.querySelector('[data-share-activate]')?.addEventListener('click', async (event) => {
        const button = event.currentTarget;
        busy(button, true);

        try {
            await http.patch(button.dataset.url, { is_active: 1 });
            const modal = root.closest('.ui-overlay');

            if (modal?.dataset.remoteUrl) {
                modal.querySelector('[data-remote-retry]')?.click();
            }

            document.querySelectorAll(`[data-product-card] input[name="is_active_${CSS.escape(String(button.dataset.url.match(/products\/(\d+)/)?.[1] ?? ''))}"]`).forEach((toggle) => {
                toggle.checked = true;
            });
        } catch {
            busy(button, false);
        }
    });

    adaptTargets();
    renderQr();
    TOUCH.addEventListener?.('change', adaptTargets);
    PHONE.addEventListener?.('change', adaptTargets);
}
