/**
 * Vendor panel product rails (.vnd-rail) on Swiper (docs/plan/07-motion-guidelines.md §2):
 * touch swipe on phones, mouse drag (grab cursor) and trackpad / Shift+wheel on desktop
 * without hijacking vertical scroll, ← → keys while focused, RTL from <html dir>, clicks
 * suppressed after a drag, rubber-band ends. The server renders `.vnd-rail` with its
 * cards as direct children (a plain scroll row without JS); this module wraps them into
 * the Swiper markup. Cards toggled with [hidden] (e.g. the ads country filter) resize
 * the rail.
 */
import Swiper from 'swiper';
import { A11y, FreeMode, Keyboard, Mousewheel } from 'swiper/modules';
import 'swiper/css';
import 'swiper/css/free-mode';
import { t } from '../../core/i18n.js';

const reduced = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

function prepare(rail) {
    const wrapper = document.createElement('div');
    wrapper.className = 'swiper-wrapper';
    [...rail.children].forEach((child) => {
        child.classList.add('swiper-slide');
        wrapper.appendChild(child);
    });
    rail.appendChild(wrapper);
    rail.classList.add('swiper');

    return wrapper;
}

export function initRails(root = document) {
    root.querySelectorAll('.vnd-rail:not(.swiper)').forEach((rail) => {
        if (rail.children.length === 0) {
            return;
        }

        const wrapper = prepare(rail);
        const swiper = new Swiper(rail, {
            modules: [A11y, FreeMode, Keyboard, Mousewheel],
            slidesPerView: 'auto',
            spaceBetween: 12,
            breakpoints: { 1024: { spaceBetween: 24 } },
            speed: reduced() ? 0 : 600,
            grabCursor: true,
            simulateTouch: true,
            threshold: 6,
            touchAngle: 35,
            touchStartPreventDefault: false,
            preventClicks: true,
            preventClicksPropagation: true,
            resistanceRatio: 0.6,
            watchOverflow: true,
            noSwipingSelector: 'input, select, textarea, .select2-container',
            freeMode: { enabled: true, sticky: true, momentumRatio: 0.6, momentumBounceRatio: 0.4 },
            mousewheel: { forceToAxis: true, sensitivity: 0.8, releaseOnEdges: true, thresholdDelta: 8 },
            keyboard: { enabled: true, onlyInViewport: true, pageUpDown: false },
            a11y: {
                enabled: true,
                prevSlideMessage: t('motion.prev_slide'),
                nextSlideMessage: t('motion.next_slide'),
                firstSlideMessage: t('motion.first_slide'),
                lastSlideMessage: t('motion.last_slide'),
                slideLabelMessage: t('motion.slide_label'),
                containerRoleDescriptionMessage: t('motion.carousel'),
                itemRoleDescriptionMessage: t('motion.slide'),
            },
            on: {
                touchStart: (instance) => instance.el.classList.add('is-dragging'),
                touchEnd: (instance) => instance.el.classList.remove('is-dragging'),
            },
        });

        new MutationObserver(() => swiper.update()).observe(wrapper, { attributes: true, attributeFilter: ['hidden'], subtree: true, childList: true });
    });
}
