/**
 * "Translate" modal of one product (decision #218, design 346:12493) [data-pa-translate]:
 *  - Setup: source language, target languages (state chips), field groups (coverage dots),
 *    Overwrite manual edits / Keep brand terms; ≥ 1 language and ≥ 1 field;
 *  - Translate: the existing preview route once per language (nothing saved) with a row
 *    per language (Queued → Running → Done / Failed + Retry);
 *  - Preview: language tabs, Field | Source | Translation (editable, max length + counter)
 *    | Changed / New / Same; empty translation = error;
 *  - Apply: the existing apply route (stay=1) with the ticked fields only → Applied state
 *    with refreshed indicators.
 * The server decides what may be written; nothing is translated here.
 */
import { http } from '../../../core/http';
import { toggleRich } from '../../ui/rich-editor.js';
import { busy, fill, footer } from './shared';

const el = (tag, className = '', text = null) => {
    const node = document.createElement(tag);

    if (className) {
        node.className = className;
    }

    if (text !== null) {
        node.textContent = text;
    }

    return node;
};

const RTL = ['ar', 'he', 'fa', 'ur'];

export default function bindTranslate(root) {
    const form = root.querySelector('[data-translate-form]');
    const texts = root.querySelector('[data-translate-texts]').dataset;
    const groups = JSON.parse(root.dataset.groups || '{}');
    const groupLabels = JSON.parse(root.dataset.groupLabels || '{}');
    const languages = JSON.parse(root.dataset.languages || '{}');
    const maxLength = JSON.parse(root.dataset.max || '{}');
    const locked = root.hasAttribute('data-locked');
    const run = footer(root, '[data-translate-run]');
    const apply = footer(root, '[data-translate-apply]');
    const back = footer(root, '[data-translate-back]');
    let results = {};
    let sources = {};
    let current = {};
    let activeLocale = null;

    const groupOf = (field) => Object.keys(groups).find((group) => groups[group].includes(field)) ?? field;

    const state = (name) => {
        root.querySelectorAll('[data-translate-state]').forEach((node) => {
            node.hidden = node.dataset.translateState !== name;
        });
        form.hidden = name === 'running';
        run.hidden = name === 'preview';
        apply.hidden = name !== 'preview';
        back.hidden = name !== 'preview';
        run.disabled = locked || name === 'running';
    };

    /* <x-ui::switch> posts a hidden 0 under the same name, so form.elements[name] is a list. */
    const isOn = (name) => form.querySelector(`input[type="checkbox"][name="${name}"]`)?.checked ?? false;

    const picked = (selector) => [...form.querySelectorAll(`${selector}:checked`)].map((input) => input.value);

    const words = () => {
        const node = root.querySelector('[data-words]');
        const map = JSON.parse(node.dataset.wordsMap || '{}');
        const total = picked('[data-translate-field]').reduce((sum, group) => sum + (map[group] ?? 0), 0) * Math.max(1, picked('[data-translate-locale]').length);
        node.textContent = [fill(node.dataset.template, { WORDS: total.toLocaleString() }), node.dataset.provider].filter(Boolean).join(' · ');
    };

    const validate = () => {
        const locales = picked('[data-translate-locale]');
        const fields = picked('[data-translate-field]');
        form.querySelector('[data-locale-error]').hidden = locales.length > 0;
        form.querySelector('[data-field-error]').hidden = fields.length > 0;

        return locales.length > 0 && fields.length > 0;
    };

    const runRow = (locale) => {
        const row = root.querySelector('template[data-running-row]').content.firstElementChild.cloneNode(true);
        row.dataset.locale = locale;

        return row;
    };

    const setRow = (row, status) => {
        const name = languages[row.dataset.locale] ?? row.dataset.locale;
        row.querySelector('[data-row-title]').textContent = `${name} · ${texts[status]}`;
        row.querySelector('[data-row-bar]').value = status === 'queued' ? 5 : status === 'running' ? 55 : 100;
        const chip = row.querySelector('[data-row-chip]');
        chip.dataset.tone = { queued: 'warning', running: 'brand', done: 'success', failed: 'danger' }[status];
        chip.textContent = texts[status];
        row.querySelector('[data-row-retry]')?.remove();
    };

    const previewOne = async (locale, row) => {
        setRow(row, 'running');

        try {
            const response = await http.post(root.dataset.previewUrl, {
                locales: [locale],
                fields: picked('[data-translate-field]'),
                source: form.elements.source?.value,
                overwrite: isOn('overwrite') ? 1 : 0,
                keep_terms: isOn('keep_terms') ? 1 : 0,
            }, { toast: false });
            results[locale] = response?.data?.translations?.[locale] ?? {};
            sources[locale] = response?.data?.sources?.[locale] ?? {};
            current[locale] = response?.data?.current?.[locale] ?? {};
            setRow(row, 'done');

            return true;
        } catch (error) {
            setRow(row, 'failed');
            const retry = el('button', 'pa-link-btn', texts.retry);
            retry.type = 'button';
            retry.dataset.rowRetry = '';
            retry.title = error?.payload?.message ?? texts.generic;
            retry.addEventListener('click', async () => {
                if (await previewOne(locale, row)) {
                    finishIfDone();
                }
            });
            row.append(retry);

            return false;
        }
    };

    let pending = [];

    const finishIfDone = () => {
        const done = Object.keys(results).length;
        const percent = Math.round((done / Math.max(1, pending.length)) * 100);
        root.querySelector('[data-running-percent]').textContent = `${percent}%`;
        root.querySelector('[data-running-bar]').value = Math.max(5, percent);

        if (done === pending.length && done > 0) {
            renderPreview();
        }
    };

    const translate = async () => {
        if (!validate()) {
            return;
        }

        pending = picked('[data-translate-locale]');
        results = {};
        sources = {};
        current = {};
        const section = root.querySelector('[data-translate-state="running"]');
        const title = section.querySelector('[data-running-title]');
        title.textContent = fill(title.dataset.template, { FIELDS: picked('[data-translate-field]').length, LANGUAGES: pending.length });
        const rows = pending.map((locale) => runRow(locale));
        rows.forEach((row) => setRow(row, 'queued'));
        section.querySelector('[data-running-rows]').replaceChildren(...rows);
        state('running');
        busy(run, true);

        for (const [index, locale] of pending.entries()) {
            await previewOne(locale, rows[index]);
            finishIfDone();
        }

        busy(run, false);

        if (Object.keys(results).length === 0) {
            run.disabled = false;
            run.hidden = false;
        }
    };

    const renderRows = () => {
        const tbody = root.querySelector('[data-preview-rows]');
        const items = results[activeLocale] ?? {};
        const rtl = RTL.includes(activeLocale);
        const head = root.querySelector('[data-col-target]');
        head.textContent = fill(head.dataset.template, { L: languages[activeLocale] ?? activeLocale });
        const sourceHead = root.querySelector('[data-col-source]');
        const sourceCode = form.elements.source?.value;
        sourceHead.textContent = fill(sourceHead.dataset.template, { L: languages[sourceCode] ?? sourceCode ?? '' });
        tbody.replaceChildren(...Object.entries(items).flatMap(([key, fields]) => Object.entries(fields).map(([field, text]) => {
            const group = groupOf(field);
            const tr = el('tr');
            tr.dataset.key = `${activeLocale}|${key}|${field}`;
            const label = key === 'product' ? (groupLabels[group] ?? field) : `${texts.variant} · ${groupLabels[group] ?? field}`;
            tr.append(el('td', 'font-medium', label));
            const source = el('td', 'pa-tr-source', new DOMParser().parseFromString(sources[activeLocale]?.[key]?.[field] ?? '', 'text/html').body.textContent ?? '');
            source.dir = 'auto';
            tr.append(source);
            const cell = el('td');
            const area = el('textarea', 'ui-control pa-tr-input');
            area.rows = ['description', 'meta_description', 'summary'].includes(field) ? 4 : 2;
            area.value = text;
            area.dir = rtl ? 'rtl' : 'ltr';
            area.lang = activeLocale;
            const max = maxLength[group] ?? null;

            if (max) {
                area.maxLength = max;
            }

            const meta = el('span', 'pa-tr-meta');
            const counter = el('span', 'pa-muted', '');
            const error = el('span', 'pa-error', '');
            error.hidden = true;
            meta.append(error, counter);
            const update = () => {
                results[activeLocale][key][field] = area.value;
                counter.textContent = max ? `${area.value.length} / ${max}` : '';
                const empty = area.value.trim() === '';
                error.textContent = empty ? texts.empty : '';
                error.hidden = !empty;
                area.setAttribute('aria-invalid', empty ? 'true' : 'false');
                const before = current[activeLocale]?.[key]?.[field] ?? '';
                chip.dataset.tone = before === '' ? 'info' : before.trim() === area.value.trim() ? 'neutral' : 'warning';
                chip.textContent = before === '' ? texts.new : before.trim() === area.value.trim() ? texts.same : texts.changed;
            };
            const chipCell = el('td');
            const chip = el('span', 'pa-chip');
            chipCell.append(chip);
            area.addEventListener('input', update);
            cell.append(area, meta);

            if (field === 'description') {
                const host = root.querySelector('template[data-translate-editor]').content.firstElementChild.cloneNode(true);
                cell.prepend(host);
                toggleRich(host, area, true);
            }

            tr.append(cell, chipCell);
            update();

            return tr;
        })));
    };

    const renderPreview = () => {
        const locales = Object.keys(results);
        activeLocale = locales.includes(activeLocale) ? activeLocale : locales[0];
        const tabs = root.querySelector('[data-preview-tabs]');
        tabs.replaceChildren(...locales.map((locale) => {
            const tab = el('button', 'pa-tab', languages[locale] ?? locale);
            tab.type = 'button';
            tab.setAttribute('role', 'tab');
            tab.setAttribute('aria-selected', locale === activeLocale ? 'true' : 'false');
            tab.addEventListener('click', () => {
                activeLocale = locale;
                renderPreview();
            });

            return tab;
        }));
        renderRows();
        const label = apply.querySelector('.ui-btn-label') ?? apply;
        label.textContent = fill(texts.applyLabel, { COUNT: locales.length });
        state('preview');
    };

    const applyAll = async () => {
        const empty = Object.values(results).some((items) => Object.values(items).some((fields) => Object.values(fields).some((text) => String(text).trim() === '')));

        if (empty) {
            renderRows();
            root.querySelector('.pa-tr-input[aria-invalid="true"]')?.focus();

            return;
        }

        busy(apply, true);

        try {
            const response = await http.post(root.dataset.applyUrl, { translations: results, overwrite: isOn('overwrite') ? 1 : 0, stay: 1 });
            const overview = response?.data?.overview;

            if (overview) {
                Object.entries(overview.languages ?? {}).forEach(([locale, value]) => {
                    const chip = form.querySelector(`[data-locale-chip="${locale}"]`);

                    if (chip && value.status === 'translated') {
                        chip.dataset.tone = 'success';
                        chip.textContent = texts.translated;
                    }
                });
                Object.entries(overview.coverage ?? {}).forEach(([group, map]) => {
                    Object.entries(map).forEach(([locale, on]) => form.querySelector(`[data-dot="${group}|${locale}"]`)?.toggleAttribute('data-on', on));
                });
            }

            root.querySelector('[data-applied-title]').textContent = fill(texts.applied, { COUNT: Object.keys(results).length });
            state('applied');
            form.hidden = false;
            run.hidden = false;
        } catch {
            // Validation / provider errors shown by the http client.
        } finally {
            busy(apply, false);
        }
    };

    form.addEventListener('change', () => {
        words();
        validate();
    });
    run?.addEventListener('click', () => {
        if (!locked) {
            translate();
        }
    });
    apply?.addEventListener('click', applyAll);
    back?.addEventListener('click', () => state('setup'));

    words();

    if (!locked) {
        state('setup');
    }
}
