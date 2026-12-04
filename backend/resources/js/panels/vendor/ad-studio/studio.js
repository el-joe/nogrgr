/**
 * "Create your Ad" Ad Studio modal (approved design 345:11453, decision #219).
 *
 * #ad-studio-modal (ai::vendor.ad-studio.modal) is a large panel modal whose body, header
 * strip and footer come from one fragment (GET vendor.marketing.ads.studio?product=…):
 *  - openers: [data-ad-studio-open] (data-product-id, data-ad-id) — or the generic
 *    remote-modal opener (`remote-modal:loaded` is wired the same way);
 *  - 6 steps (Format → Script → Voice-over → Images → Music → Generate) beside the "Your ad"
 *    summary; Next validates the step; the stepper jumps back to any visited step; the
 *    draft is auto-saved per product (localStorage, per viewer);
 *  - script: AI draft (Regenerate asks first when edited) or the template when the script
 *    provider is unavailable; scenes reorder by drag (touch + mouse, SortableJS) or ↑ / ↓;
 *  - voice samples / music previews: one plays at a time;
 *  - images: gallery + uploads + AI scenes, checkbox order = scene order, drag to reorder;
 *  - Generate → queued job: live progress (Reverb tenant.<id>.video-ads + poll) → result
 *    player / failed (refunded) ; My ads grid; Edit & re-render = a new version.
 */
import { http } from '../../../core/http';
import { notify } from '../../../core/notify';
import { $ } from '../../../core/select2-lib.js';
import { closeOverlay, confirmDialog, initUi, loadSortable, openOverlay } from '../../core.js';
import { initSelect2 } from '../../select2';
import { subscribePrivate } from '../../realtime-channel';
import { createPlayer, dragScroll } from './player.js';

const STEPS = ['format', 'script', 'voice', 'images', 'music', 'generate'];
const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const fill = (text, values) => Object.entries(values).reduce((out, [key, value]) => out.replaceAll(`:${key}`, String(value)), text || '');
const words = (text) => (text || '').trim().split(/\s+/u).filter(Boolean).length;
const storage = {
    get(key) {
        try {
            return JSON.parse(window.localStorage.getItem(key) || 'null');
        } catch {
            return null;
        }
    },
    set(key, value) {
        try {
            window.localStorage.setItem(key, JSON.stringify(value));
        } catch {
            /* private mode — the draft just is not kept */
        }
    },
    remove(key) {
        try {
            window.localStorage.removeItem(key);
        } catch {
            /* ignore */
        }
    },
};

/* ---------- One playing preview at a time (voice samples, music) ---------- */

const preview = {
    audio: null,
    button: null,
    stop() {
        this.audio?.pause();

        if (this.button) {
            delete this.button.dataset.playing;
            this.button.setAttribute('aria-label', this.button.dataset.labelPlay || '');
        }

        this.audio = null;
        this.button = null;
    },
    async play(button, source) {
        if (this.button === button) {
            this.stop();

            return;
        }

        this.stop();
        this.button = button;
        button.dataset.loading = '';

        try {
            const url = typeof source === 'function' ? await source() : source;

            if (this.button !== button) {
                return;
            }

            this.audio = new Audio(url);
            this.audio.addEventListener('ended', () => this.stop());
            await this.audio.play();
            button.dataset.playing = '';
            button.setAttribute('aria-label', button.dataset.labelPause || '');
        } catch (error) {
            this.stop();
            throw error;
        } finally {
            delete button.dataset.loading;
        }
    },
};

/* ---------- Fragment loader (same slots as panels/remote-modal.js) ---------- */

function fillSlots(modal, body) {
    ['filters', 'note', 'footer'].forEach((slot) => {
        const target = modal.querySelector(`[data-remote-${slot}]`);

        if (!target) {
            return;
        }

        const template = body.querySelector(`template[data-modal-${slot}]`);
        target.replaceChildren(...(template ? [template.content.cloneNode(true)] : []));
        template?.remove();
        const wrapper = target.closest('.ui-modal-filters') ?? (slot === 'note' ? target : null);

        if (wrapper) {
            wrapper.hidden = !template;
        }

        if (template) {
            initUi(target);
        }
    });
}

async function loadFragment(modal, url) {
    const loading = modal.querySelector('[data-remote-loading]');
    const error = modal.querySelector('[data-remote-error]');
    const body = modal.querySelector('[data-remote-body]');

    modal.__studio?.destroy();
    loading.hidden = false;
    error.hidden = true;
    body.hidden = true;
    body.replaceChildren();
    ['filters', 'note', 'footer'].forEach((slot) => modal.querySelector(`[data-remote-${slot}]`)?.replaceChildren());
    modal.dataset.remoteUrl = url;

    try {
        const response = await fetch(url, { headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });

        if (!response.ok) {
            throw new Error(`HTTP ${response.status}`);
        }

        body.innerHTML = await response.text();
    } catch {
        loading.hidden = true;
        error.hidden = false;

        return;
    }

    const root = body.firstElementChild;
    const title = modal.querySelector(`#${modal.id}-title`);
    const subtitle = modal.querySelector(`#${modal.id}-subtitle`);

    if (root?.dataset.modalTitle && title) {
        title.textContent = root.dataset.modalTitle;
    }

    if (subtitle) {
        subtitle.textContent = root?.dataset.modalSubtitle ?? '';
    }

    fillSlots(modal, body);
    loading.hidden = true;
    body.hidden = false;
    initUi(body);
    initSelect2(body);
    wire(modal, body);
}

function wire(modal, body) {
    const root = body.querySelector('[data-ad-studio-root]');

    if (!root || root.__wired) {
        return;
    }

    root.__wired = true;
    modal.__studio?.destroy();
    modal.__studio = new Studio(modal, root);
}

/* ---------- The studio ---------- */

class Studio {
    constructor(modal, root) {
        this.modal = modal;
        this.root = root;
        this.data = JSON.parse(root.querySelector('[data-ad-studio-data]')?.textContent || '{}');
        this.t = this.data.texts || {};
        this.product = this.data.product;
        this.step = 1;
        this.visited = 1;
        this.view = 'steps';
        this.lastStudioView = 'steps';
        this.ad = null;
        this.poll = null;
        this.stopLive = null;
        this.aiImages = [];
        this.uploads = [];
        this.player = createPlayer(root);
        this.state = this.defaults();
        this.q = (selector) => root.querySelector(selector);
        this.qa = (selector) => [...root.querySelectorAll(selector)];
        this.m = (selector) => modal.querySelector(selector);
        this.noteText = this.m('[data-ads-note]')?.textContent || '';
        this.bind();
        this.restoreDraft();
        this.applyState();
        this.renderGallery();
        this.renderTracks();
        this.renderHistory(this.data.history || []);
        this.goto(1, { silent: true });

        const start = this.data.open || this.data.active;

        if (start) {
            this.showAd(start);
        }

        this.reveal(root);
    }

    defaults() {
        const voices = this.data.voices || [];

        return {
            format: 'video',
            aspect: '9:16',
            duration: 30,
            locale: this.data.locale,
            goal: 'sales',
            placements: ['instagram', 'tiktok', 'youtube'],
            scenes: [],
            scriptSource: null,
            scriptEdited: false,
            headline: null,
            caption: null,
            hashtags: [],
            voice: this.data.available?.voice ? 'none' : voices[0]?.id || 'none',
            voiceLocale: this.data.locale,
            speed: '1.0',
            images: (this.data.gallery || []).slice(0, 4).map((item) => item.ref),
            mood: Object.keys(this.data.moods || {})[0] || 'upbeat',
            music: (this.data.tracks || [])[0]?.key || 'none',
            volume: 30,
            parentId: null,
        };
    }

