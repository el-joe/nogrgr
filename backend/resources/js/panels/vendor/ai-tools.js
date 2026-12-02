/**
 * Product AI tools of the vendor product pages (decision #185, plan "AI calls"):
 *  - VEN-010b "Fetch AI price data" [data-ai-price]: per market country the saved result is
 *    read (GET) when the modal opens or the country changes; "Fetch" / "Fetch again" queues
 *    a job (POST, 202) and the modal polls the same URL until it is ready or failed.
 *    States: loading, none, progress, result (or "nothing reliable found"), failed, limit
 *    reached (429 + upgrade link). "Use $x" only fills the price field of the own-product
 *    form (or copies the price) — the tool never saves a price;
 *  - VEN-010c AI social posts [data-ai-social]: see bindSocial.
 */
import { http } from '../../core/http';
import { notify } from '../../core/notify';
import { $ } from '../../core/select2-lib.js';

const busy = (button, on) => {
    if (!button) {
        return;
    }

    button.toggleAttribute('data-loading', on);
    button.setAttribute('aria-busy', on ? 'true' : 'false');
    button.disabled = on;
};

const show = (root, state) => {
    ['loading', 'result', 'empty', 'limit', 'error'].forEach((name) => {
        const node = root.querySelector(`[data-ai-${name}]`);

        if (node) {
            node.hidden = name !== state;
        }
    });
};

const fail = (root, error, texts) => {
    if (error?.status === 429 && error.payload?.data?.quota) {
        root.querySelector('[data-ai-limit-text]').textContent = error.payload.message ?? '';
        root.querySelector('[data-ai-quota]').textContent = error.payload.data.quota.label ?? '';
        show(root, 'limit');

        return;
    }

    root.querySelector('[data-ai-error]').textContent = error?.payload?.message || texts.textGeneric;
    show(root, 'error');
};

const copy = async (text) => {
    try {
        await navigator.clipboard.writeText(text);

        return true;
    } catch {
        return false;
    }
};

const label = (button, text) => {
    const node = button?.querySelector('.ui-btn-label');

    if (node) {
        node.textContent = text;
    }
};

function bindPrice(root) {
    const modal = root.closest('[role="dialog"]') ?? document;
    const fetchButton = modal.querySelector('[data-ai-price-fetch]');
    const use = modal.querySelector('[data-ai-price-use]');
    const select = root.querySelector('select[name="ai_price_country"]');
    const sources = root.querySelector('[data-ai-sources]');
    const template = root.querySelector('template[data-ai-source]');
    const limit = root.querySelector('[data-ai-limit]');
    const texts = root.dataset;
    const pollMs = Number(texts.pollMs) || 3000;
    let timer = null;
    let loaded = false;
    let suggested = null;
    let ticket = 0;

    const state = (name) => {
        root.querySelectorAll('[data-ai-state]').forEach((node) => {
            node.hidden = node.dataset.aiState !== name;
        });
    };

    const stat = (name, value) => {
        root.querySelector(`[data-ai-stat="${name}"]`).textContent = value ?? '—';
    };

    const renderResult = (result) => {
        const box = root.querySelector('[data-ai-result]');
        box.hidden = !result;
        suggested = null;
        use.hidden = true;

        if (!result) {
            return;
        }

        const empty = !result.sample_size;
        root.querySelector('[data-ai-age]').textContent = texts.textAge.replace('__AGE__', result.age ?? '');
        root.querySelector('[data-ai-stale]').hidden = !result.stale;
        root.querySelector('[data-ai-sample]').textContent = empty ? '' : texts.textSample.replace('__COUNT__', result.sample_size);
        root.querySelector('[data-ai-result-empty]').hidden = !empty;
        root.querySelector('[data-ai-result-body]').hidden = empty;
        const rejected = root.querySelector('[data-ai-rejected]');
        rejected.hidden = !result.rejected_label;
        rejected.textContent = result.rejected_label ?? '';
        root.querySelector('[data-ai-searched]').textContent = result.identity?.query ? texts.textSearched.replace('__QUERY__', result.identity.query) : '';

        if (empty) {
            return;
        }

        ['min', 'median', 'max', 'own_price', 'suggested'].forEach((name) => stat(name, result[name]));
        root.querySelector('[data-ai-basis]').textContent = result.basis_label ?? '';
        sources.replaceChildren(...result.sources.map((source) => {
            const node = template.content.firstElementChild.cloneNode(true);
            node.querySelector('[data-source-link]').href = source.url;
            node.querySelector('[data-source-name]').textContent = source.source;
            node.querySelector('[data-source-title]').textContent = source.title;
            node.querySelector('[data-source-price]').textContent = source.price;
            node.querySelector('[data-source-original]').textContent = source.original ?? '';
            const meta = node.querySelector('[data-source-meta]');
            const chips = [texts.textConfidence.replace('__PERCENT__', Math.round(source.confidence * 100))];

            if (source.in_stock !== null) {
                chips.push(source.in_stock ? texts.textInStock : texts.textOutOfStock);
            }

            meta.replaceChildren(...chips.map((chip) => Object.assign(document.createElement('span'), { textContent: chip })));

            return node;
        }));

        if (result.suggested_amount !== null) {
            suggested = { amount: result.suggested_amount, label: result.suggested };
            label(use, texts.textUse.replace('__PRICE__', result.suggested));
            use.hidden = false;
        }
    };

    const render = (price) => {
        clearTimeout(timer);
        limit.hidden = true;
        renderResult(price.result);
        label(fetchButton, price.has_result ? texts.textAgain : texts.textFetch);

        if (price.active) {
            root.querySelector('[data-ai-stage]').textContent = price.stage_label ?? '';
            root.querySelector('[data-ai-percent]').textContent = `${price.progress ?? 0}%`;
            root.querySelector('[data-ai-progress]').value = price.progress ?? 0;
            state('progress');
            busy(fetchButton, true);
            timer = setTimeout(() => load(true), pollMs);

            return;
        }

        busy(fetchButton, false);

        if (price.status === 'failed') {
            root.querySelector('[data-ai-error]').textContent = price.error || texts.textGeneric;
            state('failed');
        } else {
            state(price.has_result ? 'ready' : 'none');
        }
    };

    async function load(silent = false) {
        const mine = ++ticket;

        if (!silent) {
            clearTimeout(timer);
            renderResult(null);
            state('loading');
        }

        try {
            const { data } = await http.get(texts.url, { country_id: select.value }, { silent: true, toast: false });

            if (mine !== ticket) {
                return;
            }

            root.querySelector('[data-ai-quota]').textContent = data.quota?.label ?? '';
            render(data.price);
        } catch (error) {
            if (mine !== ticket) {
                return;
            }

            root.querySelector('[data-ai-error]').textContent = error?.payload?.message || texts.textGeneric;
            state('failed');
            busy(fetchButton, false);
        }
    }

    const open = () => {
        if (!loaded) {
            loaded = true;
            load();
        }
    };

    document.addEventListener('click', (event) => {
        if (event.target.closest?.('[data-overlay-open="product-ai-price-modal"]')) {
            open();
        }
    });
    $(select).on('change', () => load());

    fetchButton?.addEventListener('click', async () => {
        busy(fetchButton, true);
        ticket++;

        try {
            const { data } = await http.post(texts.url, { country_id: select.value }, { silent: true, toast: false });
            root.querySelector('[data-ai-quota]').textContent = data.quota?.label ?? '';
            render(data.price);
        } catch (error) {
            busy(fetchButton, false);

            if (error?.status === 429 && error.payload?.data?.quota) {
                root.querySelector('[data-ai-limit-text]').textContent = error.payload.message ?? '';
                root.querySelector('[data-ai-quota]').textContent = error.payload.data.quota.label ?? '';
                limit.hidden = false;

                return;
            }

            root.querySelector('[data-ai-error]').textContent = error?.payload?.message || texts.textGeneric;
            state('failed');
        }
    });

    use?.addEventListener('click', async () => {
        if (suggested === null) {
            return;
        }

        const field = document.querySelector('form input[name="price"]');

        if (field) {
            field.value = suggested.amount;
            field.dispatchEvent(new Event('input', { bubbles: true }));
            field.dispatchEvent(new Event('change', { bubbles: true }));
            modal.querySelector('[data-overlay-close]')?.click();
            field.focus();

            return;
        }

        await copy(suggested.amount);
        notify.success(texts.textCopied.replace('__PRICE__', suggested.label));
    });

    if ('aiAutoload' in root.dataset) {
        document.querySelector('[data-overlay-open="product-ai-price-modal"]')?.click();
    }
}

