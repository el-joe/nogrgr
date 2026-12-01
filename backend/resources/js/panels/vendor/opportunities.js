/**
 * Today's chances (VEN-015, Figma 12:12050). Runs beside the vendor-catalog module (remote
 * markets / flash sale modals) and adds:
 *  - header "Select your country" (name=country, data-filter-for="opportunities"): sent
 *    to the server with every DataTable request by filters.js, which reloads on change;
 *  - "Add to trending" (PATCH featured) on added cards;
 *  - AI Advertising Studio openers ([data-studio-only]) shown only when the studio modal is
 *    on the page, otherwise their fallback ([data-studio-fallback]) stays and the
 *    "Add to store & create your Ad" CTA reads "Add to store".
 */
import http from '../../core/http';

function studioAvailable() {
    return document.querySelector('[data-ad-studio]') !== null;
}

function syncStudio(root) {
    const studio = studioAvailable();
    root.querySelectorAll('[data-studio-only]').forEach((button) => (button.hidden = !studio));
    root.querySelectorAll('[data-studio-fallback]').forEach((button) => (button.hidden = studio));

    if (!studio) {
        root.querySelectorAll('[data-plain-label]').forEach((button) => {
            const label = button.querySelector('[data-label]');

            if (label) {
                label.textContent = button.dataset.plainLabel;
            }
        });
    }
}

async function toggleTrending(button) {
    if (button.hasAttribute('data-loading') || button.getAttribute('aria-pressed') === 'true') {
        return;
    }

    button.setAttribute('data-loading', '');

    try {
        await http.patch(button.dataset.url, { is_featured: 1 });
        button.setAttribute('aria-pressed', 'true');
        const label = button.querySelector('[data-label]');

        if (label && button.dataset.doneLabel) {
            label.textContent = button.dataset.doneLabel;
        }
    } catch {
        // http already showed the error toast; the tile stays usable for a retry.
    } finally {
        button.removeAttribute('data-loading');
    }
}

export default function initOpportunities(page) {
    const card = page.querySelector('#opportunities')?.closest('[data-datatable-card]');

    card?.addEventListener('datatable:drawn', () => {
        syncStudio(card);
    });

    page.addEventListener('click', (event) => {
        const trending = event.target.closest('[data-trending]');

        if (trending) {
            toggleTrending(trending);
        }
    });

    /* The markets modal body arrives after a fetch: show its "Create ad" once it lands. */
    const modal = document.getElementById('markets-modal');

    if (modal) {
        new MutationObserver(() => syncStudio(modal)).observe(modal, { childList: true, subtree: true });
    }
}
