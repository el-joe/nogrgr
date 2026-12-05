/**
 * Listing helpers: "See more" appends the next page in place (JSON fragment; the link
 * stays a real ?page=n+1 for crawlers / no-JS), sort / category selects apply at once,
 * home "explore your interests" chips swap the grid (home.tab fragment) with skeletons.
 */
import { http } from '../../core/http';
import { initMotion } from '../core/motion/index.js';
import { applyDataVars } from './ui';

const fragmentUrl = (href) => {
    const url = new URL(href, window.location.href);

    if (!url.pathname.includes('/home/tab/')) {
        url.searchParams.set('fragment', '1');
    }

    return url.toString();
};

function skeletons(grid, count = 5) {
    const nodes = Array.from({ length: count }, () => {
        const card = document.createElement('div');
        card.className = 'grid gap-2';
        card.dataset.skeleton = '';
        card.setAttribute('aria-hidden', 'true');
        card.innerHTML = '<span class="eco-skeleton aspect-[240/136]"></span><span class="eco-skeleton h-3 w-3/4"></span><span class="eco-skeleton h-4 w-1/2"></span>';
        return card;
    });
    grid.append(...nodes);

    return () => nodes.forEach((node) => node.remove());
}

const STALE = Symbol('stale');

async function loadInto(grid, href, { replace = false, button = null } = {}) {
    /* A chip switch bumps the generation: a page still in flight for the previous chip is dropped, never mixed in. */
    if (replace) {
        grid.dataset.gen = String(Number(grid.dataset.gen ?? 0) + 1);
    }

    const gen = grid.dataset.gen ?? '0';
    const clear = skeletons(grid, replace ? 10 : 5);

    if (replace) {
        [...grid.children].filter((child) => !child.hasAttribute('data-skeleton')).forEach((child) => child.remove());
    }

    grid.setAttribute('aria-busy', 'true');

    try {
        const payload = await http.get(fragmentUrl(href), null, { toast: false });
        clear();

        if ((grid.dataset.gen ?? '0') !== gen) {
            return STALE;
        }

        const template = document.createElement('template');
        template.innerHTML = payload.html ?? '';
        const added = [...template.content.children];
        grid.append(...added);
        initMotion(grid);
        applyDataVars(grid);
        added[0]?.querySelector('a, button')?.focus({ preventScroll: true });

        return payload.next_url ?? null;
    } catch (error) {
        clear();
        throw error;
    } finally {
        grid.removeAttribute('aria-busy');
    }
}

/** Last page reached: the "that's all" line of the section shows (hidden while more pages follow). */
function toggleEnd(link, done) {
    const end = link.closest('section')?.querySelector('[data-load-end]');

    if (end) {
        end.hidden = !done;
    }
}

function bindLoadMore(link) {
    link.addEventListener('click', async (event) => {
        const grid = document.querySelector(link.dataset.target);

        if (!grid || link.dataset.busy) {
            return;
        }

        event.preventDefault();
        link.dataset.busy = '1';
        const label = link.querySelector('[data-load-more-label]');
        const text = label?.textContent;

        if (label) {
            label.textContent = link.dataset.loadingText;
        }

        try {
            const next = await loadInto(grid, link.href);

            if (next === STALE) {
                return;
            }

            if (next) {
                link.href = next;
            } else {
                link.closest('div').hidden = true;
                toggleEnd(link, true);
            }
        } catch {
            if (label) {
                label.textContent = link.dataset.errorText;
            }
        } finally {
            delete link.dataset.busy;

            if (label && label.textContent === link.dataset.loadingText) {
                label.textContent = text;
            }
        }
    });
}

function bindHomeTabs(section) {
    const grid = section.querySelector('[data-tabs-grid]');
    const tabs = [...section.querySelectorAll('[role="tab"][data-tab-url]')];
    let more = section.querySelector('[data-load-more]');

    tabs.forEach((tab) => tab.addEventListener('click', async () => {
        if (tab.getAttribute('aria-selected') === 'true') {
            return;
        }

        tabs.forEach((other) => other.setAttribute('aria-selected', String(other === tab)));

        /* No auto-load with the previous chip's link while this one is in flight. */
        if (more) {
            more.closest('div').hidden = true;
            toggleEnd(more, false);
        }

        try {
            const next = await loadInto(grid, tab.dataset.tabUrl, { replace: true });

            if (next === STALE) {
                return;
            }
            const empty = section.querySelector('[data-interests-empty]');

            if (empty) {
                empty.hidden = grid.children.length > 0;
            }

            more = section.querySelector('[data-load-more]');

            if (more) {
                more.closest('div').hidden = !next;
                toggleEnd(more, !next && grid.children.length > 0);

                if (next) {
                    more.href = next;
                    more.dispatchEvent(new Event('auto:recheck'));
                }
            }
        } catch {
            /* http.js already showed the error toast */
        }
    }));
}

let facetChipsBound = false;

/** Facet chips of the listing filter row open the filter sheet with their accordion expanded. */
function bindFacetChips() {
    if (facetChipsBound) {
        return;
    }

    facetChipsBound = true;
    document.addEventListener('click', (event) => {
        const chip = event.target.closest('[data-facet-chip]');

        if (!chip) {
            return;
        }

        window.setTimeout(() => {
            const panel = document.querySelector(`#sf-filters [data-facet="${CSS.escape(chip.dataset.facetChip)}"]`);

            if (panel) {
                panel.open = true;
                panel.scrollIntoView({ block: 'nearest', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
            }
        }, 60);
    });
}

export function initListing(root = document) {
    bindFacetChips();

    root.querySelectorAll('[data-load-more]:not([data-ready])').forEach((link) => {
        link.dataset.ready = '';
        bindLoadMore(link);
    });

    root.querySelectorAll('[data-home-tabs]:not([data-ready])').forEach((section) => {
        section.dataset.ready = '';
        bindHomeTabs(section);
    });

    root.querySelectorAll('select[data-auto-filter]:not([data-ready])').forEach((select) => {
        select.dataset.ready = '';
        select.addEventListener('change', () => {
            const url = new URL(window.location.href);
            const name = select.dataset.autoFilter;
            url.searchParams.delete(name);
            url.searchParams.delete('page');

            if (select.value !== '') {
                url.searchParams.set(name, select.value);
            }

            window.location.assign(url.toString());
        });
    });
}
