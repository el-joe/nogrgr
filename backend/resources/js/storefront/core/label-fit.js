/**
 * Product label chip fit (decision #175, storefront shell spec section 6, QA-DEC-001).
 *
 * The chip sits at the bottom-start corner of a card photo and must never cover a card
 * control. The controls at the bottom end (cart / quick-add button, a heart drawn low)
 * differ per family, variant and card size — and scale with the card — so the space
 * they take is measured: the chip's max width becomes "photo − its start inset − the
 * controls in its row − 4px". CSS (`.sf-plabel`) keeps a static fallback until this runs.
 * A chip that cannot keep at least MIN_WIDTH is hidden rather than drawn over a control.
 * Offsets (not client rects) are used, so reveal / swipe transforms do not skew the fit.
 */
const GAP = 4;
const MIN_WIDTH = 36;
const CONTROLS = 'button, a[role="button"], [data-favorite], [data-add-to-cart], [data-variant-picker]';

let observer = null;

/** Box of an element inside the photo, in the photo's own coordinates. */
function boxIn(element, media) {
    if (element.offsetParent === media) {
        return { left: element.offsetLeft, top: element.offsetTop, width: element.offsetWidth, height: element.offsetHeight };
    }

    const outer = media.getBoundingClientRect();
    const inner = element.getBoundingClientRect();

    return { left: inner.left - outer.left, top: inner.top - outer.top, width: inner.width, height: inner.height };
}

function fit(label) {
    const media = label.offsetParent;

    if (!media || !media.clientWidth) {
        return;
    }

    label.style.removeProperty('max-width');
    label.style.removeProperty('visibility');

    const width = media.clientWidth;
    const rtl = getComputedStyle(label).direction === 'rtl';
    const chip = { left: label.offsetLeft, top: label.offsetTop, width: label.offsetWidth, height: label.offsetHeight };
    const startInset = rtl ? width - (chip.left + chip.width) : chip.left;
    let reserve = 0;

    media.querySelectorAll(CONTROLS).forEach((control) => {
        if (label.contains(control) || !control.offsetWidth || !control.offsetHeight) {
            return;
        }

        const box = boxIn(control, media);

        /* Only controls that share the chip's row (with a small margin) can collide with it. */
        if (box.top + box.height <= chip.top - GAP || box.top >= chip.top + chip.height + GAP) {
            return;
        }

        reserve = Math.max(reserve, rtl ? box.left + box.width : width - box.left);
    });

    if (reserve === 0) {
        return;
    }

    const room = Math.floor(width - startInset - reserve - GAP);

    if (room >= chip.width) {
        return;
    }

    if (room < MIN_WIDTH) {
        label.style.visibility = 'hidden';
        return;
    }

    label.style.maxWidth = `${room}px`;
}

function fitIn(media) {
    media.querySelectorAll('.sf-plabel-card').forEach(fit);
}

/** Fits every card label under root and keeps it fitted when its photo resizes. */
export function initLabelFit(root = document) {
    const labels = [...root.querySelectorAll('.sf-plabel-card:not([data-label-fit])')];

    if (!labels.length) {
        return;
    }

    observer ??= typeof ResizeObserver === 'function' ? new ResizeObserver((entries) => entries.forEach((entry) => fitIn(entry.target))) : null;

    labels.forEach((label) => {
        label.dataset.labelFit = '';
        const media = label.offsetParent ?? label.parentElement;

        if (observer && media) {
            observer.observe(media);
        } else {
            fit(label);
        }
    });

    /* Late layout (web fonts, lazy images) can still move a control; fit once more. */
    document.fonts?.ready.then(() => labels.forEach(fit));
}