    draftKey() {
        return this.product ? `ads-draft:${this.product.id}` : null;
    }

    saveDraft() {
        const key = this.draftKey();

        if (key && !this.data.locked) {
            storage.set(key, { state: this.state, aiImages: this.aiImages, uploads: this.uploads, visited: this.visited });
        }
    }

    restoreDraft() {
        const key = this.draftKey();
        const draft = key && !this.data.locked ? storage.get(key) : null;

        if (!draft?.state) {
            return;
        }

        this.state = { ...this.state, ...draft.state };
        this.aiImages = Array.isArray(draft.aiImages) ? draft.aiImages : [];
        this.uploads = Array.isArray(draft.uploads) ? draft.uploads : [];
        this.visited = Math.min(6, Number(draft.visited) || 1);
    }

    destroy() {
        preview.stop();
        this.player.stop();
        window.clearTimeout(this.poll);
        this.stopLive?.();
    }

    /* ----- motion: gentle entrance of the panels, reduced-motion aware ----- */
    reveal(scope) {
        if (reducedMotion()) {
            return;
        }

        scope.querySelectorAll('[data-ads-reveal], .ads-summary').forEach((element, index) => {
            element.animate([{ opacity: 0, transform: 'translateY(8px)' }, { opacity: 1, transform: 'none' }], { duration: 260, delay: index * 40, easing: 'cubic-bezier(.2,.7,.2,1)', fill: 'backwards' });
        });
    }

    /* ----- events ----- */
    bind() {
        const { root, modal } = this;

        root.addEventListener('change', (event) => this.onChange(event));
        root.addEventListener('input', (event) => this.onInput(event));
        root.addEventListener('click', (event) => this.onClick(event));
        modal.querySelector('[data-remote-filters]')?.addEventListener('click', (event) => this.onClick(event));
        modal.querySelector('[data-remote-footer]')?.addEventListener('click', (event) => this.onFooter(event));

        // Select2 fires jQuery change events.
        $(root).on('change.ads', 'select[data-ads-locale], select[data-ads-goal], select[data-ads-voice-locale], select[data-ads-speed], select[data-ads-product-select]', (event) => this.onSelect(event.currentTarget));

        // Stop previews when the modal closes.
        this.observer = new MutationObserver(() => {
            if (modal.dataset.open === undefined) {
                preview.stop();
                this.player.stop();
            }
        });
        this.observer.observe(modal, { attributes: true, attributeFilter: ['data-open'] });
    }

    onSelect(select) {
        const value = select.value;

        if (select.matches('[data-ads-product-select]')) {
            const id = Number(value);

            if (id) {
                this.reload({ product: id });
            }

            return;
        }

        if (select.matches('[data-ads-locale]')) {
            this.state.locale = value;
            this.state.voiceLocale = value;
            this.setSelect('[data-ads-voice-locale]', value);
        } else if (select.matches('[data-ads-goal]')) {
            this.state.goal = value;
        } else if (select.matches('[data-ads-voice-locale]')) {
            this.state.voiceLocale = value;
        } else if (select.matches('[data-ads-speed]')) {
            this.state.speed = value;
        }

        this.changed();
    }

    onChange(event) {
        const target = event.target;

        if (target.matches('[data-ads-format]')) {
            const [format, aspect] = target.value.split('|');
            this.state.format = format;
            this.state.aspect = format === 'image' ? '4:5' : aspect;
        } else if (target.matches('[data-ads-duration]')) {
            const duration = Number(target.value);

            if (duration !== this.state.duration) {
                this.state.duration = duration;
                this.reshapeScenes();
            }
        } else if (target.matches('[data-ads-placement]')) {
            this.state.placements = this.qa('[data-ads-placement]:checked').map((input) => input.value);
            this.q('[data-ads-placements-error]').hidden = this.state.placements.length > 0;
        } else if (target.matches('[data-ads-voice]')) {
            this.state.voice = target.value;
        } else if (target.matches('[data-ads-mood]')) {
            this.state.mood = target.value;
            this.renderTracks();
        } else if (target.matches('[data-ads-track-radio]')) {
            this.state.music = target.value;
        } else if (target.matches('[data-ads-tile-check]')) {
            this.toggleImage(target.closest('[data-ads-tile]').dataset.ref, target.checked);
        } else if (target.matches('[data-ads-upload]')) {
            this.upload(target);
        }

        this.changed();
    }

    onInput(event) {
        const target = event.target;
        const scene = target.closest('[data-ads-scene]');

        if (scene && (target.matches('[data-ads-scene-voice]') || target.matches('[data-ads-scene-text]'))) {
            const index = this.qa('[data-ads-scene]').indexOf(scene);
            const item = this.state.scenes[index];

            if (item) {
                item[target.matches('[data-ads-scene-voice]') ? 'voice' : 'text'] = target.value;
                this.state.scriptEdited = true;
                this.updateBudget();
                this.changed();
            }
        } else if (target.matches('[data-ads-volume]')) {
            this.state.volume = Number(target.value);
            this.updateVolume();
            this.changed();
        }
    }

    onClick(event) {
        const target = event.target.closest('button, a');

        if (!target || !this.modal.contains(target)) {
            return;
        }

        if (target.matches('[data-ads-goto]')) {
            this.setView('steps');
            this.goto(Number(target.dataset.adsGoto));
        } else if (target.matches('[data-ads-tab], [data-ads-tab-open]')) {
            const tab = target.dataset.adsTab || target.dataset.adsTabOpen;
            tab === 'history' ? this.openHistory() : this.setView(this.lastStudioView);
        } else if (target.matches('[data-ads-regenerate]')) {
            this.regenerate(target);
        } else if (target.matches('[data-ads-sample]')) {
            this.sample(target);
        } else if (target.matches('[data-ads-track-play]')) {
            const track = (this.data.tracks || []).find((item) => item.key === target.closest('[data-ads-track]').dataset.key);

            if (track) {
                preview.play(target, track.url).catch(() => notify.error(this.t.voice?.sample_failed || ''));
            }
        } else if (target.matches('[data-ads-move]')) {
            this.moveScene(target.closest('[data-ads-scene]'), Number(target.dataset.adsMove));
        } else if (target.matches('[data-ads-generate-images]')) {
            this.generateImages(target);
        } else if (target.matches('[data-ads-open-ad]')) {
            const ad = (this.history || []).find((item) => String(item.id) === target.dataset.adsOpenAd);

            if (ad) {
                this.showAd(ad);
            }
        } else if (target.matches('[data-ads-share]')) {
            this.toggleShare();
        } else if (target.matches('[data-ads-copy-link]')) {
            this.copyLink();
        } else if (target.matches('[data-ads-rerender], [data-ads-edit-failed]')) {
            this.editAd(this.ad);
        } else if (target.matches('[data-ads-retry]')) {
            this.retry(target);
        } else if (target.matches('[data-ads-export-size]')) {
            this.exportSize(target);
        } else if (target.matches('[data-ads-version-restore]')) {
            this.restoreVersion(Number(target.dataset.id));
        }
    }

    onFooter(event) {
        const button = event.target.closest('[data-ads-action]');

        if (!button || button.disabled) {
            return;
        }

        const action = button.dataset.adsAction;

        if (action === 'next') {
            this.next();
        } else if (action === 'back') {
            this.step > 1 ? this.goto(this.step - 1) : closeOverlay(this.modal);
        } else if (action === 'generate') {
            this.generate(button);
        } else if (action === 'cancel') {
            this.cancel(button);
        } else if (action === 'new') {
            this.state = { ...this.defaults(), locale: this.state.locale, voiceLocale: this.state.voiceLocale };
            this.aiImages = [];
            this.ad = null;
            this.applyState();
            this.renderGallery();
            this.renderTracks();
            this.setView('steps');
            this.goto(1);
        }
    }

