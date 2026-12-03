/**
 * Store name / text logo fit (decision #208), shared by the three storefront families.
 *
 * A store without a logo image shows its name (or its text logo) in the x-sf::logo slot
 * (`.sf-logo-fit`, CSS keeps it to one line inside the logo box's design max width). A
 * name that does not fit is not cut: the font steps down from the theme's design size to
 * a readable minimum (60 % of the design size, never below 14px / 13px on phones), then
 * the name may take a second line (balanced, tight line height), stepping down to the
 * 14px / 13px floor if needed. Only a name that still does not fit is clamped with an ellipsis, and the full
 * name goes to the link's title (its aria-label already carries it).
 *
 * Runs synchronously at boot (before the first paint of the deferred module, so the bar
 * does not jump), again once the web fonts are ready and whenever the logo's container
 * changes size (viewport, drawer opening, sticky / compact header layouts).
 */
const STEP = 0.5;
const TWO_LINE_HEIGHT = 1.1;
/* Arabic glyphs need more room between two lines (and are not clipped by the box). */
const TWO_LINE_HEIGHT_ARABIC = 1.35;
const ARABIC = /[\u0600-\u06FF\u0750-\u077F\u08A0-\u08FF\uFB50-\uFDFF\uFE70-\uFEFF]/;
const SELECTOR = '[data-logo-fit]';

const watched = new WeakMap();
let observer = null;
let pending = new Set();
let frame = 0;

/** The smallest readable size on this screen: 14px, 13px on phones. */
function floorSize() {
    return window.matchMedia('(max-width: 767.98px)').matches ? 13 : 14;
}

/** One line may shrink to 60 % of the design size (never below the floor). */
function minimumFor(design) {
    return Math.min(design, Math.max(floorSize(), Math.round(design * 0.6)));
}

function wide(element) {
    return element.scrollWidth > element.clientWidth + 0.5;
}

/**
 * More than two lines? Counted from the unclamped block height (line boxes), not from
 * scrollHeight: tall script glyphs (Arabic) overflow their line box and would read as a
 * third line.
 */
function tall(element) {
    element.style.setProperty('-webkit-line-clamp', 'unset');
    element.style.display = 'block';
    const style = getComputedStyle(element);
    const height = element.clientHeight - parseFloat(style.paddingTop) - parseFloat(style.paddingBottom);
    const lines = Math.round(height / parseFloat(style.lineHeight));
    element.style.removeProperty('-webkit-line-clamp');
    element.style.removeProperty('display');

    return lines > 2;
}

function contentHeight(box) {
    if (!box) {
        return 0;
    }

    const style = getComputedStyle(box);

    return box.clientHeight - parseFloat(style.paddingTop) - parseFloat(style.paddingBottom);
}

function setSize(element, size) {
    element.style.fontSize = `${size}px`;
}

export function fitLogo(element) {
    const link = element.closest('a');

    element.style.removeProperty('font-size');
    element.style.removeProperty('line-height');
    element.removeAttribute('data-logo-lines');
    link?.removeAttribute('title');

    /* The box clips sideways only (overflow-x: clip, no scroll box), so scrollWidth is
       measured with a temporary hidden overflow; nothing paints in between. */
    element.style.overflow = 'hidden';

    try {
        fitSize(element, link);
    } finally {
        element.style.removeProperty('overflow');
    }
}

function fitSize(element, link) {
    if (!element.isConnected || !element.clientWidth || !wide(element)) {
        return;
    }

    const style = getComputedStyle(element);
    const design = parseFloat(style.fontSize);
    const designLine = parseFloat(style.lineHeight) || design * 1.2;
    const min = minimumFor(design);

    /* 1. One line, smaller: estimate from the overflow ratio, then step down. */
    let size = Math.max(min, Math.floor(((design * element.clientWidth) / element.scrollWidth) * 2) / 2);
    setSize(element, size);

    while (size > min && wide(element)) {
        size = Math.max(min, size - STEP);
        setSize(element, size);
    }

    if (!wide(element)) {
        return;
    }

    /* 2. Two balanced lines, no taller than the design line box (or two minimum lines). */
    const leading = ARABIC.test(element.textContent) ? TWO_LINE_HEIGHT_ARABIC : TWO_LINE_HEIGHT;
    /* Two lines may go down to the floor itself before anything is cut… */
    const floor = Math.min(design, floorSize());
    /* …and never make the bar taller: the row the link sits in keeps its one-line height. */
    const room = Math.max(contentHeight(link?.parentElement) || Infinity, floor * leading * 2);
    element.dataset.logoLines = '2';
    element.style.lineHeight = String(leading); /* beats the size utility's leading */
    const cap = Math.min(room, Math.max(designLine, min * leading * 2));
    size = Math.max(floor, Math.min(design, Math.floor((cap / (leading * 2)) * 2) / 2));
    setSize(element, size);

    while (size > floor && (tall(element) || wide(element))) {
        size = Math.max(floor, size - STEP);
        setSize(element, size);
    }

    /* 3. Last resort: the clamp's ellipsis, full name on hover. */
    if (tall(element) || wide(element)) {
        link?.setAttribute('title', link.getAttribute('aria-label') || element.textContent.trim());
    }
}

function flush() {
    frame = 0;
    const elements = pending;
    pending = new Set();
    elements.forEach(fitLogo);
}

function onResize(entries) {
    entries.forEach((entry) => {
        const record = watched.get(entry.target);

        if (!record) {
            return;
        }

        const width = Math.round(entry.contentRect.width);

        if (width === record.width) {
            return;
        }

        record.width = width;
        record.logos.forEach((logo) => pending.add(logo));
    });

    /* Next frame: re-fitting inside the callback would resize observed boxes in the same pass. */
    if (pending.size && !frame) {
        frame = requestAnimationFrame(flush);
    }
}

/** Fits every store name / text logo under root and keeps it fitted. */
export function initLogoFit(root = document) {
    const logos = [...root.querySelectorAll(`${SELECTOR}:not([data-logo-fit-ready])`)];

    if (!logos.length) {
        return;
    }

    observer ??= typeof ResizeObserver === 'function' ? new ResizeObserver(onResize) : null;

    logos.forEach((logo) => {
        logo.dataset.logoFitReady = '';
        fitLogo(logo);

        /* The logo link's container: its width is what the name has to fit in. */
        const box = logo.closest('a')?.parentElement ?? logo.parentElement;

        if (observer && box) {
            const record = watched.get(box);

            if (record) {
                record.logos.push(logo);
            } else {
                watched.set(box, { width: Math.round(box.getBoundingClientRect().width), logos: [logo] });
                observer.observe(box);
            }
        }
    });

    document.fonts?.ready.then(() => logos.forEach(fitLogo));
}
