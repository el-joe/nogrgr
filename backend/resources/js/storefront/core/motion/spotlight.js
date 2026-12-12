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
     * Figma fan (Souqify Home Best Seller 1:83141 / m 1:79224, Kids 1:83928 / m 1:79657): when set,
     * the card `d` slots after the spotlight sits exactly where the Figma frame draws it —
     * `[x, y, scale, rotate?, z?]` per slot (rotate in degrees, mirrored in RTL; z = stacking),
     * x / y in first-card widths from its top-start corner — linear between slots while dragging.
     * Cards past the last slot wait under it, cards before the spotlight slide out at full size;
     * no fading. `fit` scales the whole fan so it ends `endGap` px before the viewport edge
     * (never above `maxFit`). null = the scale / tuck maths below (Elora, other Souqify fans).
     */
    slots: null,
    /*
     * Figma row (Elora Bloom Best Seller): [[centre distance in card widths, scale], ...] by |distance|
     * from the spotlight — cards sit symmetrically on both sides, centred vertically. `initial` = slide
     * that starts as the spotlight; `mobileMax` = widest viewport that takes the `mobile` override.
     */
    seats: null,
    initial: 0,
    mobileMax: 1023,
    hideQueued: false,
    endGap: 30,
    maxFit: 1,
};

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

/** The config for the current viewport: `tablet` (768-1023px) or else `mobile` (≤ 1023px) overrides the desktop values. */
function active(config) {
    if (config.tablet && window.matchMedia(`(min-width: 768px) and (max-width: ${config.mobileMax}px)`).matches) {
        return { ...config, ...config.tablet };
    }

    return config.mobile && window.matchMedia(`(max-width: ${config.mobileMax}px)`).matches ? { ...config, ...config.mobile } : config;
}

/**
 * [x, y, scale, rotate, z] of a card `distance` slots after the spotlight (fractional while
 * dragging). Slots may omit rotate (0°) and z (stacking falls back to "first on top"); cards
 * before the spotlight slide out from the first slot. z is taken from the nearest slot.
 */
function slotAt(slots, distance) {
    const full = (slot) => [slot[0], slot[1], slot[2], slot[3] ?? 0, slot[4] ?? null];

    if (distance <= 0) {
        const [x, y, scale, rotate, z] = full(slots[0]);

        return [x + distance, y, scale, rotate, z];
    }

    const last = slots.length - 1;

    if (distance >= last) {
        return full(slots[last]);
    }

    const whole = Math.floor(distance);
    const part = distance - whole;
    const [from, to] = [full(slots[whole]), full(slots[whole + 1])];

    return [...from.slice(0, 4).map((value, index) => value + (to[index] - value) * part), part < 0.5 ? from[4] : to[4]];
}

/** Share of the Figma size the fan is drawn at: its end stays `endGap` px before the viewport edge. */
function fitOf(swiper, config) {
    const width = swiper.slides[0]?.offsetWidth || 1;
    const rect = swiper.el.getBoundingClientRect();
    const page = document.documentElement;
    const start = page.getBoundingClientRect().left;
    const room = swiper.rtlTranslate ? rect.right - start : start + page.clientWidth - rect.left;
    const extent = Math.max(...config.slots.map(([x, , scale]) => x + scale)) * width;

    return Math.min(config.maxFit, Math.max(0.4, (room - config.endGap) / extent));
}

function renderSlots(swiper, config) {
    const end = swiper.rtlTranslate ? -1 : 1;
    const spot = position(swiper);
    const fit = fitOf(swiper, config);
    let height = 0;

    swiper.slides.forEach((slide, index) => {
        const distance = index - spot;
        const [x, y, scale, rotate, z] = slotAt(config.slots, distance);
        const width = slide.offsetWidth;
        const card = slide.firstElementChild ?? slide;

        height = Math.max(height, card.offsetHeight);
        /* A tilted card turns about its own centre (the scale origin is its top-start corner). */
        const turn = rotate ? ` translate(${(end * card.offsetWidth) / 2}px, ${card.offsetHeight / 2}px) rotate(${rotate * end}deg) translate(${(-end * card.offsetWidth) / 2}px, ${-card.offsetHeight / 2}px)` : '';
        card.style.transform = `translate3d(${(x * fit - distance) * width * end}px, ${y * width * fit}px, 0) scale(${scale * fit})${turn}`;
        /* hideQueued: cards waiting under the last slot are not drawn (their shadows would pile up). */
        card.style.opacity = config.hideQueued ? String(Math.max(0, Math.min(1, config.slots.length - distance))) : '';
        /* A Figma z per slot (groups whose middle card is on top); else the first card is on top. */
        slide.style.zIndex = String(z !== null && distance > -1 && distance < config.slots.length ? 100 + z : 100 - Math.round(distance * 10));
        slide.dataset.spotlight = Math.abs(distance) < 0.5 ? 'active' : Math.abs(distance) < 1.5 ? 'near' : 'far';
    });

    /* The slides keep the Figma size for Swiper; a smaller fan gives the space below back. */
    swiper.el.style.marginBottom = `${-(1 - fit) * height}px`;
}

