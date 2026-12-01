/**
 * Vendor list queues (Orders 12:15191, Customers 12:15544): the "N … matched" line under the
 * table title follows the table's filtered total, "download report" links carry the active
 * filters, and the KPI swipe row also scrolls with a mouse drag (touch keeps native swipe).
 *
 *   <p data-queue-count="<table id>" data-count-text="… :count …">
 *   <a data-export-for="<table id>" href="…/export">
 *   <section data-drag-scroll>
 */
import { numberLocale } from '../../core/i18n';
import { collectFilters } from '../ui/filters.js';

function bindCounts(root) {
    root.querySelectorAll('[data-queue-count]:not([data-queue-ready])').forEach((line) => {
        line.dataset.queueReady = '';
        const card = document.getElementById(line.dataset.queueCount)?.closest('[data-datatable-card]');
        const number = new Intl.NumberFormat(numberLocale());

        card?.addEventListener('datatable:drawn', (event) => {
            const total = event.detail?.recordsDisplay;

            if (typeof total === 'number') {
                line.textContent = line.dataset.countText.replace(':count', number.format(total));
            }
        });
    });
}

function exportUrl(link) {
    const url = new URL(link.href, window.location.href);
    [...url.searchParams.keys()].forEach((key) => url.searchParams.delete(key));
    Object.entries(collectFilters(link.dataset.exportFor)).forEach(([name, value]) => {
        if (Array.isArray(value)) {
            value.forEach((item) => url.searchParams.append(`${name}[]`, item));
        } else {
            url.searchParams.set(name, value);
        }
    });

    return url.toString();
}

function onExportClick(event) {
    const link = event.target.closest('a[data-export-for]');

    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey) {
        return;
    }

    event.preventDefault();
    window.location.assign(exportUrl(link));
}

function bindDrag(root) {
    root.querySelectorAll('.vnd-stat-row[data-drag-scroll]:not([data-drag-ready])').forEach((row) => {
        row.dataset.dragReady = '';
        let start = null;
        let moved = false;

        row.addEventListener('pointerdown', (event) => {
            if (event.pointerType !== 'mouse' || event.button !== 0 || row.scrollWidth <= row.clientWidth) {
                return;
            }

            start = { x: event.clientX, left: row.scrollLeft };
            moved = false;
        });

        row.addEventListener('pointermove', (event) => {
            if (!start) {
                return;
            }

            const delta = event.clientX - start.x;

            if (!moved && Math.abs(delta) > 4) {
                moved = true;
                row.setPointerCapture(event.pointerId);
                row.classList.add('is-dragging');
            }

            if (moved) {
                row.scrollLeft = start.left - delta;
            }
        });

        const end = (event) => {
            if (start && moved && row.hasPointerCapture(event.pointerId)) {
                row.releasePointerCapture(event.pointerId);
            }

            start = null;
            row.classList.remove('is-dragging');
        };

        row.addEventListener('pointerup', end);
        row.addEventListener('pointercancel', end);
    });
}

let exportBound = false;

export function initQueue(root = document) {
    bindCounts(root);
    bindDrag(root);

    if (!exportBound) {
        exportBound = true;
        document.addEventListener('click', onExportClick);
    }
}
