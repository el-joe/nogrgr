/**
 * Ad Studio result player (design 345:12658): the rendered MP4 in its frame with custom
 * controls — play / pause, scrub, time, mute — keyboard Space / ← / → when the player has
 * focus. Controls keep media order (LTR timeline) in RTL. Without an MP4 (server without
 * ffmpeg) the scenes play as a slideshow with the voice track; an image ad shows its
 * banners as a swipeable strip (touch + mouse drag, scroll-snap). Reduced motion: no
 * autoplay of the slideshow.
 */

const ASPECTS = { '9:16': 'ads-aspect-9x16', '1:1': 'ads-aspect-1x1', '16:9': 'ads-aspect-16x9', '4:5': 'ads-aspect-4x5' };
const reduced = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const clock = (seconds) => {
    const value = Math.max(0, Math.floor(Number.isFinite(seconds) ? seconds : 0));

    return `${Math.floor(value / 60)}:${String(value % 60).padStart(2, '0')}`;
};

/** Pointer drag scrolling for a scroll-snap strip (mouse / pen; touch scrolls natively). */
export function dragScroll(strip) {
    let start = null;

    strip.addEventListener('pointerdown', (event) => {
        if (event.pointerType === 'touch' || event.button !== 0) {
            return;
        }

        start = { x: event.clientX, left: strip.scrollLeft, moved: false };
        strip.setPointerCapture(event.pointerId);
        strip.dataset.dragging = '';
    });

    strip.addEventListener('pointermove', (event) => {
        if (!start) {
            return;
        }

        const delta = event.clientX - start.x;
        start.moved ||= Math.abs(delta) > 4;
        strip.scrollLeft = start.left - delta;
    });

    const end = (event) => {
        if (!start) {
            return;
        }

        strip.releasePointerCapture?.(event.pointerId);
        delete strip.dataset.dragging;
        start = null;
    };

    strip.addEventListener('pointerup', end);
    strip.addEventListener('pointercancel', end);
}