function bindSocial(root) {
    const modal = root.closest('[role="dialog"]') ?? document;
    const generate = modal.querySelector('[data-ai-social-generate]');
    const copyButton = modal.querySelector('[data-ai-social-copy]');
    const text = root.querySelector('textarea[name="ai_social_text"]');
    const image = root.querySelector('[data-ai-social-image]');
    const download = root.querySelector('[data-ai-social-download]');
    const noImage = root.querySelector('[data-ai-social-no-image]');
    const texts = root.dataset;
    generate.hidden = false;

    generate.addEventListener('click', async () => {
        const platform = root.querySelector('[data-ai-social-platform]:checked')?.value;
        const locale = root.querySelector('select[name="ai_social_locale"]')?.value;
        busy(generate, true);
        copyButton.hidden = true;
        show(root, 'loading');

        try {
            const { data } = await http.post(root.dataset.url, { platform, locale }, { silent: true, toast: false });
            const post = data.post;
            text.value = post.text;
            text.setAttribute('dir', ['ar', 'fa', 'he', 'ur'].includes(post.locale) ? 'rtl' : 'ltr');
            root.querySelector('[data-ai-social-media]').hidden = !post.image;
            noImage.hidden = Boolean(post.image);

            if (post.image) {
                image.src = post.image;
                download.href = post.image;
            }

            root.querySelector('[data-ai-quota]').textContent = data.quota?.label ?? '';
            generate.querySelector('.ui-btn-label').textContent = generate.dataset.labelAgain;
            copyButton.hidden = false;
            show(root, 'result');
        } catch (error) {
            fail(root, error, texts);
        } finally {
            busy(generate, false);
        }
    });

    copyButton.addEventListener('click', async () => {
        if (await copy(text.value)) {
            notify.success(texts.textCopied);
        } else {
            text.select();
        }
    });
}

export default function initAiTools() {
    document.querySelectorAll('[data-ai-price]:not([data-ai-bound])').forEach((root) => {
        root.dataset.aiBound = '';
        bindPrice(root);
    });
    document.querySelectorAll('[data-ai-social]:not([data-ai-bound])').forEach((root) => {
        root.dataset.aiBound = '';
        bindSocial(root);
    });
}
