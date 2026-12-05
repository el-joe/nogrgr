/**
 * Infinite scroll of a server-paged home grid ("Recommended" of Elora and Souqify): the real
 * "See more" link ([data-load-more][data-auto], catalog/listing.js appends the next page) is
 * clicked when it comes within 800px of the viewport; a failed load stops the auto-load until
 * the visitor taps the link again (retry); the link disappears with the last page.
 */
export function initAutoMore(root) {
    if (!('IntersectionObserver' in window)) {
        return;
    }

    root.querySelectorAll('[data-load-more][data-auto]:not([data-auto-ready])').forEach((link) => {
        link.dataset.autoReady = '';
        let failed = false;
        const watch = new IntersectionObserver((entries) => {
            if (entries.some((entry) => entry.isIntersecting) && !link.dataset.busy && !failed && !link.closest('div')?.hidden) {
                link.click();
            }
        }, { rootMargin: '800px 0px' });

        new MutationObserver(() => {
            if (!link.dataset.busy) {
                failed = link.querySelector('[data-load-more-label]')?.textContent === link.dataset.errorText;
                watch.unobserve(link);
                watch.observe(link);
            }
        }).observe(link, { attributes: true, attributeFilter: ['data-busy'] });
        link.addEventListener('click', () => {
            failed = false;
        });
        /* A tab switch swapped the grid under a link that may already be on screen. */
        link.addEventListener('auto:recheck', () => {
            failed = false;
            watch.unobserve(link);
            watch.observe(link);
        });
        watch.observe(link);
    });
}
