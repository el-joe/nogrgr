/**
 * Live sidebar badges (admin / vendor / owner panels).
 *
 * The sidebar root carries data-badges-url (the panel's badge JSON endpoint) and
 * data-badge-label (":count pending", translated). Every row with badge keys renders an
 * <x-ui::nav-badge> slot ([data-nav-badge-slot], data-nav-badge-keys="a b"); a group
 * without its own key lists its children's keys and shows their sum.
 *
 * The counts are re-read when a live notification arrives (`panel-notifications:received`,
 * fired by notification-live.js on every Reverb push), when the tab becomes visible again,
 * and every 60 s while the tab is visible. Requests are silent: a failed refresh keeps the
 * current numbers (no toast every minute).
 */
const INTERVAL_MS = 60_000;
const DEBOUNCE_MS = 1_500;

let root = null;
let url = '';
let timer = null;
let debounce = null;
let inFlight = false;

const display = (count) => (count > 99 ? '99+' : String(count));

function sumFor(keys, counts) {
    return keys.reduce((total, key) => total + (Number.isInteger(counts[key]) ? counts[key] : 0), 0);
}

function labelFor(count) {
    const template = root?.dataset.badgeLabel || ':count';

    return template.replace(':count', String(count));
}

function makeSpan(className, attribute) {
    const span = document.createElement('span');
    span.className = className;
    span.setAttribute(attribute, '');

    return span;
}

/** Adds, updates or removes the badge inside one slot. */
function renderSlot(slot, counts) {
    const keys = (slot.dataset.navBadgeKeys || '').split(' ').filter(Boolean);

    if (keys.length === 0 || !keys.some((key) => key in counts)) {
        return;
    }

    const count = sumFor(keys, counts);

    if (count === 0) {
        slot.replaceChildren();

        return;
    }

    let badge = slot.querySelector('[data-nav-badge]');
    let label = slot.querySelector('[data-nav-badge-label]');

    if (!badge) {
        badge = makeSpan(slot.dataset.badgeClass || '', 'data-nav-badge');
        badge.dataset.navBadge = keys.join(' ');
        badge.setAttribute('aria-hidden', 'true');
        label = makeSpan('sr-only', 'data-nav-badge-label');
        slot.replaceChildren(badge, label);

        if (slot.dataset.badgeDot) {
            const dot = makeSpan(slot.dataset.badgeDot, 'data-nav-badge-dot');
            dot.setAttribute('aria-hidden', 'true');
            slot.append(dot);
        }
    }

    badge.hidden = false;
    badge.textContent = display(count);

    if (label) {
        label.textContent = labelFor(count);
    }
}

export function applySidebarBadges(counts) {
    if (!root || !counts || typeof counts !== 'object') {
        return;
    }

    root.querySelectorAll('[data-nav-badge-slot]').forEach((slot) => renderSlot(slot, counts));
}

async function refresh() {
    if (!url || inFlight || document.visibilityState === 'hidden') {
        return;
    }

    inFlight = true;

    try {
        const response = await fetch(url, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });

        if (response.ok) {
            const payload = await response.json();
            applySidebarBadges(payload?.data?.counts);
        }
    } catch {
        // Offline or the session ended: keep the numbers on screen until the next try.
    } finally {
        inFlight = false;
    }
}

/** Several pushes in a row (bulk actions) cause one request. */
function refreshSoon() {
    window.clearTimeout(debounce);
    debounce = window.setTimeout(refresh, DEBOUNCE_MS);
}

function schedule() {
    window.clearInterval(timer);
    timer = null;

    if (document.visibilityState !== 'hidden') {
        timer = window.setInterval(refresh, INTERVAL_MS);
    }
}

export function initSidebarBadges() {
    if (root) {
        return;
    }

    const sidebar = document.querySelector('[data-sidebar-root][data-badges-url]');

    if (!sidebar || !sidebar.querySelector('[data-nav-badge-slot]')) {
        return;
    }

    root = sidebar;
    url = sidebar.dataset.badgesUrl || '';

    window.addEventListener('panel-notifications:received', refreshSoon);
    document.addEventListener('visibilitychange', () => {
        schedule();

        if (document.visibilityState === 'visible') {
            refreshSoon();
        }
    });

    schedule();
}
