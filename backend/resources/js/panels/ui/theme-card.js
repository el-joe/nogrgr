/**
 * Theme card preview scroll (x-ui::theme-card, vendor Figma 296:39634).
 *
 * On hover (mouse / pen) and keyboard focus the tall page screenshot inside
 * [data-theme-scroll] slides from its top to its bottom; on leave it eases back.
 * The distance is the rendered image height minus the viewport height, the
 * duration clamp(4 s, imgH / 300 s, 9 s) linear; the return takes 600 ms ease-out.
 * Screenshots shorter than the viewport are contained instead (no scroll).
 * prefers-reduced-motion: the image stays at the top. Delegated on the document,
 * so cards injected later (DataTables, AJAX modals) work without re-init.
 */
const SELECTOR = '[data-theme-scroll]';
const reduceMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function imageOf(viewport) {
    return viewport.querySelector('[data-theme-shot]');
}

function markShort(viewport) {
    const image = imageOf(viewport);

    if (!image || !image.complete || !image.naturalWidth) {
        return;
    }

    const renderedHeight = (image.naturalHeight / image.naturalWidth) * viewport.clientWidth;
    viewport.toggleAttribute('data-short', renderedHeight <= viewport.clientHeight + 1);
}

function scrollDown(viewport) {
    const image = imageOf(viewport);

    if (!image || reduceMotion() || viewport.hasAttribute('data-short')) {
        return;
    }

    const distance = image.offsetHeight - viewport.clientHeight;

    if (distance <= 0) {
        return;
    }

    const seconds = Math.min(9, Math.max(4, image.offsetHeight / 300));
    image.style.transition = `transform ${seconds}s linear`;
    image.style.transform = `translate3d(0, ${-distance}px, 0)`;
    viewport.dataset.scrolling = '';
}

function scrollBack(viewport) {
    const image = imageOf(viewport);

    if (!image || viewport.dataset.scrolling === undefined) {
        return;
    }

    image.style.transition = 'transform 600ms cubic-bezier(0.22, 1, 0.36, 1)';
    image.style.transform = 'translate3d(0, 0, 0)';
    delete viewport.dataset.scrolling;
}

function prepare(root) {
    root.querySelectorAll(SELECTOR).forEach((viewport) => {
        const image = imageOf(viewport);

        if (!image || image.dataset.themeShotBound !== undefined) {
            return;
        }

        image.dataset.themeShotBound = '';
        image.complete ? markShort(viewport) : image.addEventListener('load', () => markShort(viewport), { once: true });
    });
}

let bound = false;

export function initThemeCards(root = document) {
    prepare(root);

    if (bound) {
        return;
    }

    bound = true;

    document.addEventListener('pointerover', (event) => {
        if (event.pointerType === 'touch') {
            return;
        }

        const viewport = event.target.closest?.(SELECTOR);

        if (viewport && !viewport.contains(event.relatedTarget)) {
            prepare(viewport.parentElement ?? document);
            scrollDown(viewport);
        }
    });

    document.addEventListener('pointerout', (event) => {
        const viewport = event.target.closest?.(SELECTOR);

        if (viewport && !viewport.contains(event.relatedTarget)) {
            scrollBack(viewport);
        }
    });

    document.addEventListener('focusin', (event) => {
        const viewport = event.target.closest?.(SELECTOR);

        if (viewport && event.target.matches(':focus-visible')) {
            scrollDown(viewport);
        }
    });

    document.addEventListener('focusout', (event) => {
        const viewport = event.target.closest?.(SELECTOR);

        if (viewport && !viewport.contains(event.relatedTarget)) {
            scrollBack(viewport);
        }
    });

    let resizeTimer;
    window.addEventListener('resize', () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => document.querySelectorAll(SELECTOR).forEach(markShort), 150);
    });
}
