/**
 * Customer notifications page ({store}/account/inbox, storefront shell spec section 5):
 * - older rows load when the list end scrolls into view (the "show older" link is the
 *   no-JS fallback): skeleton while loading, error + retry when it fails; a day group that
 *   continues the last one is merged into it;
 * - "Mark all read" posts in place: rows lose the unread fill and dot, the chip says
 *   "All caught up", every bell badge on the page goes away.
 * Rows are plain links (the server marks the row read and opens its target).
 */
import { http } from '../../core/http';
import { notify } from '../../core/notify';
import { initReveal } from '../../core/reveal';

export function initInbox(root) {
    const list = root.querySelector('[data-inbox-list]');
    const more = root.querySelector('[data-inbox-more]');
    const skeleton = root.querySelector('[data-inbox-skeleton]');
    const error = root.querySelector('[data-inbox-error]');
    let loading = false;
    let observer = null;

    const setUnread = (count) => {
        const chip = root.querySelector('[data-inbox-chip]');
        const button = root.querySelector('[data-inbox-read-all] button');

        if (chip) {
            chip.textContent = count > 0 ? root.dataset.textUnread.replace('__N__', String(count)) : root.dataset.textCaughtUp;
            chip.classList.toggle('is-clear', count === 0);
        }

        if (button) {
            button.disabled = count === 0;
        }

        document.querySelectorAll('[data-inbox-count]').forEach((badge) => {
            badge.textContent = count > 9 ? '9+' : String(count);
            badge.hidden = count === 0;
        });
    };

    const append = (html) => {
        const holder = document.createElement('div');
        holder.innerHTML = html;

        holder.querySelectorAll('[data-inbox-group]').forEach((group) => {
            const groups = list.querySelectorAll('[data-inbox-group]');
            const last = groups[groups.length - 1];

            if (last && last.dataset.inboxGroup === group.dataset.inboxGroup) {
                last.querySelector('.sf-inbox-card').append(...group.querySelectorAll('.sf-inbox-card > li'));
            } else {
                list.append(group);
            }
        });

        initReveal(list);
    };

    const loadMore = async () => {
        const next = more?.dataset.next;

        if (loading || !next) {
            return;
        }

        loading = true;
        error.hidden = true;
        more.hidden = true;
        const placeholder = skeleton.content.firstElementChild.cloneNode(true);
        list.after(placeholder);

        try {
            const payload = await http.get(next, null, { silent: true, toast: false });
            append(payload.data.html);
            setUnread(Number(payload.data.unread_count ?? 0));
            more.dataset.next = payload.data.next ?? '';
            more.querySelector('[data-inbox-more-btn]')?.setAttribute('href', payload.data.next ?? '#');
            more.hidden = !payload.data.next;

            if (!payload.data.next) {
                observer?.disconnect();
            }
        } catch {
            error.hidden = false;
        } finally {
            placeholder.remove();
            loading = false;
        }
    };

    if (more && list) {
        more.querySelector('[data-inbox-more-btn]')?.addEventListener('click', (event) => {
            event.preventDefault();
            loadMore();
        });
        root.querySelector('[data-inbox-retry]')?.addEventListener('click', loadMore);

        /* The list end is near (or already passed, e.g. after a jump to the page end): load more. */
        const nearEnd = () => !more.hidden && more.dataset.next && more.getBoundingClientRect().top < window.innerHeight + 240;

        if ('IntersectionObserver' in window) {
            observer = new IntersectionObserver((entries) => entries.some((entry) => entry.isIntersecting) && loadMore(), { rootMargin: '0px 0px 240px 0px' });
            observer.observe(more);
        }

        let ticking = false;
        window.addEventListener(
            'scroll',
            () => {
                if (ticking) {
                    return;
                }

                ticking = true;
                requestAnimationFrame(() => {
                    ticking = false;

                    if (nearEnd()) {
                        loadMore();
                    }
                });
            },
            { passive: true },
        );
    }

    const form = root.querySelector('[data-inbox-read-all]');

    form?.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = form.querySelector('button');
        button.disabled = true;

        try {
            const payload = await http.post(form.action, new FormData(form), { followRedirect: false, toast: false });
            root.querySelectorAll('[data-inbox-row].is-unread').forEach((row) => row.classList.remove('is-unread'));
            root.querySelectorAll('[data-inbox-dot]').forEach((dot) => dot.remove());
            setUnread(0);
            notify.success(payload?.message || root.dataset.textAllRead);
        } catch {
            button.disabled = false;
        }
    });
}
