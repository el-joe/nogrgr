/**
 * "Fetch AI price data" modal (decision #218, design 342:11128) [data-pa-price]:
 *  - Countries to search (chips, "All selling countries"), "Include product image in
 *    search" → POST …/ai-price/batch: one History run, one queued job per country;
 *  - running: overall % + one row per country, polled every 3 s (closable — the jobs go on);
 *  - results: market KPIs + suggested price card (server summary), country tabs and the
 *    listings table (store, title, original price, USD, Exact / Similar, found, link);
 *  - partial error banner with "Retry <country>";
 *  - Apply to price list: POST plan → confirm table (old → new customer price, profit
 *    change) → POST apply (price list service, Commerce\Pricing) → toast; Adjust opens
 *    the price list. History tab: View / Re-run.
 * No price is computed here — every figure comes from the server.
 */
import { http } from '../../../core/http';
import { notify, confirmAction } from '../../../core/notify';
import { closeOverlay } from '../../ui/index.js';
import { bindHistory } from './history';
import { bindTabs, busy, fill, footer, footerState, modalOf, poller, setChip, switchInput } from './shared';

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

export default function bindPrice(root) {
    const form = root.querySelector('[data-price-form]');
    const texts = root.querySelector('[data-price-texts]').dataset;
    const states = [...root.querySelectorAll('[data-price-state]')];
    const fetchButton = root.querySelector('[data-price-fetch]');
    const locked = root.hasAttribute('data-locked');
    const requested = new Set();
    let data = { countries: [], summary: null, active: false };
    let tab = null;
    let plan = [];

    const show = (name) => states.forEach((state) => {
        state.hidden = state.dataset.priceState !== name;
    });

    const view = (name) => {
        root.querySelectorAll('[data-price-view]').forEach((node) => {
            node.hidden = node.dataset.priceView !== name;
        });
        const confirm = name === 'confirm';
        footer(root, '[data-confirm-back]')?.toggleAttribute('hidden', !confirm);
        footer(root, '[data-confirm-apply]')?.toggleAttribute('hidden', !confirm);
        footer(root, '[data-run-close]')?.toggleAttribute('hidden', confirm || data.active);
    };

    const checked = () => [...form.querySelectorAll('[data-price-country]:checked')].map((input) => Number(input.value));

    const syncAll = () => {
        const all = form.querySelector('[data-price-all]');
        const boxes = [...form.querySelectorAll('[data-price-country]')];
        all?.setAttribute('aria-pressed', boxes.every((box) => box.checked) ? 'true' : 'false');
        form.querySelector('[data-country-error]').hidden = checked().length > 0;
    };

    const tabs = bindTabs(root, (name) => {
        if (name === 'history') {
            history.load();
        }
    });

    const history = bindHistory(root, {
        onCount: (count) => tabs.setCount(count),
        onReuse: (settings) => {
            form.querySelectorAll('[data-price-country]').forEach((box) => {
                box.checked = (settings.country_ids ?? []).map(Number).includes(Number(box.value));
            });

            if (form.elements.include_image) {
                switchInput(form, 'include_image').checked = settings.include_image !== false;
            }

            syncAll();
            tabs.select('main');
            form.requestSubmit();
        },
    });

    const renderRunning = () => {
        const rows = data.countries.filter((row) => row.active || requested.has(row.country_id));
        const done = rows.filter((row) => !row.active).length;
        const percent = Math.max(5, Math.round((done / Math.max(1, rows.length)) * 100));
        const section = root.querySelector('[data-price-state="running"]');
        const title = section.querySelector('[data-running-title]');
        title.textContent = fill(title.dataset.template, { COUNT: rows.length });
        section.querySelector('[data-running-percent]').textContent = `${percent}%`;
        section.querySelector('[data-running-bar]').value = percent;
        section.querySelector('[data-running-rows]').replaceChildren(...rows.map((row) => {
            const item = el('li', 'pa-running-row');
            const icon = el('span', 'pa-tr-icon', row.iso2);
            const body = el('span', 'grid min-w-0 flex-1 gap-2');
            body.append(el('span', 'pa-running-row-title', `${row.country} · ${row.active ? (row.stage_label ?? '') : (row.status === 'failed' ? texts.failed : texts.done)}`));
            const bar = el('progress', 'pa-progress pa-progress-sm');
            bar.max = 100;
            bar.value = row.active ? (row.progress ?? 5) : 100;
            body.append(bar);
            const chipNode = el('span', 'pa-chip');
            setChip(chipNode, row.active ? (row.status === 'queued' ? 'warning' : 'brand') : (row.status === 'failed' ? 'danger' : 'success'), row.active ? texts[row.status] ?? texts.running : (row.status === 'failed' ? texts.failed : texts.done));
            item.append(icon, body, chipNode);

            return item;
        }));
        show('running');
    };

    const renderPartial = () => {
        const banner = root.querySelector('[data-price-partial]');
        const failed = data.countries.filter((row) => !row.active && row.status === 'failed');
        banner.hidden = failed.length === 0;

        if (failed.length === 0) {
            return;
        }

        const title = banner.querySelector('[data-partial-title]');
        title.textContent = fill(title.dataset.template, { COUNTRIES: failed.map((row) => row.country).join(', ') });
        banner.querySelector('[data-partial-text]').textContent = failed.map((row) => row.error).filter(Boolean).join(' ');
        const retry = banner.querySelector('[data-partial-retry]');

        if (retry) {
            retry.replaceChildren(...failed.map((row) => {
                const button = el('button', 'pa-outline-btn pa-outline-btn-sm', fill(retry.dataset.template, { COUNTRY: row.country }));
                button.type = 'button';
                button.addEventListener('click', () => fetchPrices([row.country_id], button));

                return button;
            }));
        }
    };

    const renderTable = () => {
        const withResult = data.countries.filter((row) => row.has_result);
        tab = withResult.some((row) => row.country_id === tab) ? tab : withResult[0]?.country_id;
        const tabsNode = root.querySelector('[data-country-tabs]');
        tabsNode.replaceChildren(...withResult.map((row) => {
            const button = el('button', 'pa-tab', `${row.country} · ${row.result?.sample_size ?? 0}`);
            button.type = 'button';
            button.setAttribute('role', 'tab');
            button.setAttribute('aria-selected', row.country_id === tab ? 'true' : 'false');
            button.addEventListener('click', () => {
                tab = row.country_id;
                renderTable();
            });

            return button;
        }));
        const current = withResult.find((row) => row.country_id === tab);
        const sources = current?.result?.sources ?? [];
        root.querySelector('[data-listings]').replaceChildren(...sources.map((source) => {
            const tr = el('tr');
            const store = el('td', 'font-medium', source.source);
            const title = el('td', '', source.title ?? '');
            const original = el('td', '', source.original ?? source.price);
            original.dir = 'ltr';
            const usd = el('td', '', source.price);
            usd.dir = 'ltr';
            const match = el('td');
            const chipNode = el('span', 'pa-chip');
            setChip(chipNode, source.match === 'exact' ? 'success' : 'info', source.match === 'exact' ? texts.exact : texts.similar);
            match.append(chipNode);
            const found = el('td', '', source.found ?? '');
            const link = el('td');
            const anchor = el('a', 'pa-link-btn pa-link-ext', texts.open);
            anchor.href = source.url;
            anchor.target = '_blank';
            anchor.rel = 'noopener noreferrer nofollow';
            link.append(anchor);
            tr.append(store, title, original, usd, match, found, link);

            return tr;
        }));
        root.querySelector('[data-listings-empty]').hidden = sources.length > 0;
    };

    const renderResults = () => {
        const summary = data.summary;
        const kpi = (name) => root.querySelector(`[data-kpi="${name}"]`);
        kpi('min').textContent = summary.min ?? '—';
        kpi('min_source').textContent = summary.min_source ?? '';
        kpi('median').textContent = summary.median ?? '—';
        kpi('offers').textContent = fill(kpi('offers').dataset.template, { OFFERS: summary.offers, COUNTRIES: summary.countries });
        kpi('max').textContent = summary.max ?? '—';
        kpi('max_source').textContent = summary.max_source ?? '';
        kpi('own').textContent = summary.own ?? '—';
        const vs = kpi('own_vs');
        const diff = summary.own_vs_median;
        vs.textContent = diff === null || diff === undefined ? '' : diff < 0 ? fill(vs.dataset.below, { P: Math.abs(diff) }) : diff > 0 ? fill(vs.dataset.above, { P: diff }) : vs.dataset.equal;
        const card = root.querySelector('[data-suggest-card]');
        card.hidden = !summary.suggested;
        kpi('suggested').textContent = summary.suggested ?? '';
        kpi('suggested_text').textContent = fill(kpi('suggested_text').dataset.template, { COUNT: summary.suggested_count });
        renderTable();
        const note = modalOf(root)?.querySelector('[data-price-note]');

        if (note && summary.fetched_at) {
            note.textContent = [fill(texts.last, { DATE: summary.fetched_at }), texts.kept].filter(Boolean).join(' · ');
        }

        show('results');
    };

    const render = (payload) => {
        data = payload ?? data;

        if (payload?.quota?.label) {
            const line = root.querySelector('[data-quota-line]');
            const parts = line.textContent.split(' · ');
            line.textContent = [...parts.slice(0, Math.max(0, parts.length - 1)), payload.quota.label].join(' · ');
        }

        footerState(root, data.active);
        fetchButton.disabled = locked || data.active;
        renderPartial();

        if (data.active) {
            renderRunning();

            return;
        }

        requested.clear();

        if (data.summary) {
            renderResults();
        } else {
            show(locked ? 'locked' : 'empty');
        }
    };

    const refresh = async () => {
        try {
            render((await http.get(root.dataset.overviewUrl, null, { toast: false, silent: true }))?.data);
        } catch {
            return true;
        }

        return data.active;
    };

    const poll = poller(root, refresh, Number(root.dataset.pollMs) || 3000);

    async function fetchPrices(ids, button) {
        if (ids.length === 0) {
            form.querySelector('[data-country-error]').hidden = false;

            return;
        }

        busy(button, true);

        try {
            await http.post(root.dataset.fetchUrl, { country_ids: ids, include_image: switchInput(form, 'include_image')?.checked ? 1 : 0 });
            ids.forEach((id) => requested.add(id));
            tabs.setCount(Number(modalOf(root)?.querySelector('[data-pa-history-count]')?.textContent || 0) + 1);
            await refresh();
            poll.start();
        } catch {
            // 429 / 503 / 422 shown by the http client.
        } finally {
            busy(button, false);
            fetchButton.disabled = locked || data.active;
        }
    }

    form.addEventListener('change', syncAll);
    form.querySelector('[data-price-all]')?.addEventListener('click', () => {
        const boxes = [...form.querySelectorAll('[data-price-country]')];
        const all = !boxes.every((box) => box.checked);
        boxes.forEach((box) => {
            box.checked = all;
        });
        syncAll();
    });
    form.addEventListener('submit', (event) => {
        event.preventDefault();

        if (!locked) {
            fetchPrices(checked(), fetchButton);
        }
    });

    root.querySelector('[data-price-apply-open]')?.addEventListener('click', async (event) => {
        const button = event.currentTarget;
        busy(button, true);

        try {
            const response = await http.post(root.dataset.planUrl, {});
            plan = response?.data?.rows ?? [];
        } catch {
            return;
        } finally {
            busy(button, false);
        }

        const title = root.querySelector('[data-confirm-title]');
        const prices = [...new Set(plan.map((row) => row.suggested))];
        title.textContent = fill(title.dataset.template, { PRICE: prices.join(' / ') });
        root.querySelector('[data-confirm-rows]').replaceChildren(...plan.map((row) => {
            const tr = el('tr');
            const now = el('td', '', row.old_customer);
            const after = el('td', 'font-semibold', row.new_customer);
            const change = el('td', row.profit_down ? 'text-danger' : 'text-success', row.profit_change);
            [now, after, change].forEach((cell) => {
                cell.dir = 'ltr';
            });
            tr.append(el('td', 'font-medium', row.country), now, after, change);

            return tr;
        }));
        const apply = footer(root, '[data-confirm-apply]');
        const label = apply?.querySelector('.ui-btn-label') ?? apply;

        if (label) {
            label.textContent = fill(texts.applyCount, { COUNT: plan.length });
        }

        view('confirm');
    });

    footer(root, '[data-confirm-back]')?.addEventListener('click', () => view('main'));
    footer(root, '[data-confirm-apply]')?.addEventListener('click', async (event) => {
        const button = event.currentTarget;
        busy(button, true);

        try {
            await http.post(root.dataset.applyUrl, { country_ids: plan.map((row) => row.country_id) });
            view('main');
            await refresh();
        } catch {
            // Error toast shown by the http client.
        } finally {
            busy(button, false);
        }
    });

    root.querySelector('[data-price-adjust]')?.addEventListener('click', (event) => {
        const url = event.currentTarget.dataset.url;
        const modal = modalOf(root);
        closeOverlay(modal, { force: true });

        if (document.getElementById('price-list-modal')) {
            const opener = document.createElement('button');
            opener.type = 'button';
            opener.hidden = true;
            opener.dataset.remoteModal = 'price-list-modal';
            opener.dataset.url = url;
            document.body.appendChild(opener);
            opener.click();
            opener.remove();
        } else {
            notify.info(texts.generic);
        }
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

    syncAll();
    view('main');
    refresh().then((again) => {
        if (again) {
            poll.start();
        }
    });
}
