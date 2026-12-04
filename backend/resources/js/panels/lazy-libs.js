/**
 * Select2 (+ jQuery) and DataTables are fetched only when the given root has an element
 * that needs them (first page load, AJAX fragments, modals). Await the result where the
 * code that follows expects the widgets to be ready.
 */
export async function initSelect2(root = document) {
    if (root.querySelector('select[data-select]')) {
        (await import('./select2')).initSelect2(root);
    }
}

export async function initDataTables(root = document) {
    if (root.querySelector('table[data-datatable]')) {
        (await import('./datatable')).initDataTables(root);
    }
}

export const reloadDataTable = (table) => import('./datatable').then((module) => module.reloadDataTable(table));
