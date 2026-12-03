/**
 * History tab of the social / price action modals (decision #218): GET …/ai-history/{kind}
 * → table (social: date, networks, language, image, by, status; price: date, countries,
 * offers, median, status), View (frozen results of the run), Reuse settings / Re-run
 * (hands the run's settings to the main tab), Delete (social, with confirmation).
 */
import { http } from '../../../core/http';
import { confirmAction } from '../../../core/notify';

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

const chip = (run) => {
    const node = el('span', 'pa-chip', run.status_label);
    node.dataset.tone = run.tone;

    return node;
};

export function bindHistory(root, { icons = {}, onReuse, onCount } = {}) {
    const section = root.querySelector('[data-history]');

    if (!section) {
        return { load: () => {} };
    }

    const kind = section.dataset.kind;
    const texts = section.querySelector('[data-history-texts]').dataset;
    const loading = section.querySelector('[data-history-loading]');
    const empty = section.querySelector('[data-history-empty]');
    const table = section.querySelector('[data-history-table]');
    const rows = section.querySelector('[data-history-rows]');
    const foot = section.querySelector('[data-history-footer]');
    const detail = section.querySelector('[data-history-detail]');
    let runs = [];

    const showList = () => {
        detail.hidden = true;
        table.hidden = runs.length === 0;
        empty.hidden = runs.length !== 0;
        foot.hidden = runs.length === 0;
    };

    const actionButton = (label, className = 'pa-link-btn') => {
        const button = el('button', className, label);
        button.type = 'button';

        return button;
    };

    const view = (run) => {
        detail.querySelector('[data-detail-title]').textContent = texts.detail.replace('__DATE__', run.date);
        const body = detail.querySelector('[data-detail-body]');
        body.replaceChildren();

        if (kind === 'social') {
            const posts = run.results?.posts ?? [];

            if (posts.length === 0) {
                body.append(el('p', 'pa-muted', texts.noResult));
            }

            posts.forEach((post) => {
                const card = el('article', 'pa-post');
                const head = el('header', 'flex flex-wrap items-center gap-2.5');
                const icon = el('span', 'pa-net-icon pa-net-icon-lg');
                icon.dataset.networkBrand = post.platform;
                icon.innerHTML = icons[post.platform] ?? '';
                head.append(icon, el('span', 'pa-post-network', post.platform_label), el('span', 'pa-muted', post.locale.toUpperCase()));
                card.append(head);

                if (post.error) {
                    card.append(el('p', 'pa-post-error', post.error));
                } else {
                    card.append(el('p', 'pa-post-caption', post.caption ?? post.text ?? ''));

                    if ((post.hashtags ?? []).length) {
                        card.append(el('p', 'pa-post-tags', post.hashtags.join(' ')));
                    }

                    if (post.image) {
                        const img = el('img', 'pa-history-image');
                        img.src = post.image;
                        img.alt = '';
                        img.loading = 'lazy';
                        card.append(img);
                    }
                }

                body.append(card);
            });
        } else {
            const countries = run.results?.countries ?? [];

            if (countries.length === 0) {
                body.append(el('p', 'pa-muted', texts.noResult));
            }

            countries.forEach((row) => {
                const card = el('article', 'pa-post');
                card.append(el('p', 'pa-post-network', row.country));

                if (row.failed) {
                    card.append(el('p', 'pa-post-error', row.error ?? ''));
                } else {
                    const line = el('p', 'pa-post-caption');
                    line.dir = 'ltr';
                    line.textContent = [row.min, row.median, row.max].filter(Boolean).join(' · ');
                    card.append(line);

                    if (row.suggested) {
                        card.append(el('p', 'pa-muted', `★ ${row.suggested}`));
                    }

                    (row.sources ?? []).slice(0, 6).forEach((source) => {
                        const link = el('a', 'pa-link-btn', `${source.source} — ${source.title ?? ''}`);
                        link.href = source.url;
                        link.target = '_blank';
                        link.rel = 'noopener noreferrer nofollow';
                        card.append(link);
                    });
                }

                body.append(card);
            });
        }

        table.hidden = true;
        foot.hidden = true;
        empty.hidden = true;
        detail.hidden = false;
        detail.querySelector('[data-detail-back]').focus({ preventScroll: true });
    };

    const remove = async (run) => {
        const ok = await confirmAction({ title: section.dataset.deleteConfirm, danger: true });

        if (!ok) {
            return;
        }

        try {
            const response = await http.delete(`${section.dataset.url}/${run.id}`);
            render(response?.data?.runs ?? []);
        } catch {
            // The http client showed the error toast.
        }
    };

    const render = (list) => {
        runs = list;
        rows.replaceChildren(...runs.map((run) => {
            const tr = el('tr');
            const cells = kind === 'social'
                ? (() => {
                    const networks = el('td');
                    const icons2 = el('span', 'pa-history-nets');
                    (run.summary.networks ?? []).forEach((network) => {
                        const icon = el('span', 'pa-net-icon');
                        icon.dataset.networkBrand = network;
                        icon.innerHTML = icons[network] ?? '';
                        icons2.append(icon);
                    });
                    networks.append(icons2);

                    return [el('td', 'font-medium', run.date), networks, el('td', '', run.summary.languages), el('td', '', run.summary.image ? section.dataset.yes : section.dataset.no), el('td', '', run.by ?? '—')];
                })()
                : [el('td', 'font-medium', run.date), el('td', '', run.summary.countries || '—'), el('td', '', String(run.summary.offers ?? 0)), el('td', '', run.summary.median ?? '—')];
            cells.forEach((cell) => {
                if (cell.textContent && /[\d$]/.test(cell.textContent)) {
                    cell.dir = cell.dir || 'auto';
                }
            });
            const status = el('td');
            status.append(chip(run));
            const actions = el('td');
            const wrap = el('span', 'flex flex-wrap items-center justify-end gap-3');
            const viewButton = actionButton(texts.view);
            viewButton.addEventListener('click', () => view(run));
            const reuseButton = actionButton(texts.reuse);
            reuseButton.addEventListener('click', () => onReuse?.(run.settings ?? {}));
            wrap.append(viewButton, reuseButton);

            if (kind === 'social') {
                const del = el('button', 'pa-icon-danger');
                del.type = 'button';
                del.setAttribute('aria-label', texts.delete);
                del.title = texts.delete;
                del.innerHTML = icons.__trash ?? '×';
                del.addEventListener('click', () => remove(run));
                wrap.append(del);
            }

            actions.append(wrap);
            tr.append(...cells, status, actions);

            return tr;
        }));
        foot.textContent = `${section.dataset.showing.replace('__SHOWN__', runs.length).replace('__TOTAL__', runs.length)} · ${section.dataset.kept}`;
        loading.hidden = true;
        onCount?.(runs.length);
        showList();
    };

    detail.querySelector('[data-detail-back]').addEventListener('click', showList);

    const load = async () => {
        loading.hidden = false;
        table.hidden = true;
        empty.hidden = true;
        detail.hidden = true;

        try {
            const response = await http.get(section.dataset.url, null, { toast: false });
            render(response?.data?.runs ?? []);
        } catch {
            loading.hidden = true;
            empty.hidden = false;
        }
    };

    return { load };
}