    changed() {
        this.updateSummary();
        this.saveDraft();
    }

    reload(params) {
        const url = new URL(this.modal.querySelector('[data-studio-url]')?.dataset.studioUrl || this.data.urls.modal, window.location.href);
        Object.entries(params).forEach(([key, value]) => url.searchParams.set(key, value));
        loadFragment(this.modal, url.toString());
    }

    setSelect(selector, value) {
        const select = this.q(selector);

        if (select && select.value !== value) {
            $(select).val(value).trigger('change.select2');
        }
    }

    /* ----- state → form ----- */
    applyState() {
        const s = this.state;
        const formatValue = `${s.format}|${s.format === 'image' ? '4:5' : s.aspect}`;
        this.qa('[data-ads-format]').forEach((input) => (input.checked = input.value === formatValue));
        this.qa('[data-ads-duration]').forEach((input) => (input.checked = Number(input.value) === s.duration));
        this.qa('[data-ads-placement]').forEach((input) => (input.checked = s.placements.includes(input.value)));
        this.qa('[data-ads-voice]').forEach((input) => (input.checked = input.value === s.voice));
        this.qa('[data-ads-mood]').forEach((input) => (input.checked = input.value === s.mood));
        this.setSelect('[data-ads-locale]', s.locale);
        this.setSelect('[data-ads-goal]', s.goal);
        this.setSelect('[data-ads-voice-locale]', s.voiceLocale);
        this.setSelect('[data-ads-speed]', s.speed);
        const volume = this.q('[data-ads-volume]');

        if (volume) {
            volume.value = String(s.volume);
        }

        this.updateVolume();
        this.renderScenes();
        this.updateSummary();
    }

    /* ----- steps ----- */
    goto(step, { silent = false } = {}) {
        if (step > this.visited + 1 || step < 1 || step > 6) {
            return;
        }

        preview.stop();
        this.step = step;
        this.visited = Math.max(this.visited, step);
        this.qa('[data-ads-step]').forEach((panel) => (panel.hidden = Number(panel.dataset.adsStep) !== step));
        this.q('[data-ads-summary]').hidden = step === 6;
        this.q('[data-ads-layout]').dataset.full = step === 6 ? 'true' : 'false';

        const imageOnly = this.state.format === 'image';
        this.qa('[data-ads-image-only]').forEach((note) => (note.hidden = !imageOnly));

        // Stepper + phone progress.
        this.modal.querySelectorAll('[data-ads-step-dot]').forEach((dot) => {
            const number = Number(dot.dataset.adsStepDot);
            dot.dataset.state = number === step ? 'current' : number < step || number <= this.visited ? 'done' : 'idle';
            const button = dot.querySelector('button');
            button.disabled = number > this.visited;
            number === step ? button.setAttribute('aria-current', 'step') : button.removeAttribute('aria-current');
        });
        this.modal.querySelectorAll('[data-ads-line]').forEach((line) => (line.dataset.done = Number(line.dataset.adsLine) <= step ? 'true' : 'false'));
        const label = this.m('[data-ads-phone-label]');

        if (label) {
            label.textContent = this.t.stepOf.replace('__N__', step).replace('__NAME__', this.t.steps[STEPS[step - 1]]);
            this.m('[data-ads-phone-fill]').style.width = `${(step / 6) * 100}%`;
        }

        if (step === 2) {
            this.enterScript();
        }

        if (step === 6) {
            this.updateReview();
        }

        this.updateSummary();
        this.updateFooter();

        if (!silent) {
            this.modal.querySelector('.ui-modal-body')?.scrollTo({ top: 0, behavior: reducedMotion() ? 'auto' : 'smooth' });
            this.reveal(this.q(`[data-ads-step="${step}"]`));
            this.saveDraft();
        }
    }

    next() {
        const error = this.validate(this.step);

        if (error) {
            notify.error(error);

            return;
        }

        this.goto(this.step + 1);
    }

    validate(step) {
        const s = this.state;

        if (step === 1) {
            if (!this.product) {
                return this.t.productRequired;
            }

            if (!s.placements.length) {
                this.q('[data-ads-placements-error]').hidden = false;

                return this.t.format.placements_required;
            }
        }

        if (step === 2 && !s.scenes.some((scene) => (scene.voice || '').trim() || (scene.text || '').trim())) {
            return this.t.script.required;
        }

        if (step === 4) {
            const min = s.format === 'image' ? 1 : 3;

            if (this.selectedImages().length < min) {
                const message = min === 1 ? this.t.images.min_one : fill(this.t.images.min, { count: min });
                const box = this.q('[data-ads-images-error]');
                box.textContent = message;
                box.hidden = false;

                return message;
            }
        }

        return null;
    }

    updateFooter() {
        const footer = this.m('[data-ads-footer]');

        if (!footer) {
            return;
        }

        const show = (action, visible) => {
            const button = footer.querySelector(`[data-ads-action="${action}"]`);

            if (button) {
                button.hidden = !visible;
            }
        };
        const steps = this.view === 'steps';
        const locked = Boolean(this.data.locked);
        show('back', steps && !locked);
        show('close', (steps && locked) || this.view === 'result' || this.view === 'history');
        show('next', steps && this.step < 6);
        show('generate', steps && this.step === 6);
        show('cancel', this.view === 'progress' && Boolean(this.ad?.urls?.cancel));
        show('notify', this.view === 'progress');
        show('new', this.view === 'history' && this.data.canManage);

        const next = footer.querySelector('[data-ads-action="next"]');

        if (next && this.step < 6) {
            next.querySelector('.ui-btn-label').textContent = this.t.next.replace('__STEP__', this.t.steps[STEPS[this.step]]);
        }

        const head = this.m('[data-ads-head]');

        if (head) {
            head.dataset.mode = steps ? 'steps' : 'tabs';
        }
    }

    /* ----- views ----- */
    setView(view) {
        this.view = view;

        if (view !== 'history') {
            this.lastStudioView = view;
        }

        this.qa('[data-ads-view]').forEach((panel) => (panel.hidden = panel.dataset.adsView !== view));
        this.modal.querySelectorAll('[data-ads-tab]').forEach((tab) => tab.setAttribute('aria-selected', String((tab.dataset.adsTab === 'history') === (view === 'history'))));

        if (view !== 'result') {
            this.player.stop();
        }

        if (view !== 'steps') {
            preview.stop();
        }

        const note = this.m('[data-ads-note]');

        if (note) {
            note.textContent = view === 'result' ? this.t.result.saved : this.noteText;
        }

        this.updateFooter();
        this.reveal(this.q(`[data-ads-view="${view}"]`));
    }

    /* ----- step 2: script ----- */
    plan() {
        const duration = this.state.format === 'image' ? 15 : this.state.duration;

        return this.data.plans?.[duration] || { roles: [], timings: [], budget: 0 };
    }

    enterScript() {
        if (this.state.scenes.length) {
            this.renderScenes();

            return;
        }

        if (!this.data.available?.script && !this.data.locked) {
            this.writeScript();
        } else {
            this.useTemplate();
        }
    }

