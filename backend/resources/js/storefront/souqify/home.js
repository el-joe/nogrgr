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

/** Struck price of a row that does not fit: smallest share of its Figma size it may shrink to. */
const COMPARE_FLOOR = 0.6;

/** Then the row's gaps: smallest share of the Figma 4 (x k) they may shrink to. */
const GAP_FLOOR = 0.25;

/**
 * Souqify Home (v4) Best Seller fan (1:83141) and every Kids (v5) / Style (v6) deal card: price, struck price and "% off" chip stay on one
 * row at the Figma sizes. A local price longer than "$149.00" shrinks only the struck price,
 * step by step down to 60 %, then the row's gaps, before the struck price is ellipsed; the chip
 * never moves under the price.
 */
function fitPriceRows(root) {
    /* v4: the Best Seller fan; v5 (Kids) / v6 (Style): every deal card of the home (Figma price row on all of them). */
    const section = root.querySelector('[data-theme-variant="4"] .sq-home .sq-best-spotlight, [data-theme-variant="5"] .sq-home, [data-theme-variant="6"] .sq-home');

    if (!section) {
        return;
    }

    const fit = () => {
        section.querySelectorAll('.sq-pc:not(.sq-pc-wide) .sq-pc-compare').forEach((compare) => {
            const row = compare.parentElement;
            const cut = () => compare.scrollWidth > compare.clientWidth + 0.5;

            compare.style.fontSize = '';
            row.style.removeProperty('--sqb-gap');

            const base = parseFloat(getComputedStyle(compare).fontSize);
            let size = base;

            while (cut() && size > base * COMPARE_FLOOR) {
                size = Math.max(base * COMPARE_FLOOR, size - 0.5);
                compare.style.fontSize = `${size}px`;
            }

            const gap = parseFloat(getComputedStyle(row).columnGap) || 0;
            let space = gap;

            while (cut() && space > gap * GAP_FLOOR) {
                space = Math.max(gap * GAP_FLOOR, space - 0.5);
                row.style.setProperty('--sqb-gap', `${space}px`);
            }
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

    /* Recommended pages loaded on scroll bring new cards. */
    const grid = section.querySelector('#sq-rec-grid');

    if (grid) {
        new MutationObserver(schedule).observe(grid, { childList: true });
    }
}

export function initSouqifyHome(root = document) {
    initMegaMenu(root);
    initDeckHero(root);
    initAutoMore(root);
    initRecommendedState(root);
    fitPriceRows(root);
}
