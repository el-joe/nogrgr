/**
 * Vendor › Notifications (page key "vendor-notifications", VEN-090, Figma 12:17282):
 *  - rows page in from the Yajra inbox endpoint (start / length) as the list end scrolls
 *    into view (infinite paging), with skeleton rows, error + retry and the empty state;
 *  - chips (All · Unread · category) filter the feed (?category= / ?state=);
 *  - "Mark as read" PATCHes one row in place; "Mark all as read" (data-ajax form) clears
 *    every row; counts (chips, "n unread" pill) refresh from the counts endpoint;
 *  - a live notification (Reverb, through the bell) reloads the feed from the top.
 */
import { http } from '../../core/http';

const PAGE = 15;
const reduced = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

export default function initVendorNotifications(root) {
    const inbox = root.querySelector('[data-inbox]');

    if (!inbox) {
        return;
    }

    const card = inbox.querySelector('[data-inbox-card]');
    const list = inbox.querySelector('[data-inbox-list]');
    const loading = inbox.querySelector('[data-inbox-loading]');
    const empty = inbox.querySelector('[data-inbox-empty]');
    const error = inbox.querySelector('[data-inbox-error]');
    const end = inbox.querySelector('[data-inbox-end]');
    const sentinel = inbox.querySelector('[data-inbox-sentinel]');
    const chips = [...inbox.querySelectorAll('[data-inbox-chip]')];
    const state = { category: '', state: '', start: 0, total: null, busy: false, draw: 0, controller: null };

    const setBusy = (busy) => {
        state.busy = busy;
        card.setAttribute('aria-busy', String(busy));
        list.setAttribute('aria-busy', String(busy));
        loading.hidden = !busy;
    };

    const query = () => {
        const params = new URLSearchParams({
            draw: String(++state.draw),
            start: String(state.start),
            length: String(PAGE),
            'columns[0][data]': 'notification',
            'columns[1][data]': 'created_at',
            'order[0][column]': '1',
            'order[0][dir]': 'desc',
        });

        if (state.category) {
            params.set('category', state.category);
        }

        if (state.state) {
            params.set('state', state.state);
        }

        return `${inbox.dataset.url}?${params}`;
    };

    const done = () => state.total !== null && state.start >= state.total;

    async function load(reset = false) {
        if (reset) {
            state.controller?.abort();
            state.start = 0;
            state.total = null;
            list.replaceChildren();
            setBusy(false);
        }

        if (state.busy || done()) {
            return;
        }

        setBusy(true);
        error.hidden = true;
        empty.hidden = true;
        end.hidden = true;
        const mine = new AbortController();
        state.controller = mine;

        try {
            const response = await fetch(query(), {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                signal: mine.signal,
            });

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            const payload = await response.json();

            if (state.controller !== mine) {
                return;
            }
            const rows = payload.data ?? [];
            state.total = Number(payload.recordsFiltered ?? rows.length);
            state.start += rows.length;

            const fragment = document.createElement('template');
            fragment.innerHTML = rows.map((row) => row.notification).join('');
            [...fragment.content.children].forEach((row, index) => {
                if (!reduced()) {
                    row.classList.add('vnd-inbox-enter');
                    row.style.animationDelay = `${Math.min(index, 8) * 40}ms`;
                }
            });
            list.append(fragment.content);

            empty.hidden = state.total > 0;
            end.hidden = !(done() && state.total > PAGE);

            if (rows.length === 0) {
                state.total = state.start;
            }
        } catch (exception) {
            if (exception?.name !== 'AbortError') {
                error.hidden = false;
            }
        } finally {
            if (state.controller === mine) {
                setBusy(false);
            }
        }

        if (state.controller !== mine) {
            return;
        }

        // Keep filling while the sentinel is still on screen (short pages, tall screens).
        if (!done() && error.hidden && sentinel.getBoundingClientRect().top < window.innerHeight + 200) {
            load();
        }
    }

    async function refreshCounts() {
        try {
            const { data } = await http.get(inbox.dataset.countsUrl, undefined, { silent: true });
            const format = new Intl.NumberFormat(document.documentElement.lang || undefined);
            chips.forEach((chip) => {
                const key = chip.dataset.inboxChip;
                const value = key === 'all' ? data.all : key === 'unread' ? data.unread : (data.categories?.[key] ?? 0);
                chip.querySelector('[data-chip-count]').textContent = format.format(value);
            });
            root.querySelectorAll('[data-unread-pill]').forEach((pill) => {
                pill.hidden = data.unread === 0;
                const label = data.unread === 1 ? inbox.dataset.unreadOne : inbox.dataset.unreadMany;
                pill.textContent = label.replace(':count', format.format(data.unread));
            });
            root.querySelectorAll('[data-notification-mark-all-page]').forEach((form) => (form.hidden = data.unread === 0));
        } catch {
            // counts stay as they were
        }
    }

    chips.forEach((chip) => {
        chip.addEventListener('click', () => {
            chips.forEach((other) => other.setAttribute('aria-pressed', String(other === chip)));
            state.category = chip.dataset.category;
            state.state = chip.dataset.state;
            load(true);
        });
    });

    inbox.addEventListener('click', async (event) => {
        if (event.target.closest('[data-inbox-retry]')) {
            load();

            return;
        }

        const mark = event.target.closest('[data-notification-mark]');

        if (!mark || mark.hasAttribute('data-loading')) {
            return;
        }

        event.preventDefault();
        mark.setAttribute('data-loading', '');

        try {
            await http.patch(mark.dataset.url, { read: mark.dataset.read });
            const row = mark.closest('[data-notification-id]');

            if (state.state === 'unread') {
                row?.remove();
            } else {
                row?.removeAttribute('data-unread');
                row?.querySelector('.vnd-inbox-new')?.remove();
                mark.remove();
            }

            window.dispatchEvent(new CustomEvent('panel-notifications:changed'));
            refreshCounts();
        } catch {
            mark.removeAttribute('data-loading');
        }
    });

    document.addEventListener('ajax:success', (event) => {
        if (event.target.matches?.('[data-notification-mark-all-page]')) {
            window.dispatchEvent(new CustomEvent('panel-notifications:changed'));
            load(true);
            refreshCounts();
        }
    });

    window.addEventListener('panel-notifications:received', () => {
        load(true);
        refreshCounts();
    });
    window.addEventListener('panel-notifications:changed', (event) => {
        if (event.detail?.source === 'bell') {
            load(true);
            refreshCounts();
        }
    });

    if ('IntersectionObserver' in window) {
        new IntersectionObserver((entries) => entries.some((entry) => entry.isIntersecting) && load(), { rootMargin: '200px 0px' }).observe(sentinel);
    }

    const initial = new URL(window.location.href).searchParams.get('category');
    const chip = initial ? chips.find((item) => item.dataset.inboxChip === initial) : null;
    chip ? chip.click() : load(true);
}