    useTemplate() {
        const duration = this.state.format === 'image' ? 15 : this.state.duration;
        const template = this.data.templates?.[duration]?.[this.state.goal] || this.plan().roles.map((role) => ({ role, voice: '', text: '' }));
        this.state.scenes = template.map((scene) => ({ ...scene }));
        this.state.scriptSource = 'template';
        this.state.scriptEdited = false;
        this.renderScenes();
        this.changed();
    }

    /** Fit the scenes to a new length's plan, keeping what was written per role. */
    reshapeScenes() {
        if (!this.state.scenes.length) {
            return;
        }

        const pool = [...this.state.scenes];
        this.state.scenes = this.plan().roles.map((role) => {
            const index = pool.findIndex((scene) => scene.role === role);

            return index >= 0 ? pool.splice(index, 1)[0] : { role, voice: '', text: '' };
        });
        this.renderScenes();
    }

    async regenerate(button) {
        if (this.state.scriptEdited) {
            const ok = await confirmDialog({ title: this.t.script.confirm_title, message: this.t.script.confirm_body, confirmLabel: this.t.script.confirm, tone: 'warning' });

            if (!ok) {
                return;
            }
        }

        this.writeScript(button);
    }

    async writeScript(button = null) {
        const writing = this.q('[data-ads-writing]');
        const list = this.q('[data-ads-scenes]');
        writing.hidden = false;
        list.hidden = true;
        button?.setAttribute('data-loading', '');
        button && (button.disabled = true);

        try {
            const payload = await http.post(this.data.urls.script, {
                product_id: this.product?.id,
                format: this.state.format,
                duration: this.state.duration,
                locale: this.state.locale,
                goal: this.state.goal,
                placements: this.state.placements,
            }, { silent: true });
            const script = payload.data.script;
            this.state.scenes = script.scenes.map((scene) => ({ role: scene.role, voice: scene.voice, text: scene.text }));
            this.state.headline = script.headline;
            this.state.caption = script.caption;
            this.state.hashtags = script.hashtags;
            this.state.scriptSource = 'ai';
            this.state.scriptEdited = false;
        } catch (error) {
            notify.error(error?.payload?.message || this.t.script.failed);

            if (!this.state.scenes.length) {
                this.useTemplate();
            }
        } finally {
            writing.hidden = true;
            list.hidden = false;
            button?.removeAttribute('data-loading');
            button && (button.disabled = false);
            this.renderScenes();
            this.changed();
        }
    }

    renderScenes() {
        const list = this.q('[data-ads-scenes]');
        const template = this.q('template[data-ads-tpl="scene"]');

        if (!list || !template) {
            return;
        }

        const timings = this.plan().timings;
        const sameShape = timings.length === this.state.scenes.length;
        list.replaceChildren(
            ...this.state.scenes.map((scene, index) => {
                const node = template.content.firstElementChild.cloneNode(true);
                node.querySelector('[data-ads-scene-role]').textContent = this.data.roles?.[scene.role] || scene.role;
                const [start, end] = sameShape ? timings[index] : [0, 0];
                const time = node.querySelector('[data-ads-scene-time]');
                time.textContent = sameShape ? fill(this.t.script.timing, { start, end }) : '';
                node.querySelector('[data-ads-grip]').setAttribute('aria-label', fill(this.t.script.drag, { number: index + 1 }));
                const voice = node.querySelector('[data-ads-scene-voice]');
                const text = node.querySelector('[data-ads-scene-text]');
                voice.value = scene.voice || '';
                text.value = scene.text || '';
                voice.disabled = text.disabled = Boolean(this.data.locked);
                voice.id = `ads-scene-voice-${index}`;
                text.id = `ads-scene-text-${index}`;
                node.querySelector('[data-ads-move="-1"]').disabled = index === 0;
                node.querySelector('[data-ads-move="1"]').disabled = index === this.state.scenes.length - 1;

                return node;
            }),
        );

        const head = this.q('[data-ads-script-head]');
        head.textContent = fill(this.state.scriptSource === 'ai' ? this.t.script.head : this.t.script.head_manual, { scenes: this.state.scenes.length, seconds: this.state.format === 'image' ? '—' : this.state.duration });
        this.updateBudget();
        this.sortable(list, '[data-ads-grip]', (from, to) => {
            const [moved] = this.state.scenes.splice(from, 1);
            this.state.scenes.splice(to, 0, moved);
            this.state.scriptEdited = true;
            this.renderScenes();
            this.changed();
        });
    }

    moveScene(node, delta) {
        const index = this.qa('[data-ads-scene]').indexOf(node);
        const target = index + delta;

        if (index < 0 || target < 0 || target >= this.state.scenes.length) {
            return;
        }

        const [moved] = this.state.scenes.splice(index, 1);
        this.state.scenes.splice(target, 0, moved);
        this.state.scriptEdited = true;
        this.renderScenes();
        this.q(`[data-ads-scene]:nth-child(${target + 1}) [data-ads-move="${delta}"]`)?.focus();
        this.changed();
    }

    async sortable(list, handle, onEnd) {
        if (list.__sortable || this.data.locked) {
            return;
        }

        list.__sortable = true;
        const Sortable = await loadSortable();
        Sortable.create(list, {
            handle,
            animation: reducedMotion() ? 0 : 180,
            ghostClass: 'ads-ghost',
            onEnd: (event) => {
                if (event.oldIndex !== event.newIndex) {
                    onEnd(event.oldIndex, event.newIndex);
                }
            },
        });
    }

    updateBudget() {
        const line = this.q('[data-ads-budget]');

        if (!line) {
            return;
        }

        const count = this.state.scenes.reduce((sum, scene) => sum + words(scene.voice), 0);
        const plan = this.plan();
        const seconds = Math.round(count / 2.8);
        const over = this.state.format !== 'image' && count > plan.budget;
        line.textContent = fill(over ? this.t.script.over_budget : this.t.script.budget, { words: count, seconds, max: plan.budget, duration: this.state.duration });
        line.dataset.tone = over ? 'warning' : '';
    }

    /* ----- step 3: voice samples ----- */
    sample(button) {
        const voice = button.dataset.adsSample;
        preview
            .play(button, async () => {
                const payload = await http.get(this.data.urls.sample, { voice, locale: this.state.voiceLocale }, { silent: true });

                return payload.data.url;
            })
            .catch((error) => notify.error(error?.payload?.message || this.t.voice.sample_failed));
    }

    /* ----- step 4: images ----- */
    allImages() {
        return [...(this.data.gallery || []).map((item) => ({ ...item, kind: 'gallery' })), ...this.uploads.map((item) => ({ ...item, kind: 'upload' })), ...this.aiImages.map((item) => ({ ...item, kind: 'ai' }))];
    }

    selectedImages() {
        const known = new Set(this.allImages().map((item) => item.ref));

        return this.state.images.filter((ref) => known.has(ref));
    }

    toggleImage(ref, checked) {
        this.state.images = this.state.images.filter((item) => item !== ref);

        if (checked) {
            this.state.images.push(ref);
        }

        this.q('[data-ads-images-error]').hidden = true;
        this.renderGallery();
    }

