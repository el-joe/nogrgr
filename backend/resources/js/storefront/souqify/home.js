/**
 * Souqify shell + home behaviour:
 *  - "Shop By Categories" mega menu (navbar 1:81340): [data-sq-menu-toggle] opens
 *    [data-sq-mega]; hovering / focusing a category tab shows its sub-categories; Esc and an
 *    outside click close it.
 *  - Market / Fresh hero ([data-sq-hero]): a swiper below lg only; from lg the CSS shows a static split.
 *  - Fresh "Recommended For You" ([data-sq-rec]): aria-busy follows the load-more link while a
 *    page loads (skeleton cards show), then clears (error: the link turns into the retry); after
 *    the last page the end note shows.
 * Rails, other heroes, spotlight sliders, marquee, countdowns and reveals come from core/motion via
 * data-* attributes (no per-theme copies).
 */
import { initAutoMore } from '../catalog/auto-more';
import { prefersReducedMotion } from '../core/motion/utils';

/** Starts the core hero swiper the first time the viewport is below lg; switches it off from lg. */
function initDeckHero(root) {
    const element = root.querySelector('[data-sq-hero]');

    if (!element) {
        return;
    }

    const desktop = window.matchMedia('(min-width: 1024px)');
    let swiper = null;
    let loading = false;

    const sync = async () => {
        if (swiper) {
            if (desktop.matches) {
                swiper.slideTo(0, 0);
                swiper.autoplay.stop();
                swiper.disable();
            } else {
                swiper.enable();
                swiper.update();

                if (!prefersReducedMotion()) {
                    swiper.autoplay.start();
                }
            }

            return;
        }

        if (desktop.matches || loading) {
            return;
        }

        loading = true;
        const { initHero } = await import('../core/motion/hero');
        element.dataset.motionReady = '';
        element.dataset.hero = element.dataset.sqHero;
        swiper = initHero(element);
        /* The core auto-pause may try to resume while the split is showing. */
        swiper.on('autoplayStart', () => desktop.matches && swiper.autoplay.stop());

        if (desktop.matches) {
            sync();
        }
    };

    desktop.addEventListener('change', sync);
    sync();
}

function initMegaMenu(root) {
    const bar = root.querySelector('[data-sq-menu]');
    const toggle = bar?.querySelector('[data-sq-menu-toggle]');
    const mega = bar?.querySelector('[data-sq-mega]');

    if (!toggle || !mega) {
        return;
    }

    const set = (open) => {
        mega.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
    };

    toggle.addEventListener('click', () => set(mega.hidden));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !mega.hidden) {
            set(false);
            toggle.focus();
        }
    });
    document.addEventListener('click', (event) => {
        if (!mega.hidden && !bar.contains(event.target)) {
            set(false);
        }
    });

    const tabs = [...mega.querySelectorAll('[data-sq-mega-tab]')];
    const show = (tab) => {
        tabs.forEach((other) => {
            const active = other === tab;
            other.setAttribute('aria-selected', String(active));
            const panel = document.getElementById(other.getAttribute('aria-controls'));

            if (panel) {
                panel.hidden = !active;
            }
        });
    };

    tabs.forEach((tab) => {
        tab.addEventListener('mouseenter', () => show(tab));
        tab.addEventListener('focus', () => show(tab));
    });
}

function initRecommendedState(root) {
    root.querySelectorAll('[data-sq-rec]').forEach((section) => {
        const link = section.querySelector('[data-load-more]');

        if (!link) {
            return;
        }

        new MutationObserver(() => {
            section.setAttribute('aria-busy', String(link.dataset.busy !== undefined));
        }).observe(link, { attributes: true, attributeFilter: ['data-busy'] });

        /* The load-more row hides with the last page: show the end note instead. */
        const row = link.closest('div');
        const end = section.querySelector('[data-sq-rec-end]');

        if (row && end) {
            new MutationObserver(() => {
                end.hidden = !row.hidden;
            }).observe(row, { attributes: true, attributeFilter: ['hidden'] });
        }
    });
}

/** Struck price of a row that does not fit: it never shrinks below this size (px, client rule). */
const COMPARE_MIN_PX = 9;

/**
 * Every Souqify home deal card (souqify-1..6: rails, flash, Recommended): price, struck price and
 * "% off" chip stay on one row at the Figma sizes. A local price longer than "$149.00" shrinks only
 * the struck price, step by step, never below 9 px; when the row still cannot fit, the row gets
 * [data-sq-price-wrap] and the chip moves to its own line under the price (souqify.css), the struck
 * price then grows back as far as the freed space allows. Rows that fit are left untouched.
 */
function fitPriceRows(root) {
    const sections = root.querySelectorAll('.sq-home');

    if (!sections.length) {
        return;
    }

    const shrink = (compare, cut, base) => {
        const floor = Math.min(base, COMPARE_MIN_PX);
        let size = base;

        while (cut() && size > floor) {
            size = Math.max(floor, size - 0.5);
            compare.style.fontSize = `${size}px`;
        }
    };

    const fit = () => {
        sections.forEach((section) => {
            section.querySelectorAll('.sq-pc:not(.sq-pc-wide) .sq-pc-compare').forEach((compare) => {
                const row = compare.parentElement;
                const cut = () => compare.scrollWidth > compare.clientWidth + 0.5 || row.scrollWidth > row.clientWidth + 0.5;

                compare.style.fontSize = '';
                row.removeAttribute('data-sq-price-wrap');

                const base = parseFloat(getComputedStyle(compare).fontSize);

                shrink(compare, cut, base);

                if (!cut() || !row.querySelector('.sq-chip')) {
                    return;
                }

                row.setAttribute('data-sq-price-wrap', '');
                compare.style.fontSize = '';
                shrink(compare, cut, base);
            });
        });
    };

    let queued = 0;
    const schedule = () => {
        cancelAnimationFrame(queued);
        queued = requestAnimationFrame(fit);
    };

    schedule();
    document.fonts?.ready.then(schedule);
    window.addEventListener('resize', schedule, { passive: true });

    /* Recommended pages loaded on scroll and rails filled later bring new cards. */
    sections.forEach((section) => {
        section.querySelectorAll('#sq-rec-grid, .swiper-wrapper').forEach((grid) => {
            new MutationObserver(schedule).observe(grid, { childList: true });
        });
    });
}

/**
 * Rail slides reveal with their rail (staggered): the shared reveal watches each slide against the
 * viewport, so a slide peeking in at the side edge (under its 15% threshold) stayed blank until the
 * first swipe moved it further in.
 */
function initRailReveal(root) {
    if (!('IntersectionObserver' in window)) {
        return;
    }

    const slides = (swiper) => swiper.querySelectorAll(':scope > .swiper-wrapper > .swiper-slide[data-reveal]:not(.is-revealed)');
    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) {
                    return;
                }

                observer.unobserve(entry.target);
                slides(entry.target).forEach((slide, index) => {
                    slide.style.setProperty('--reveal-delay', `${Math.min(index * 60, 600)}ms`);
                    slide.classList.add('is-revealed');
                });
            });
        },
        { threshold: 0.15, rootMargin: '0px 0px -40px 0px' },
    );

    root.querySelectorAll('.swiper').forEach((swiper) => slides(swiper).length && observer.observe(swiper));
}

export function initSouqifyHome(root = document) {
    initMegaMenu(root);
    initDeckHero(root);
    initAutoMore(root);
    initRecommendedState(root);
    fitPriceRows(root);
    initRailReveal(root);
}