export function createPlayer(root) {
    const frame = root.querySelector('[data-ads-player]');
    const video = root.querySelector('[data-ads-video]');
    const slides = root.querySelector('[data-ads-slides]');
    const controls = root.querySelector('[data-ads-controls]');
    const play = root.querySelector('[data-ads-play]');
    const seek = root.querySelector('[data-ads-seek]');
    const time = root.querySelector('[data-ads-time]');
    const mute = root.querySelector('[data-ads-mute]');
    let audio = null;
    let timer = null;
    let slideshow = null;

    const media = () => (video.hidden ? audio : video);

    const sync = () => {
        const current = media();
        const playing = current ? !current.paused : slideshow?.playing;
        frame.dataset.playing = playing ? 'true' : 'false';
        play.setAttribute('aria-label', playing ? play.dataset.labelPause : play.dataset.labelPlay);

        const duration = current?.duration || slideshow?.duration || 0;
        const position = current?.currentTime ?? slideshow?.position ?? 0;
        time.textContent = `${clock(position)} / ${clock(duration)}`;
        seek.value = duration ? String(Math.round((position / duration) * 1000)) : '0';
        seek.style.setProperty('--ads-seek', `${duration ? (position / duration) * 100 : 0}%`);

        const muted = current?.muted ?? false;
        mute.setAttribute('aria-label', muted ? mute.dataset.labelUnmute : mute.dataset.labelMute);
        mute.dataset.muted = muted ? 'true' : 'false';
    };

    const toggle = () => {
        const current = media();

        if (current) {
            current.paused ? current.play().catch(() => {}) : current.pause();
        }

        if (slideshow) {
            slideshow.playing = !slideshow.playing;
        }

        sync();
    };

    const jump = (seconds) => {
        const current = media();

        if (current?.duration) {
            current.currentTime = Math.min(current.duration, Math.max(0, current.currentTime + seconds));
        }

        sync();
    };

    play.addEventListener('click', toggle);
    mute.addEventListener('click', () => {
        const current = media();

        if (current) {
            current.muted = !current.muted;
        }

        sync();
    });
    seek.addEventListener('input', () => {
        const current = media();
        const duration = current?.duration || 0;

        if (current && duration) {
            current.currentTime = (Number(seek.value) / 1000) * duration;
        }

        sync();
    });
    frame.addEventListener('keydown', (event) => {
        if (event.target.closest('input, button') && event.target !== frame) {
            return;
        }

        if (event.key === ' ' || event.key === 'Spacebar') {
            event.preventDefault();
            toggle();
        } else if (event.key === 'ArrowLeft') {
            event.preventDefault();
            jump(-5);
        } else if (event.key === 'ArrowRight') {
            event.preventDefault();
            jump(5);
        }
    });
    ['play', 'pause', 'timeupdate', 'loadedmetadata', 'volumechange', 'ended'].forEach((name) => video.addEventListener(name, sync));

    const stop = () => {
        window.clearInterval(timer);
        timer = null;
        slideshow = null;
        video.pause();
        audio?.pause();
        audio = null;
    };

    return {
        /** Shows one ad: MP4, slideshow (frames + voice) or image banners. */
        load(ad, texts = {}) {
            stop();
            frame.className = `ads-player ${ASPECTS[ad.format === 'image' ? '4:5' : ad.aspect] || 'ads-aspect-9x16'}`;
            slides.replaceChildren();
            slides.hidden = true;
            video.hidden = true;
            controls.hidden = false;
            video.removeAttribute('src');

            if (ad.format === 'image') {
                controls.hidden = true;
                slides.hidden = false;
                slides.className = 'ads-slides ads-strip';
                (ad.frames || []).forEach((url, index) => {
                    const figure = document.createElement('figure');
                    figure.className = 'ads-strip-item';
                    const image = document.createElement('img');
                    image.src = url;
                    image.alt = (texts.banner || '').replace(':aspect', ['1:1', '4:5', '9:16'][index] || '');
                    image.className = 'size-full object-contain';
                    image.draggable = false;
                    figure.append(image);
                    slides.append(figure);
                });

                if (!slides.dataset.drag) {
                    slides.dataset.drag = '';
                    dragScroll(slides);
                }

                return;
            }

            if (ad.video_url) {
                video.hidden = false;
                video.src = ad.video_url;
                video.poster = ad.poster_url || '';
                sync();

                return;
            }

            // Slideshow fallback: scenes cross-fade over the voice track.
            slides.hidden = false;
            slides.className = 'ads-slides';
            const figures = (ad.frames || []).map((url) => {
                const figure = document.createElement('figure');
                figure.className = 'ads-slide';
                const image = document.createElement('img');
                image.src = url;
                image.alt = '';
                image.className = 'size-full object-contain';
                figure.append(image);
                slides.append(figure);

                return figure;
            });

            if (ad.audio_url) {
                audio = new Audio(ad.audio_url);
                ['play', 'pause', 'timeupdate', 'loadedmetadata', 'volumechange', 'ended'].forEach((name) => audio.addEventListener(name, sync));
            }

            slideshow = { playing: !reduced() && !audio, position: 0, duration: ad.duration || 15 };
            figures[0]?.setAttribute('data-active', '');
            const step = (slideshow.duration * 1000) / Math.max(1, figures.length);
            let current = 0;
            timer = window.setInterval(() => {
                if (!frame.isConnected) {
                    stop();

                    return;
                }

                if (!(audio ? !audio.paused : slideshow?.playing)) {
                    return;
                }

                figures[current]?.removeAttribute('data-active');
                current = (current + 1) % Math.max(1, figures.length);
                figures[current]?.setAttribute('data-active', '');

                if (slideshow && !audio) {
                    slideshow.position = (slideshow.position + step / 1000) % slideshow.duration;
                    sync();
                }
            }, step);
            sync();
        },
        stop,
    };
}