    renderGallery() {
        const gallery = this.q('[data-ads-gallery]');
        const ai = this.q('[data-ads-ai]');
        const template = this.q('template[data-ads-tpl="tile"]');

        if (!gallery || !template) {
            return;
        }

        const order = this.selectedImages();
        const tile = (item, index) => {
            const node = template.content.firstElementChild.cloneNode(true);
            node.dataset.ref = item.ref;
            const check = node.querySelector('[data-ads-tile-check]');
            const position = order.indexOf(item.ref);
            check.checked = position >= 0;
            check.disabled = Boolean(this.data.locked);
            check.setAttribute('aria-label', fill(this.t.images.select, { number: index + 1 }));
            node.dataset.selected = position >= 0 ? 'true' : 'false';
            node.querySelector('[data-ads-tile-order]').textContent = position >= 0 ? fill(this.t.images.order, { number: position + 1 }) : '';
            node.querySelector('[data-ads-tile-image]').src = item.url;

            if (item.label && item.kind !== 'gallery') {
                const label = node.querySelector('[data-ads-tile-label]');
                label.textContent = item.label;
                label.hidden = false;
            }

            return node;
        };

        const galleryItems = this.allImages().filter((item) => item.kind !== 'ai');
        gallery.replaceChildren(...galleryItems.map(tile));
        this.q('[data-ads-gallery-empty]').hidden = galleryItems.length > 0;
        ai.replaceChildren(...this.aiImages.map((item, index) => tile({ ...item, kind: 'ai' }, galleryItems.length + index)));
        this.q('[data-ads-ai-empty]').hidden = this.aiImages.length > 0 || Boolean(this.data.available?.images);
        this.q('[data-ads-images-head]').textContent = fill(this.t.images.title, { count: order.length });

        // Drag to reorder: the order of the selected tiles becomes the scene order.
        [gallery, ai].forEach((list) =>
            this.sortable(list, '.ads-tile-image', () => {
                const refs = [...gallery.children, ...ai.children].map((node) => node.dataset.ref);
                this.state.images = refs.filter((ref) => this.state.images.includes(ref));
                this.reorderSources(refs);
                this.renderGallery();
                this.changed();
            }),
        );
        this.updateSummary();
    }

    /** Keep the dragged visual order of gallery / uploads / AI lists. */
    reorderSources(refs) {
        const rank = (ref) => refs.indexOf(ref);
        this.data.gallery = [...(this.data.gallery || [])].sort((a, b) => rank(a.ref) - rank(b.ref));
        this.uploads.sort((a, b) => rank(a.ref) - rank(b.ref));
        this.aiImages.sort((a, b) => rank(a.ref) - rank(b.ref));
    }

    async upload(input) {
        const file = input.files?.[0];
        input.value = '';

        if (!file) {
            return;
        }

        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
            notify.error(this.t.images.wrong_type);

            return;
        }

        if (file.size > 10 * 1024 * 1024) {
            notify.error(this.t.images.too_big);

            return;
        }

        const label = this.q('[data-ads-upload-label]');
        label.textContent = this.t.images.uploading;
        const form = new FormData();
        form.append('product_id', String(this.product?.id || ''));
        form.append('image', file);

