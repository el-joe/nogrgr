/**
 * Spotlight carousel (old-system-docs/home-pages-custom-sliders.md), used only where
 * Figma shows the custom card-fan / coverflow slider (e.g. Elora 1:30232).
 *
 *   <div class="swiper mo-spotlight" data-spotlight='{"layout":"center"}'>   layout: center | left, optional tilt (deg)
 *
 * Every frame (also while dragging) each card's transform is computed from its
 * continuous distance to the active position: scale, translateX (cards tuck behind
 * the spotlight), translateZ depth, opacity and z-index — transform/opacity only,
 * no layout work. Swiper still provides drag, wheel, keyboard, loop and RTL.
 */
import { Swiper, modules, baseOptions, bindKeys } from './swiper';
import { options, prefersReducedMotion } from './utils';

const DEFAULTS = {
    layout: 'center',
    loop: true,
    maxScale: 1,
    minScale: 0.62,
    step: 0.16,
    overlap: 0.22,
    depth: 120,
    fade: 0.18,
    perspective: 1200,
    /* Degrees a card next to the spotlight leans away from it (0 = flat; Souqify card fan). */
    tilt: 0,
    /* Cards further than this from the spotlight stop tucking further (Noir fan: 6). */
    cap: 4,
    /*
     * Left layout only: when set, every card after the spotlight starts this share of a card
     * width before the end of the (scaled) card in front of it, so the overlap stays the same
     * however small the cards get (v4 Best Seller 1:83141; the fixed tuck opened a gap once the
     * cards shrank, QA-SQH-004). null = the fixed `overlap` tuck.
     */
    chain: null,
};

/** Scale of a card `distance` slots after the spotlight. */
function scaleAt(config, distance) {
    return Math.max(config.minScale, config.maxScale - distance * config.step);
}

/**
 * Start of a card `distance` slots after the spotlight, in card widths, when each card sits
 * `chain` card widths under the one in front: the sum of the scaled widths before it (linear
 * between whole slots, so dragging stays smooth) minus the overlaps.
 */
function chainedStart(config, distance) {
    const whole = Math.floor(distance);
    let start = 0;

    for (let index = 0; index < whole; index += 1) {
        start += scaleAt(config, index) - config.chain;
    }

    return start + (distance - whole) * (scaleAt(config, whole) - config.chain);
}

/**
 * Continuous position of the spotlight (slide index, fractional while dragging) from the
 * translate and the snap grid. Swiper's own slide.progress is measured from the physical
 * left edge in RTL (slides wider than the container start past it), which puts the
 * spotlight on the wrong card in Arabic; the snap grid is direction-neutral.
 */
function position(swiper) {
    const grid = swiper.snapGrid ?? [];
    const travelled = swiper.rtlTranslate ? swiper.translate : -swiper.translate;

    if (grid.length < 2) {
        return 0;
    }

    for (let index = 0; index < grid.length - 1; index += 1) {
        if (travelled <= grid[index + 1]) {
            return index + (travelled - grid[index]) / (grid[index + 1] - grid[index] || 1);
        }
    }

    const last = grid.length - 1;

    return last + (travelled - grid[last]) / (grid[last] - grid[last - 1] || 1);
}

/** The config for the current viewport: `mobile` (≤ 1023px) overrides the desktop values. */
function active(config) {
    return config.mobile && window.matchMedia('(max-width: 1023px)').matches ? { ...config, ...config.mobile } : config;
}

function render(swiper, base) {
    const config = active(base);
    const rtl = swiper.rtlTranslate ? -1 : 1;
    const spot = position(swiper);

    swiper.slides.forEach((slide, index) => {
        /* Swiper sign convention: 0 = spotlight, negative = after it, positive = before it. */
        const progress = spot - index;
        /* Left layout: only cards after the spotlight shrink; cards before it fade out. */
        const distance = config.layout === 'left' ? Math.max(progress * -1, 0) + Math.max(progress, 0) * 3 : Math.abs(progress);
        const scale = scaleAt(config, distance);
        /* Swiper progress: 0 = active, negative = after it, positive = before it. Cards tuck toward the spotlight. */
        const chained = config.layout === 'left' && config.chain !== null && progress < 0;
        const tuck = chained
            ? -rtl * (distance - chainedStart(config, distance)) * 100
            : Math.sign(progress) * rtl * Math.min(distance, config.cap) * config.overlap * 100;
        const opacity = config.layout === 'left' && progress > 0 ? Math.max(0, 1 - progress * 1.5) : Math.max(0.25, 1 - Math.max(distance - 1, 0) * config.fade);
        const card = slide.firstElementChild ?? slide;

        const tilt = config.tilt ? Math.max(-2, Math.min(2, progress)) * -config.tilt * rtl : 0;

        card.style.transform = `translate3d(${tuck}%, 0, ${-distance * config.depth}px) scale(${scale})${tilt ? ` rotate(${tilt}deg)` : ''}`;
        card.style.opacity = String(opacity);
        slide.style.zIndex = String(100 - Math.round(distance * 10));
        slide.dataset.spotlight = distance < 0.5 ? 'active' : distance < 1.5 ? 'near' : 'far';
    });
}

export function initSpotlight(element) {
    const config = options(element, 'spotlight', DEFAULTS);
    const base = baseOptions(element);
    const reduce = prefersReducedMotion();

    element.classList.add(`mo-spotlight-${config.layout === 'left' ? 'left' : 'center'}`);
    element.style.setProperty('--spotlight-perspective', `${config.perspective}px`);

    const swiper = new Swiper(element, {
        ...base,
        modules: base.modules,
        loop: config.loop,
        centeredSlides: config.layout !== 'left',
        slidesPerView: 'auto',
        spaceBetween: 0,
        slideToClickedSlide: true,
        watchSlidesProgress: true,
        virtualTranslate: false,
        speed: reduce ? 0 : base.speed,
        on: {
            progress: (instance) => render(instance, config),
            setTranslate: (instance) => render(instance, config),
            init: (instance) => render(instance, config),
            resize: (instance) => render(instance, config),
            setTransition(instance, duration) {
                instance.slides.forEach((slide) => {
                    const card = slide.firstElementChild ?? slide;
                    card.style.transitionDuration = `${duration}ms`;
                });
            },
        },
    });

    bindDots(element, swiper);

    return bindKeys(swiper);
}

/** Optional dots ([data-spotlight-dots] next to the slider): one per card, up to 5, clickable. */
function bindDots(element, swiper) {
    const holder = element.parentElement?.querySelector('[data-spotlight-dots]');

    if (!holder) {
        return;
    }

    const count = Math.min(swiper.slides.length, 5);
    holder.replaceChildren(...Array.from({ length: count }, (_, index) => {
        const dot = document.createElement('button');
        dot.type = 'button';
        dot.className = 'noir-fan-dot';
        dot.setAttribute('aria-label', String(index + 1));
        dot.addEventListener('click', () => swiper.slideTo(index));

        return dot;
    }));

    const sync = () => holder.querySelectorAll('.noir-fan-dot').forEach((dot, index) => dot.toggleAttribute('data-active', index === Math.min(swiper.activeIndex, count - 1)));
    swiper.on('slideChange', sync);
    sync();
}
