/**
 * Standard banner image field (x-ui::banner-image, decision #214). Before anything is
 * uploaded, the picked file is read in the browser and refused unless it is at least the
 * slot's minimum width × height AND the same shape (±0.5 %), with the same message the
 * server sends ("Wrong shape: must be 8:3, e.g. 1440 × 540 or 2880 × 1080 — yours is
 * 1920 × 1080"). Accepted files show in the preview frame (drawn in the slot's shape).
 *
 * The slot can follow a placement <select> of the form (data-banner-slot-from="placement"):
 * the hint, frame shape and check switch with it, and a picked file is checked again.
 * Sizes: data-banner-sizes on the field = BannerSize::table().
 */
const TOLERANCE = 0.005;

function fill(template, values) {
    return Object.entries(values).reduce((text, [key, value]) => text.replaceAll(`:${key}`, String(value)), template);
}

function slotSize(root) {
    const sizes = JSON.parse(root.dataset.bannerSizes || '{}');
    const slot = sizes[root.dataset.bannerSlot] ?? null;

    if (!slot) {
        return null;
    }

    const device = root.dataset.bannerDevice === 'phone' ? 'phone' : 'desktop';
    const [width, height] = slot[device];

    return { width, height, ratio: slot[`${device}_ratio`] };
}

/** null = accepted, else the refusal text. */
export function bannerProblem(size, width, height, messages) {
    if (!size) {
        return null;
    }

    const values = {
        width: size.width,
        height: size.height,
        actual_width: width,
        actual_height: height,
        ratio: size.ratio,
        double_width: size.width * 2,
        double_height: size.height * 2,
    };

    if (Math.abs(width / height / (size.width / size.height) - 1) > TOLERANCE) {
        return fill(messages.shape, values);
    }

    if (width < size.width || height < size.height) {
        return fill(messages.small, values);
    }

    return null;
}

function readSize(file) {
    return new Promise((resolve) => {
        const url = URL.createObjectURL(file);
        const image = new Image();
        image.onload = () => resolve({ url, width: image.naturalWidth, height: image.naturalHeight });
        image.onerror = () => {
            URL.revokeObjectURL(url);
            resolve(null);
        };
        image.src = url;
    });
}

function render(root) {
    const size = slotSize(root);
    const hint = root.querySelector('[data-banner-hint]');
    const frame = root.querySelector('[data-banner-frame]');

    if (size) {
        hint.textContent = fill(root.dataset.hintTemplate, size);
        frame.style.aspectRatio = `${size.width} / ${size.height}`;
        root.querySelectorAll('[data-banner-ratio]').forEach((element) => {
            element.textContent = size.ratio;
        });
    }
}

function showError(root, message) {
    /* The field's own error line (x-ui::field), also used for the server's 422 message. */
    const error = root.closest('[data-field]')?.querySelector('[data-error-for]');

    if (!error) {
        return;
    }

    error.textContent = message ?? '';
    error.hidden = !message;
    error.closest('[data-field]')?.toggleAttribute('data-invalid', Boolean(message));
    root.querySelector('input[type="file"]').setAttribute('aria-invalid', message ? 'true' : 'false');
}

async function check(root) {
    const input = root.querySelector('input[type="file"]');
    const file = input.files?.[0];
    const preview = root.querySelector('[data-banner-preview]');
    const messages = { shape: root.dataset.msgShape, small: root.dataset.msgSmall, unreadable: root.dataset.msgUnreadable };

    if (!file) {
        return;
    }

    root.dataset.state = 'checking';
    const read = await readSize(file);
    delete root.dataset.state;

    if (!read) {
        input.value = '';
        showError(root, messages.unreadable);
        return;
    }

    const problem = bannerProblem(slotSize(root), read.width, read.height, messages);

    if (problem) {
        URL.revokeObjectURL(read.url);
        input.value = '';
        showError(root, problem);
        root.dispatchEvent(new CustomEvent('banner-image:refused', { bubbles: true, detail: { message: problem } }));
        return;
    }

    showError(root, null);

    if (preview.dataset.objectUrl) {
        URL.revokeObjectURL(preview.dataset.objectUrl);
    }

    preview.dataset.objectUrl = read.url;
    preview.src = read.url;
    preview.hidden = false;
    root.querySelector('[data-banner-empty]')?.setAttribute('hidden', '');
    root.querySelector('[data-banner-legacy]')?.setAttribute('hidden', '');
    root.querySelector('[data-banner-size]').textContent = `${read.width} × ${read.height}`;
}

function init(root) {
    const input = root.querySelector('input[type="file"]');
    const form = root.closest('form');
    const from = root.dataset.bannerSlotFrom;

    input.addEventListener('change', () => check(root));

    if (form && from) {
        form.addEventListener('change', (event) => {
            if (event.target.name !== from) {
                return;
            }

            const map = JSON.parse(root.dataset.bannerSlotMap || '{}');
            root.dataset.bannerSlot = map[event.target.value] ?? root.dataset.bannerSlot;
            render(root);

            /* A message about a refused file of the old slot no longer applies. */
            if (!root.querySelector('input[type="file"]').files?.length) {
                showError(root, null);
            }

            check(root);
        });
    }

    render(root);
}

export function initBannerImages(root = document) {
    root.querySelectorAll('[data-banner-image]:not([data-banner-ready])').forEach((element) => {
        element.dataset.bannerReady = '';
        init(element);
    });
}