        try {
            const payload = await http.post(this.data.urls.upload, form, { silent: true });
            const image = payload.data.image;
            this.uploads.push(image);
            this.state.images.push(image.ref);
            this.renderGallery();
            this.changed();
        } catch (error) {
            notify.error(error?.payload?.errors?.image?.[0] || error?.payload?.message || this.t.generic);
        } finally {
            label.textContent = this.t.images.upload;
        }
    }

    async generateImages(button) {
        const ai = this.q('[data-ads-ai]');
        const placeholder = this.q('template[data-ads-tpl="tile-loading"]');
        const loaders = [0, 1].map(() => placeholder.content.firstElementChild.cloneNode(true));
        ai.append(...loaders);
        this.q('[data-ads-ai-empty]').hidden = true;
        button.disabled = true;
        button.setAttribute('data-loading', '');

        try {
            const payload = await http.post(this.data.urls.images, {
                product_id: this.product?.id,
                format: this.state.format,
                aspect: this.state.format === 'image' ? null : this.state.aspect,
                count: 2,
                offset: this.aiImages.length,
            }, { silent: true });
            payload.data.images.forEach((image) => {
                this.aiImages.push(image);
                this.state.images.push(image.ref);
            });
        } catch (error) {
            notify.error(error?.payload?.message || this.t.generic);
        } finally {
            loaders.forEach((node) => node.remove());
            button.disabled = false;
            button.removeAttribute('data-loading');
            this.renderGallery();
            this.changed();
        }
    }

    /* ----- step 5: music ----- */
    renderTracks() {
        const list = this.q('[data-ads-tracks]');
        const template = this.q('template[data-ads-tpl="track"]');

        if (!list || !template) {
            return;
        }

        const tracks = (this.data.tracks || []).filter((track) => track.mood === this.state.mood);
        const rows = [...tracks.map((track) => ({ key: track.key, title: track.title, hint: `${track.style} · ${track.length} · ${this.t.music.royalty_free}`, url: track.url })), { key: 'none', title: this.t.music.none, hint: this.t.music.none_hint }];
        list.replaceChildren(
            ...rows.map((row) => {
                const node = template.content.firstElementChild.cloneNode(true);
                node.dataset.key = row.key;
                const radio = node.querySelector('[data-ads-track-radio]');
                radio.value = row.key;
                radio.id = `ads-track-${row.key}`;
                radio.checked = this.state.music === row.key;
                radio.disabled = Boolean(this.data.locked);
                node.querySelector('[data-ads-track-label]').htmlFor = radio.id;
                node.querySelector('[data-ads-track-title]').textContent = row.title;
                node.querySelector('[data-ads-track-hint]').textContent = row.hint;
                const play = node.querySelector('[data-ads-track-play]');

                if (row.url) {
                    play.dataset.labelPlay = fill(this.t.music.play, { title: row.title });
                    play.dataset.labelPause = fill(this.t.music.pause, { title: row.title });
                    play.setAttribute('aria-label', play.dataset.labelPlay);
                } else {
                    play.disabled = true;
                    play.setAttribute('aria-hidden', 'true');
                    play.tabIndex = -1;
                }

                return node;
            }),
        );
    }

    updateVolume() {
        const label = this.q('[data-ads-volume-label]');
        const range = this.q('[data-ads-volume]');

        if (label) {
            label.textContent = fill(this.t.music.volume, { percent: this.state.volume });
        }

        range?.style.setProperty('--ads-range', `${this.state.volume}%`);
    }

    /* ----- summary / review ----- */
    texts() {
        const s = this.state;
        const t = this.t;
        const voice = (this.data.voices || []).find((item) => item.id === s.voice);
        const track = (this.data.tracks || []).find((item) => item.key === s.music);
        const selected = this.selectedImages();
        const ai = selected.filter((ref) => this.aiImages.some((item) => item.ref === ref)).length;
        const totalWords = s.scenes.reduce((sum, scene) => sum + words(scene.voice), 0);

        return {
            format: s.format === 'image' ? t.summary.image : fill(t.summary.video, { aspect: s.aspect, seconds: s.duration }),
            language: this.data.languages?.[s.locale] || s.locale,
            script: s.scenes.length && this.visited > 2 ? fill(t.summary.script_value, { scenes: s.scenes.length, words: totalWords }) : t.summary.empty,
            voice: this.visited > 3 && s.format !== 'image' ? (voice ? fill(t.summary.voice_value, { name: voice.name, description: voice.description }) : t.voice.none) : t.summary.empty,
            images: this.visited > 4 ? fill(t.summary.images_value, { gallery: selected.length - ai, ai }) : t.summary.empty,
            music: this.visited > 5 && s.format !== 'image' ? (track ? track.title : t.music.none) : t.summary.empty,
            voiceObject: voice,
            track,
            totalWords,
            selected,
            ai,
        };
    }

    updateSummary() {
        const values = this.texts();
        ['format', 'language', 'script', 'voice', 'images', 'music'].forEach((key) => {
            const cell = this.q(`[data-ads-summary-value="${key}"]`);

            if (cell) {
                cell.textContent = values[key];
            }
        });

        const quota = this.data.quota || {};
        const cost = this.q('[data-ads-cost]');

        if (cost) {
            cost.textContent = quota.max === null || quota.max === undefined ? this.t.summary.cost_unlimited : fill(this.t.summary.cost, { left: quota.remaining ?? 0, max: quota.max });
        }

        const mini = this.q('[data-ads-mini]');

        if (mini) {
            const aspect = this.state.format === 'image' ? '4:5' : this.state.aspect;
            mini.className = `ads-mini ads-aspect-${aspect.replace(':', 'x')}`;
            const first = this.allImages().find((item) => item.ref === values.selected[0]);
            const image = this.q('[data-ads-mini-image]');

            if (image && (first?.url || this.product?.image)) {
                image.src = first?.url || this.product.image;
                image.hidden = false;
            }
        }
    }

    updateReview() {
        const s = this.state;
        const t = this.t;
        const v = this.texts();
        const quota = this.data.quota || {};
        const placements = s.placements.map((value) => this.data.placements?.[value] || value).join(', ');
        const set = (key, text) => {
            const cell = this.q(`[data-ads-review="${key}"]`);

            if (cell) {
                cell.textContent = text;
            }
        };

        this.q('[data-ads-review-cost]').textContent = quota.max === null || quota.max === undefined ? t.review.ready_body_unlimited : fill(t.review.ready_body, { left: quota.remaining ?? 0, max: quota.max });
        set('format', fill(t.review.format_value, { format: s.format === 'image' ? t.summary.image : fill(t.formats.video_label, { aspect: s.aspect, seconds: s.duration }), placements }));
        set('script', [fill(t.review.script_value, { scenes: s.scenes.length, words: v.totalWords }), s.scriptEdited ? t.review.edited : null].filter(Boolean).join(' · '));
        set('voice', s.format === 'image' ? t.summary.empty : v.voiceObject ? fill(t.review.voice_value, { name: v.voiceObject.name, language: this.data.languages?.[s.voiceLocale] || s.voiceLocale, speed: s.speed }) : t.voice.none);
        set('images', fill(t.summary.images_value, { gallery: v.selected.length - v.ai, ai: v.ai }));
        set('music', s.format === 'image' ? t.summary.empty : v.track ? fill(t.review.music_value, { title: v.track.title, volume: s.volume }) : t.music.none);
    }

    /* ----- generate / progress ----- */
    payload() {
        const s = this.state;

        return {
            product_id: this.product?.id,
            format: s.format,
            aspect: s.format === 'image' ? null : s.aspect,
            duration: s.duration,
            locale: s.locale,
            goal: s.goal,
            placements: s.placements,
            scenes: s.scenes.map((scene) => ({ role: scene.role, voice: scene.voice || '', text: scene.text || '' })),
            script_edited: s.scriptEdited ? 1 : 0,
            headline: s.headline,
            caption: s.caption,
            hashtags: s.hashtags,
            voice: s.format === 'image' ? 'none' : s.voice,
            voice_locale: s.voiceLocale,
            voice_speed: s.speed,
            images: this.selectedImages(),
            music: s.format === 'image' ? 'none' : s.music,
            music_volume: s.volume,
            parent_id: s.parentId,
        };
    }

    async generate(button) {
        for (const step of [1, 2, 4]) {
            const error = this.validate(step);

            if (error) {
                this.goto(step);
                notify.error(error);

                return;
            }
        }

        const box = this.q('[data-ads-generate-error]');
        box.hidden = true;
        button.disabled = true;
        button.setAttribute('data-loading', '');

        try {
            const payload = await http.post(this.data.urls.store, this.payload(), { silent: true });
            this.data.quota = { ...this.data.quota, ...(payload.data.quota || {}) };

            if (this.data.quota.max !== null && this.data.quota.max !== undefined) {
                this.data.quota.remaining = Math.max(0, this.data.quota.max - this.data.quota.used);
            }

            storage.remove(this.draftKey());
            this.showAd(payload.data.ad);
            this.prependHistory(payload.data.ad);
        } catch (error) {
            const errors = error?.payload?.errors;
            box.textContent = errors ? Object.values(errors).flat().join(' ') : error?.payload?.message || this.t.generic;
            box.hidden = false;
        } finally {
            button.disabled = false;
            button.removeAttribute('data-loading');
        }
    }

    showAd(ad) {
        this.ad = ad;

        if (ad.status === 'ready') {
            this.renderResult(ad);
            this.setView('result');
        } else {
            this.renderProgress(ad);
            this.setView('progress');

            if (ad.active) {
                this.watch(ad);
            }
        }
    }

    watch(ad) {
        window.clearTimeout(this.poll);
        const live = this.data.live;

        if (live?.realtime && !this.stopLive) {
            this.stopLive = subscribePrivate(live.realtime, (data) => {
                if (this.ad && String(data?.id ?? data?.ad?.id) === String(this.ad.id)) {
                    this.refresh();
                }
            });
        }

        const tick = async () => {
            if (!this.modal.isConnected || !this.ad || this.ad.id !== ad.id) {
                return;
            }

            if (!document.hidden) {
                await this.refresh();
            }

            if (this.ad?.active) {
                this.poll = window.setTimeout(tick, live?.pollMs || 4000);
            }
        };

        this.poll = window.setTimeout(tick, live?.pollMs || 4000);
    }

    async refresh() {
        if (!this.ad) {
            return;
        }

        try {
            const payload = await http.get(this.data.urls.show.replace('__ID__', this.ad.id), undefined, { silent: true });
            const ad = payload.data.ad;

            if (this.ad?.id !== ad.id) {
                return;
            }

            this.ad = ad;
            this.updateHistoryItem(ad);

            if (ad.status === 'ready') {
                window.clearTimeout(this.poll);

                if (this.view === 'progress') {
                    this.renderResult(ad);
                    this.setView('result');
                }
            } else if (this.view === 'progress') {
                this.renderProgress(ad);
            }
        } catch {
            /* next tick tries again */
        }
    }

    stages(ad) {
        const p = ad.progress || 0;
        const status = ad.status;
        const failed = status === 'failed';
        const image = ad.format === 'image';
        const order = ['queued', 'scripting', 'voice', 'visuals', 'rendering', 'ready'];
        const at = order.indexOf(status);
        const state = (from, to, skip = false) => {
            if (skip) {
                return { state: 'skipped', fill: 100 };
            }

            if (status === 'ready' || p >= to) {
                return { state: 'done', fill: 100 };
            }

            if (p >= from && !failed) {
                return { state: 'running', fill: Math.max(6, Math.round(((p - from) / (to - from)) * 100)) };
            }

            return { state: failed && p >= from ? 'running' : 'queued', fill: 3 };
        };

        return {
            script: at <= 1 && !failed && status !== 'ready' ? { state: 'running', fill: Math.max(8, p * 6) } : state(0, 15),
            voice: state(15, 30, !ad.voice_id || image),
            images: state(30, 60),
            render: state(60, image ? 100 : 95),
            mix: state(95, 100, image),
        };
    }

    renderProgress(ad) {
        const t = this.t.progress;
        const p = ad.progress || 0;
        const failed = ad.status === 'failed';
        const overall = this.q('[data-ads-overall]');
        overall.setAttribute('aria-valuenow', String(p));
        this.q('[data-ads-overall-fill]').style.width = `${p}%`;
        const minutes = Math.max(1, Math.round(((100 - p) / 100) * 5));
        this.q('[data-ads-eta]').textContent = failed ? '' : fill(p >= 90 ? t.almost : t.left, { percent: p, minutes });

        const stages = this.stages(ad);
        Object.entries(stages).forEach(([key, value]) => {
            const row = this.q(`[data-ads-stage="${key}"]`);

            if (!row) {
                return;
            }

            row.dataset.state = value.state;
            row.querySelector('[data-ads-stage-fill]').style.width = `${value.fill}%`;
            row.querySelector('[data-ads-stage-state]').textContent = t.states[value.state];
            const name = row.querySelector('[data-ads-stage-name]');

            if (key === 'render') {
                name.textContent = ad.format === 'image' ? t.stages.banners : t.stages.render;
            }

            const detail = row.querySelector('[data-ads-stage-detail]');
            detail.textContent = key === 'images' && (ad.images || []).length ? ` · ${fill(t.detail_images, { count: ad.images.length })}` : value.state === 'done' ? ` · ${t.states.done}` : '';
        });

        const box = this.q('[data-ads-failed]');
        box.hidden = !failed;

        if (failed) {
            this.q('[data-ads-failed-text]').textContent = fill(t.failed_body, { reason: ad.error || '' });
            const retry = this.q('[data-ads-retry]');
            retry.hidden = !ad.urls?.retry;
        }

        this.updateFooter();
    }

    async cancel(button) {
        if (!this.ad?.urls?.cancel) {
            return;
        }

        const ok = await confirmDialog({ title: this.t.progress.cancel_title, message: this.t.progress.cancel_body, confirmLabel: this.t.progress.cancel, tone: 'danger' });

        if (!ok) {
            return;
        }

        button.disabled = true;

        try {
            await http.post(this.ad.urls.cancel, {}, { silent: true });
            notify.success(this.t.progress.cancelled);
            await this.refresh();
            this.renderProgress(this.ad);
        } catch (error) {
            notify.error(error?.payload?.message || this.t.generic);
        } finally {
            button.disabled = false;
        }
    }

    async retry(button) {
        if (!this.ad?.urls?.retry) {
            return;
        }

        button.disabled = true;

        try {
            const payload = await http.post(this.ad.urls.retry, {}, { silent: true });
            this.showAd(payload.data.ad);
        } catch (error) {
            notify.error(error?.payload?.message || this.t.generic);
        } finally {
            button.disabled = false;
        }
    }

    /* ----- result ----- */
    renderResult(ad) {
        const t = this.t.result;
        this.player.load(ad, t);
        const meta = ad.format === 'image' ? fill(t.meta_images, { ago: ad.finished_ago || '' }) : ad.video_url ? fill(t.meta, { format: ad.format_label, dimensions: ad.dimensions, size: ad.size || '', ago: ad.finished_ago || '' }) : fill(t.meta_slideshow, { dimensions: ad.dimensions, ago: ad.finished_ago || '' });
        this.q('[data-ads-result-meta]').textContent = meta;

        const download = this.q('[data-ads-download]');
        download.href = ad.urls?.download || '#';
        download.hidden = !ad.urls?.download;
        download.querySelector('.ui-btn-label').textContent = ad.video_url ? t.download : t.download_zip;

        this.renderShare(ad);
        this.renderExports(ad);
        this.loadVersions(ad);
    }

    renderShare(ad) {
        const url = ad.share_url || '';
        const text = ad.headline || '';
        const links = {
            whatsapp: `https://wa.me/?text=${encodeURIComponent(`${text} ${url}`.trim())}`,
            facebook: `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(url)}`,
            x: `https://x.com/intent/post?text=${encodeURIComponent(text)}&url=${encodeURIComponent(url)}`,
            telegram: `https://t.me/share/url?url=${encodeURIComponent(url)}&text=${encodeURIComponent(text)}`,
        };
        this.qa('[data-ads-share-to]').forEach((link) => (link.href = links[link.dataset.adsShareTo]));
        this.q('[data-ads-share]').hidden = !url;
    }

    async toggleShare() {
        const button = this.q('[data-ads-share]');
        const pop = this.q('[data-ads-share-pop]');
        const url = this.ad?.share_url;

        // Phones: the system share sheet.
        if (url && navigator.share && window.matchMedia('(pointer: coarse)').matches) {
            try {
                await navigator.share({ title: this.ad.headline || '', url });

                return;
            } catch {
                /* cancelled — fall back to the menu */
            }
        }

        const open = pop.hidden;
        pop.hidden = !open;
        button.setAttribute('aria-expanded', String(open));

        if (open) {
            pop.querySelector('a, button')?.focus();
            const close = (event) => {
                if (!pop.contains(event.target) && !button.contains(event.target)) {
                    pop.hidden = true;
                    button.setAttribute('aria-expanded', 'false');
                    document.removeEventListener('click', close, true);
                }
            };
            document.addEventListener('click', close, true);
        }
    }

    async copyLink() {
        try {
            await navigator.clipboard.writeText(this.ad?.share_url || '');
            notify.success(this.t.result.link_copied);
        } catch {
            notify.error(this.t.generic);
        }

        this.q('[data-ads-share-pop]').hidden = true;
    }

    renderExports(ad) {
        const wrap = this.q('[data-ads-exports-wrap]');
        const list = this.q('[data-ads-exports]');
        const t = this.t.result;
        const chips = [];
        const sizes = { '9:16': '1080×1920', '1:1': '1080×1080', '16:9': '1920×1080' };

        if (ad.format === 'video' && ad.urls?.export) {
            Object.entries(sizes)
                .filter(([aspect]) => aspect !== ad.aspect)
                .forEach(([aspect, dimensions]) => {
                    const chip = document.createElement('button');
                    chip.type = 'button';
                    chip.className = 'ads-chip ads-export';
                    chip.dataset.adsExportSize = aspect;
                    chip.textContent = fill(t.export_size, { aspect, dimensions });
                    chips.push(chip);
                });
        }

        [[ad.urls?.srt, t.export_srt], [ad.urls?.cover, t.export_cover]].forEach(([href, label]) => {
            if (href) {
                const link = document.createElement('a');
                link.className = 'ads-chip ads-export';
                link.href = href;
                link.textContent = label;
                chips.push(link);
            }
        });

        list.replaceChildren(...chips);
        wrap.hidden = chips.length === 0;
    }

    async exportSize(chip) {
        chip.disabled = true;
        chip.dataset.loading = '';

        try {
            const payload = await http.post(this.ad.urls.export, { aspect: chip.dataset.adsExportSize }, { silent: true });
            const copy = payload.data.ad;
            this.prependHistory(copy);

            if (copy.status === 'ready' && copy.urls?.download) {
                window.location.assign(copy.urls.download);
            } else {
                notify.success(payload.message || this.t.result.export_queued);
                this.watchExport(chip, copy);
            }
        } catch (error) {
            notify.error(error?.payload?.message || this.t.generic);
            chip.disabled = false;
            delete chip.dataset.loading;
        }
    }

    watchExport(chip, copy) {
        const tick = async () => {
            if (!chip.isConnected) {
                return;
            }

            try {
                const payload = await http.get(this.data.urls.show.replace('__ID__', copy.id), undefined, { silent: true });
                const ad = payload.data.ad;
                this.updateHistoryItem(ad);

                if (ad.status === 'ready' && ad.urls?.download) {
                    const link = document.createElement('a');
                    link.className = 'ads-chip ads-export';
                    link.dataset.state = 'ready';
                    link.href = ad.urls.download;
                    link.textContent = fill(this.t.result.export_ready, { aspect: ad.aspect });
                    chip.replaceWith(link);

                    return;
                }

                if (ad.status === 'failed') {
                    chip.disabled = false;
                    delete chip.dataset.loading;

                    return;
                }
            } catch {
                /* try again */
            }

            window.setTimeout(tick, this.data.live?.pollMs || 4000);
        };

        window.setTimeout(tick, this.data.live?.pollMs || 4000);
    }

    async loadVersions(ad) {
        const wrap = this.q('[data-ads-versions-wrap]');
        const list = this.q('[data-ads-versions]');
        const template = this.q('template[data-ads-tpl="version"]');
        wrap.hidden = true;

        if (!ad.urls?.versions) {
            return;
        }

        try {
            const payload = await http.get(ad.urls.versions, undefined, { silent: true });
            const versions = payload.data.versions || [];

            if (versions.length < 2 || this.ad?.id !== ad.id) {
                return;
            }

            list.replaceChildren(
                ...versions.map((version) => {
                    const node = template.content.firstElementChild.cloneNode(true);
                    node.querySelector('[data-ads-version-num]').textContent = `v${version.version}`;
                    node.querySelector('[data-ads-version-label]').textContent = version.label;
                    const current = version.id === ad.id;
                    node.querySelector('[data-ads-version-current]').hidden = !current;
                    const restore = node.querySelector('[data-ads-version-restore]');
                    restore.hidden = current || version.status !== 'ready';
                    restore.dataset.id = String(version.id);

                    return node;
                }),
            );
            wrap.hidden = false;
        } catch {
            /* the list is optional */
        }
    }

    async restoreVersion(id) {
        try {
            const payload = await http.get(this.data.urls.show.replace('__ID__', id), undefined, { silent: true });
            this.showAd(payload.data.ad);
        } catch {
            notify.error(this.t.load);
        }
    }

    /** "Edit & re-render": back to the steps with the ad's choices; Generate makes a new version. */
    editAd(ad) {
        if (!ad) {
            return;
        }

        const known = new Set(this.allImages().map((item) => item.ref));
        (ad.images || []).forEach((image) => {
            if (!known.has(image.ref) && image.url) {
                this.uploads.push({ ref: image.ref, url: image.url, label: this.t.images.uploaded });
            }
        });
        this.state = {
            ...this.state,
            format: ad.format || 'video',
            aspect: ad.format === 'image' ? '4:5' : ad.aspect,
            duration: ad.duration,
            locale: ad.locale || this.state.locale,
            goal: ad.goal || 'sales',
            placements: ad.placements?.length ? ad.placements : this.state.placements,
            scenes: (ad.scenes || []).map((scene) => ({ ...scene })),
            scriptSource: 'ai',
            scriptEdited: Boolean(ad.script_edited),
            headline: ad.headline,
            caption: ad.caption,
            hashtags: ad.hashtags || [],
            voice: ad.voice_id || 'none',
            voiceLocale: ad.voice_locale || ad.locale,
            speed: ad.voice_speed || '1.0',
            images: (ad.images || []).map((image) => image.ref),
            music: ad.music_track || 'none',
            mood: (this.data.tracks || []).find((track) => track.key === ad.music_track)?.mood || this.state.mood,
            volume: ad.music_volume ?? 30,
            parentId: ad.id,
        };
        this.visited = 6;
        this.applyState();
        this.renderGallery();
        this.renderTracks();
        this.setView('steps');
        this.goto(1);
    }

    /* ----- My ads ----- */
    async openHistory() {
        this.setView('history');

        try {
            const payload = await http.get(this.data.urls.history, this.product ? { product: this.product.id } : undefined, { silent: true });
            this.renderHistory(payload.data.ads || [], payload.data.total);
        } catch {
            /* keep what was rendered */
        }
    }

    prependHistory(ad) {
        this.renderHistory([ad, ...(this.history || []).filter((item) => item.id !== ad.id)]);
    }

    updateHistoryItem(ad) {
        if ((this.history || []).some((item) => item.id === ad.id)) {
            this.renderHistory(this.history.map((item) => (item.id === ad.id ? ad : item)));
        }
    }

    renderHistory(ads, total = null) {
        this.history = ads;
        const list = this.q('[data-ads-history]');
        const template = this.q('template[data-ads-tpl="ad"]');
        const t = this.t.history;

        if (!list || !template) {
            return;
        }

        list.replaceChildren(
            ...ads.map((ad) => {
                const node = template.content.firstElementChild.cloneNode(true);
                const button = node.querySelector('[data-ads-open-ad]');
                button.dataset.adsOpenAd = String(ad.id);
                button.setAttribute('aria-label', fill(t.open, { name: ad.format_label || '' }));
                node.querySelector('[data-ads-ad-image]').src = ad.poster_url || ad.frames?.[0] || this.product?.image || '';
                node.querySelector('[data-ads-ad-name]').textContent = ad.format_label || '';
                node.querySelector('[data-ads-ad-stamp]').textContent = ad.active ? t.rendering : ad.stamp || ad.created_at;
                const state = node.querySelector('[data-ads-ad-state]');
                state.dataset.state = ad.status === 'ready' ? 'done' : ad.status === 'failed' ? 'failed' : 'running';
                state.textContent = ad.status === 'ready' ? t.ready : ad.status === 'failed' ? t.failed : fill(t.percent, { percent: ad.progress || 0 });

                return node;
            }),
        );
        this.q('[data-ads-history-empty]').hidden = ads.length > 0;
        const count = total ?? ads.length;
        this.modal.querySelectorAll('[data-ads-history-count]').forEach((badge) => (badge.textContent = String(count)));
        this.modal.querySelectorAll('[data-ads-tab-open]').forEach((link) => (link.hidden = count === 0));

        if (!list.__drag) {
            list.__drag = true;
        }
    }
}

