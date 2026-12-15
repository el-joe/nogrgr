/**
 * "Generate social media posts" modal (decision #218, design 341:10698) [data-pa-social]:
 *  - settings: networks (min 1), tone, all languages / one, image option, product photo
 *    reference, hashtags & emojis → POST the existing ai-social route (one queued job);
 *  - results: one card per network for the selected language tab — Ready / Failed chip,
 *    characters vs the network limit, caption, hashtags, AI image (object-contain),
 *    Copy caption / Copy hashtags / Download image / Regenerate (or Retry);
 *  - running: overall % + one row per post, polled every 3 s while the modal is open
 *    (closing is fine — the job continues, History + bell + mail tell the result);
 *  - Cancel job (confirm) / Run in background; History tab (history.js).
 * No caption is written here: everything comes from the server.
 */
import { http } from '../../../core/http';
import { confirmAction } from '../../../core/notify';
import { bindHistory } from './history';
import { bindTabs, busy, copyWithToast, fill, footer, footerState, poller, setChip, switchInput } from './shared';

export default function bindSocial(root) {
    const form = root.querySelector('[data-social-form]');
    const texts = root.querySelector('[data-social-texts]').dataset;
    const icons = JSON.parse(texts.icons || '{}');
    const iconsLg = JSON.parse(texts.iconsLg || '{}');
    const states = [...root.querySelectorAll('[data-social-state]')];
    const cards = root.querySelector('[data-social-cards]');
    const langTabs = root.querySelector('[data-language-tabs]');
    const generate = root.querySelector('[data-social-generate]');
    const locked = root.hasAttribute('data-locked');
    let posts = [];
    let locale = null;
    let running = false;

    const show = (name) => states.forEach((state) => {
        state.hidden = state.dataset.socialState !== name;
    });

    const languages = () => [...form.querySelectorAll('[data-language-select] option')].map((option) => option.value).filter((value) => value !== '*');

    const settings = () => {
        const language = form.elements.language.value;

        return {
            platforms: [...form.querySelectorAll('[data-network]:checked')].map((input) => input.value),
            locales: language === '*' ? languages() : [language],
            tone: form.elements.tone.value,
            with_image: form.querySelector('input[name="image_mode"]:checked')?.value === 'ai' ? 1 : 0,
            use_reference: switchInput(form, 'use_reference')?.checked ? 1 : 0,
            hashtags: switchInput(form, 'hashtags')?.checked ? 1 : 0,
        };
    };

    const countLabel = () => {
        const node = form.querySelector('[data-network-count]');
        const count = form.querySelectorAll('[data-network]:checked').length;
        node.textContent = fill(node.dataset.template, { COUNT: count });
    };

    const tabs = bindTabs(root, (name) => {
        if (name === 'history') {
            history.load();
        }
    });

    const history = bindHistory(root, {
        icons: { ...iconsLg, __trash: texts.trash },
        onCount: (count) => tabs.setCount(count),
        onReuse: (saved) => {
            form.querySelectorAll('[data-network]').forEach((input) => {
                input.checked = (saved.platforms ?? []).includes(input.value);
            });

            if (saved.tone) {
                form.elements.tone.value = saved.tone;
            }

            const locales = saved.locales ?? [];
            form.elements.language.value = locales.length === 1 && languages().includes(locales[0]) ? locales[0] : '*';
            const mode = form.querySelector(`input[name="image_mode"][value="${saved.with_image ? 'ai' : 'none'}"]`);

            if (mode && !mode.disabled) {
                mode.checked = true;
            }

            switchInput(form, 'use_reference').checked = saved.use_reference !== false;
            switchInput(form, 'hashtags').checked = saved.hashtags !== false;
            countLabel();
            tabs.select('main');
        },
    });

    const latestRun = () => Math.max(0, ...posts.filter((post) => post.active).map((post) => post.run_id ?? 0));

    const renderRunning = () => {
        const runId = latestRun();
        const group = posts.filter((post) => (post.run_id ?? 0) === runId || post.active);
        const done = group.filter((post) => !post.active).length;
        const percent = Math.max(5, Math.round((done / Math.max(1, group.length)) * 100));
        const section = root.querySelector('[data-social-state="running"]');
        const title = section.querySelector('[data-running-title]');
        title.textContent = fill(title.dataset.template, { COUNT: group.length });
        section.querySelector('[data-running-percent]').textContent = `${percent}%`;
        section.querySelector('[data-running-bar]').value = percent;
        const template = root.querySelector('template[data-running-row]');
        section.querySelector('[data-running-rows]').replaceChildren(...group.map((post) => {
            const row = template.content.firstElementChild.cloneNode(true);
            const icon = row.querySelector('[data-row-icon]');
            icon.dataset.networkBrand = post.platform;
            icon.innerHTML = iconsLg[post.platform] ?? '';
            const step = post.status === 'queued' ? texts.stepQueued : post.status === 'running' ? texts.stepWriting : post.status === 'ready' ? texts.ready : texts.failed;
            row.querySelector('[data-row-title]').textContent = `${post.platform_label} · ${post.language} · ${step}`;
            row.querySelector('[data-row-bar]').value = post.status === 'queued' ? 5 : post.status === 'running' ? 55 : 100;
            setChip(row.querySelector('[data-row-chip]'), post.status === 'ready' ? 'success' : post.status === 'failed' ? 'danger' : post.status === 'running' ? 'brand' : 'warning', texts[post.status] ?? post.status);

            return row;
        }));
        generate.disabled = true;
        generate.querySelector('[data-generate-label]').textContent = fill(generate.dataset.running, { PERCENT: percent });
        show('running');
    };

    const card = (post) => {
        const node = root.querySelector('template[data-social-card]').content.firstElementChild.cloneNode(true);
        const icon = node.querySelector('[data-post-icon]');
        icon.dataset.networkBrand = post.platform;
        icon.innerHTML = iconsLg[post.platform] ?? '';
        node.querySelector('[data-post-network]').textContent = post.platform_label;
        const failed = post.status === 'failed';
        setChip(node.querySelector('[data-post-chip]'), failed ? 'danger' : 'success', failed ? texts.failed : texts.ready);
        const caption = post.caption || post.text || '';
        const tags = (post.hashtags ?? []).join(' ');
        node.querySelector('[data-post-count]').textContent = `${(caption + (tags ? ` ${tags}` : '')).length.toLocaleString()} / ${Number(post.max).toLocaleString()}`;
        node.querySelector('[data-post-caption]').textContent = caption;
        node.querySelector('[data-post-tags]').textContent = tags;
        node.querySelector('[data-post-body]').dir = post.rtl ? 'rtl' : 'ltr';
        node.querySelector('[data-post-body]').lang = post.locale;

        if (failed) {
            const error = node.querySelector('[data-post-error]');
            error.textContent = post.error ?? texts.generic;
            error.hidden = false;
            node.querySelector('[data-post-body]').hidden = !post.has_result;
            const label = node.querySelector('[data-regenerate-label]');

            if (label) {
                label.textContent = texts.retry;
            }
        }

        if (post.ai_image && post.image) {
            const media = node.querySelector('[data-post-media]');
            media.hidden = false;
            media.querySelector('img').src = post.image;
            const download = node.querySelector('[data-post-download]');
            download.href = post.image;
            download.hidden = false;
        }

        if (post.image_error) {
            const warn = node.querySelector('[data-post-image-error]');
            warn.textContent = post.image_error;
            warn.hidden = false;
        }

        node.querySelector('[data-post-copy="caption"]').addEventListener('click', () => copyWithToast(caption, texts.copied, texts.copyFailed));
        const copyTags = node.querySelector('[data-post-copy="tags"]');
        copyTags.hidden = tags === '';
        copyTags.addEventListener('click', () => copyWithToast(tags, texts.copied, texts.copyFailed));
        node.querySelector('[data-post-regenerate]')?.addEventListener('click', (event) => request({ ...settings(), platforms: [post.platform], locales: [post.locale] }, event.currentTarget));

        return node;
    };

    const renderResults = () => {
        const done = posts.filter((post) => post.has_result || post.status === 'failed');
        const locales = [...new Set(done.map((post) => post.locale))];
        locale = locales.includes(locale) ? locale : locales[0];
        const template = root.querySelector('template[data-language-tab]');
        langTabs.replaceChildren(...locales.map((code) => {
            const tab = template.content.firstElementChild.cloneNode(true);
            tab.textContent = done.find((post) => post.locale === code)?.language ?? code;
            tab.setAttribute('aria-selected', code === locale ? 'true' : 'false');
            tab.addEventListener('click', () => {
                locale = code;
                renderResults();
            });

            return tab;
        }));
        langTabs.hidden = locales.length < 2;
        cards.replaceChildren(...done.filter((post) => post.locale === locale).map(card));
        const meta = root.querySelector('[data-results-meta]');
        const newest = done.find((post) => post.age)?.age ?? '';
        meta.textContent = fill(meta.dataset.template, { COUNT: done.filter((post) => post.locale === locale).length, AGE: newest });
        show('results');
    };

    const render = (payload) => {
        posts = payload?.social?.posts ?? [];
        running = Boolean(payload?.social?.active);

        if (payload?.quota?.label) {
            const line = root.querySelector('[data-quota-line]');
            const parts = line.textContent.split(' · ');
            line.textContent = [...parts.slice(0, Math.max(0, parts.length - 1)), payload.quota.label].filter(Boolean).join(' · ');
        }

        footerState(root, running);

        if (running) {
            renderRunning();

            return;
        }

        generate.disabled = locked;
        generate.querySelector('[data-generate-label]').textContent = generate.dataset.label;

        if (posts.some((post) => post.has_result || post.status === 'failed')) {
            renderResults();
        } else {
            show(locked ? 'locked' : 'empty');
        }
    };

    const refresh = async () => {
        try {
            render((await http.get(root.dataset.indexUrl, null, { toast: false, silent: true }))?.data);
        } catch {
            return true;
        }

        return running;
    };

    const poll = poller(root, refresh, Number(root.dataset.pollMs) || 3000);

    async function request(payload, button) {
        if (payload.platforms.length === 0) {
            form.querySelector('[data-network-error]').hidden = false;

            return;
        }

        busy(button, true);

        try {
            const response = await http.post(root.dataset.generateUrl, payload);
            render(response?.data);
            tabs.setCount(Number(root.ownerDocument.querySelector('[data-pa-history-count]')?.textContent || 0) + 1);
            poll.start();
        } catch {
            // The http client showed the error (429 limit, 503 provider, 422 validation).
        } finally {
            busy(button, false);

            if (running) {
                generate.disabled = true;
            }
        }
    }

    form.addEventListener('change', () => {
        countLabel();
        form.querySelector('[data-network-error]').hidden = form.querySelectorAll('[data-network]:checked').length > 0;
    });
    form.addEventListener('submit', (event) => {
        event.preventDefault();

        if (!locked) {
            request(settings(), generate);
        }
    });
    root.querySelector('[data-social-regenerate-all]')?.addEventListener('click', (event) => {
        const current = posts.filter((post) => post.has_result || post.status === 'failed');
        request({ ...settings(), platforms: [...new Set(current.map((post) => post.platform))], locales: [...new Set(current.map((post) => post.locale))] }, event.currentTarget);
    });
    footer(root, '[data-run-cancel]')?.addEventListener('click', async (event) => {
        if (!(await confirmAction({ title: event.currentTarget.dataset.confirmText, danger: true }))) {
            return;
        }

        try {
            await http.post(root.dataset.cancelUrl, {});
        } catch {
            return;
        }

        await refresh();
    });

    countLabel();
    refresh().then((again) => {
        if (again) {
            poll.start();
        }
    });
}