function renderSeats(swiper, config) {
    const end = swiper.rtlTranslate ? -1 : 1;
    const spot = position(swiper);
    const last = config.seats.length - 1;

    /* A fan that is display:none (the other breakpoint's copy) has no size yet: nothing to place. */
    if (!Number.isFinite(spot)) {
        return;
    }

    swiper.slides.forEach((slide, index) => {
        const distance = index - spot;
        const near = Math.abs(distance);
        const whole = Math.min(Math.floor(near), last - 1);
        const part = Math.min(near - whole, 1);
        const [from, to] = [config.seats[whole], config.seats[whole + 1]];
        const [centre, scale] = [from[0] + (to[0] - from[0]) * part, from[1] + (to[1] - from[1]) * part];
        const card = slide.firstElementChild ?? slide;

        card.style.transform = `translate3d(${Math.sign(distance) * (centre - near) * end * 100}%, 0, 0) scale(${scale})`;
        /* Cards past the last seat wait under it and fade out. */
        card.style.opacity = String(Math.max(0, Math.min(1, 1 - (near - last) / 0.6)));
        slide.style.zIndex = String(100 - Math.round(near * 10));
        slide.dataset.spotlight = near < 0.5 ? 'active' : near < 1.5 ? 'near' : 'far';
    });
}

function render(swiper, base) {
    const config = active(base);

    if (config.seats) {
        renderSeats(swiper, config);

        return;
    }

    if (config.slots) {
        renderSlots(swiper, config);

        return;
    }

    const rtl = swiper.rtlTranslate ? -1 : 1;
    const spot = position(swiper);

    swiper.slides.forEach((slide, index) => {
        /* Swiper sign convention: 0 = spotlight, negative = after it, positive = before it. */
        const progress = spot - index;
        /* Left layout: only cards after the spotlight shrink; cards before it fade out. */
        const distance = config.layout === 'left' ? Math.max(progress * -1, 0) + Math.max(progress, 0) * 3 : Math.abs(progress);
        const scale = Math.max(config.minScale, config.maxScale - distance * config.step);
        /* Swiper progress: 0 = active, negative = after it, positive = before it. Cards tuck toward the spotlight. */
        const tuck = Math.sign(progress) * rtl * Math.min(distance, config.cap) * config.overlap * 100;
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
        initialSlide: config.initial,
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

    if (config.slots) {
        /* The fan is sized to the viewport (fitOf); its own box keeps the Figma width, so Swiper sees no resize. */
        window.addEventListener('resize', () => render(swiper, config), { passive: true });
        bindPages(element, swiper, config.loop);
    } else {
        bindDots(element, swiper);
    }

    bindTaps(element);

    return bindKeys(swiper);
}

/**
 * A tap opens the card that was drawn under the finger. The cards overlap and move while they
 * settle, and a phone resolves the click after touchend (Chrome's touch adjustment snaps it to the
 * nearest link box, often the name link of a card tucked behind), so the click can land on another
 * card's link. The pointerdown target is exact: a click that ended up in another slide is sent to
 * the pressed card's product link. Drags never get here (Swiper cancels their click first).
 */
function bindTaps(element) {
    let pressed = null;

    element.addEventListener('pointerdown', (event) => {
        pressed = event.target.closest?.('.swiper-slide') ?? null;
    }, true);

    element.addEventListener('click', (event) => {
        const slide = pressed;
        pressed = null;

        if (!slide || event.defaultPrevented || slide.contains(event.target)) {
            return;
        }

        const link = slide.querySelector('a.sf-card-link[href]') ?? slide.querySelector('a[href]');

        if (link) {
            event.preventDefault();
            event.stopPropagation();
            link.click();
        }
    }, true);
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

/**
 * Dots of the Figma fan: one per position the spotlight can take (each slide when looping,
 * otherwise each snap), up to 5, clickable; loop-aware (realIndex / slideToLoop).
 */
function bindPages(element, swiper, loop) {
    const holder = element.parentElement?.querySelector('[data-spotlight-dots]');

    if (!holder) {
        return;
    }

    const build = () => {
        const count = Math.min(loop ? swiper.slides.length : swiper.snapGrid.length, 5);

        if (count < 2) {
            holder.replaceChildren();

            return;
        }

        holder.replaceChildren(...Array.from({ length: count }, (_, index) => {
            const dot = document.createElement('button');
            dot.type = 'button';
            dot.className = 'noir-fan-dot';
            dot.setAttribute('aria-label', String(index + 1));
            dot.addEventListener('click', () => (loop ? swiper.slideToLoop(index) : swiper.slideTo(index)));

            return dot;
        }));
        sync();
    };

    const sync = () => {
        const dots = holder.querySelectorAll('.noir-fan-dot');
        const current = Math.min(loop ? swiper.realIndex : swiper.snapIndex, dots.length - 1);
        dots.forEach((dot, index) => dot.toggleAttribute('data-active', index === current));
    };

    swiper.on('slideChange', sync);
    swiper.on('snapGridLengthChange', build);
    build();
}