/* ---------- Boot ---------- */

let bound = false;

export function initStudioModal() {
    const modal = document.getElementById('ad-studio-modal');

    if (!modal || bound) {
        return;
    }

    bound = true;
    const base = modal.querySelector('[data-studio-url]')?.dataset.studioUrl;

    document.addEventListener('click', (event) => {
        const opener = event.target.closest('[data-ad-studio-open]');

        if (!opener || !base || opener.disabled) {
            return;
        }

        event.preventDefault();
        const url = new URL(base, window.location.href);

        if (opener.dataset.productId) {
            url.searchParams.set('product', opener.dataset.productId);
        }

        if (opener.dataset.adId) {
            url.searchParams.set('ad', opener.dataset.adId);
        }

        openOverlay(modal);
        loadFragment(modal, url.toString());
    });

    modal.addEventListener('click', (event) => {
        if (event.target.closest('[data-remote-retry]') && modal.dataset.remoteUrl) {
            event.stopPropagation();
            loadFragment(modal, modal.dataset.remoteUrl);
        }
    });

    // Generic remote-modal opener (panels/remote-modal.js) — same wiring.
    modal.addEventListener('remote-modal:loaded', (event) => wire(modal, event.detail.body));

    document.querySelectorAll('[data-ads-strip]').forEach((strip) => dragScroll(strip));
}

/** Opens the studio programmatically (studio page ?product=…). */
export function openStudio(params = {}) {
    const modal = document.getElementById('ad-studio-modal');
    const base = modal?.querySelector('[data-studio-url]')?.dataset.studioUrl;

    if (!modal || !base) {
        return;
    }

    const url = new URL(base, window.location.href);
    Object.entries(params).forEach(([key, value]) => value && url.searchParams.set(key, value));
    openOverlay(modal);
    loadFragment(modal, url.toString());
}
