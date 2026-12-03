/**
 * AI Advertising Studio + ad previews (VEN-009e dashboard widget, Advertising Library).
 * Booted on any vendor page that renders the studio modal [data-ad-studio], an ad
 * preview trigger [data-ad-preview] or the library.
 *  - [data-ad-studio-open] (data-product-id) opens the "Create your Ad" modal (design
 *    345:11453, decision #219 — ./ad-studio/studio.js); without a product it shows the
 *    product picker;
 *  - library rows being generated reload the table live; widget country filter.
 */
import { http } from '../../core/http';
import { notify } from '../../core/notify';
import { openOverlay } from '../core.js';
import { subscribePrivate } from '../realtime-channel';
import { initStudioModal, openStudio } from './ad-studio/studio.js';


let booted = false;

/* Quiet in-place reload of the Advertising Library table (when on the page). */
function reloadLibrary() {
    document.getElementById('ad-library')?.closest('[data-datatable-card]')?.dispatchEvent(new CustomEvent('datatable:reload', { detail: { keepPage: true, quiet: true } }));
}
let config = null;
let subscribed = false;
const listeners = new Set();

function readConfig() {
    const island = document.querySelector('script[data-ad-studio-config]');

    if (!island) {
        return null;
    }

    try {
        return JSON.parse(island.textContent || '{}');
    } catch {
        return null;
    }
}

function liveSubscribe(live) {
    if (subscribed || !live?.realtime) {
        return;
    }

    subscribed = true;
    subscribePrivate(live.realtime, (data) => listeners.forEach((listener) => listener(data)));
}

const copyText = async (text) => {
    try {
        await navigator.clipboard.writeText(text);

        return true;
    } catch {
        return false;
    }
};

/* Player: MP4 (contain, controls) or animated slideshow of the scenes + voice-over track. */
function renderPlayer(container, ad, texts) {
    container.replaceChildren();
    container.className = `ads-player ${ad.aspect_class || 'aspect-[9/16]'}`;
    window.clearInterval(container.__slideTimer);

    if (ad.video_url) {
        const video = document.createElement('video');
        video.src = ad.video_url;
        video.controls = true;
        video.playsInline = true;
        video.preload = 'metadata';

        if (ad.poster_url) {
            video.poster = ad.poster_url;
        }

        container.append(video);

        return;
    }

    const slides = (ad.frames || []).map((url, index) => {
        const slide = document.createElement('figure');
        slide.className = 'ads-slide';
        const image = document.createElement('img');
        image.src = url;
        image.alt = (texts?.scene || '').replace('__N__', String(index + 1));
        slide.append(image);

        if (ad.captions?.[index]) {
            const caption = document.createElement('figcaption');
            caption.className = 'ads-slide-caption';
            caption.textContent = ad.captions[index];
            slide.append(caption);
        }

        container.append(slide);

        return slide;
    });

    if (slides.length) {
        let current = 0;
        slides[0].dataset.active = '';
        const step = Math.max(2000, ((ad.duration || 15) * 1000) / slides.length);
        container.__slideTimer = window.setInterval(() => {
            if (!container.isConnected) {
                window.clearInterval(container.__slideTimer);

                return;
            }

            delete slides[current].dataset.active;
            current = (current + 1) % slides.length;
            slides[current].dataset.active = '';
        }, step);
    }

    if (ad.audio_url) {
        const audio = document.createElement('audio');
        audio.src = ad.audio_url;
        audio.controls = true;
        audio.className = 'absolute inset-x-3 bottom-3 z-[1] w-[calc(100%-1.5rem)]';
        container.append(audio);
    }
}

function fillDetails(root, ad, texts) {
    renderPlayer(root.querySelector('[data-ad-player]'), ad, texts);
    root.querySelector('[data-ad-result-headline]').textContent = ad.headline || ad.product || '';
    root.querySelector('[data-ad-result-hook]').textContent = ad.hook || '';
    root.querySelector('[data-ad-result-text]').textContent = ad.text || '';
    root.querySelector('[data-ad-slideshow-note]').hidden = ad.output !== 'slideshow';

    const download = root.querySelector('[data-ad-download]');
    download.href = ad.urls?.download || '#';
    download.hidden = !ad.urls?.download;

    const copy = root.querySelector('[data-ad-copy]');
    copy.onclick = async () => {
        if (await copyText(ad.text || '')) {
            notify.success(texts?.copied || '');
        }
    };
}

/* ---------- Preview modal ---------- */

async function openPreview(id) {
    const modal = document.getElementById('ad-preview-modal');

    if (!modal) {
        return;
    }

    const body = modal.querySelector('[data-ad-preview-body]');
    const loading = modal.querySelector('[data-ad-preview-loading]');
    const error = modal.querySelector('[data-ad-preview-error]');
    const url = (body.dataset.showUrl || '').replace('__ID__', String(id));
    const texts = { copied: body.dataset.copied, scene: body.dataset.scene };

    body.hidden = true;
    error.hidden = true;
    loading.hidden = false;
    openOverlay(modal);

    try {
        const { data } = await http.get(url, undefined, { silent: true });
        const ad = data.ad;
        fillDetails(modal, ad, texts);
        modal.querySelector('[data-ad-preview-meta]').textContent = [ad.product, ad.platform, ad.aspect, ad.duration_label].filter(Boolean).join(' · ');
        body.hidden = false;
    } catch {
        error.hidden = false;
    } finally {
        loading.hidden = true;
    }
}

/* ---------- Dashboard widget country filter ---------- */

function initWidgetFilter(root) {
    root.querySelectorAll('[data-ads-widget]').forEach((widget) => {
        const select = widget.querySelector('select[data-ads-country]');

        if (!select) {
            return;
        }

        const apply = () => {
            let visible = 0;
            widget.querySelectorAll('[data-ads-card]').forEach((card) => {
                const show = !select.value || card.dataset.country === select.value || card.dataset.country === '';
                card.hidden = !show;
                visible += show ? 1 : 0;
            });
            widget.querySelector('[data-ads-no-match]').hidden = visible > 0;
        };

        select.addEventListener('change', apply);
    });
}

/* ---------- Advertising Library: live rows ---------- */

function initLibrary(root) {
    const library = root.querySelector('[data-ad-library]');
    const table = document.getElementById('ad-library');

    if (!library || !table) {
        return;
    }

    let timer = null;
    const hasActive = () => table.querySelector('[data-ad-active]') !== null;
    const schedule = () => {
        window.clearTimeout(timer);
        timer = window.setTimeout(() => {
            if (hasActive() && !document.hidden) {
                reloadLibrary();
            }

            schedule();
        }, (config?.live?.pollMs || 4000) * 2);
    };

    listeners.add(() => reloadLibrary());
    liveSubscribe(config?.live);
    schedule();
}

export function initAdStudio(root = document) {
    if (booted) {
        return;
    }

    booted = true;
    config = readConfig();
    initStudioModal();

    document.addEventListener('click', (event) => {
        const preview = event.target.closest('[data-ad-preview]');

        if (preview) {
            event.preventDefault();
            openPreview(preview.dataset.adPreview);
        }
    });

    initWidgetFilter(root);
    initLibrary(root);

    const library = root.querySelector('[data-ad-library]');

    if (library?.dataset.openAd) {
        openPreview(library.dataset.openAd);
    } else if (library?.dataset.startProduct) {
        openStudio({ product: library.dataset.startProduct });
    }
}

export default function initVendorAdStudio(root) {
    initAdStudio(root.ownerDocument ?? document);
}
