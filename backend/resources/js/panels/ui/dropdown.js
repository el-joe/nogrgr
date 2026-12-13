/**
 * Dropdowns / menus (x-ui::dropdown, x-ui::row-actions kebabs, user menu, notifications).
 *   <div data-dropdown [data-dropdown-float]>
 *     <button data-dropdown-trigger aria-haspopup="menu" aria-expanded="false" aria-controls="m1">…</button>
 *     <div class="ui-popover" id="m1" data-dropdown-menu role="menu">…[role=menuitem]…</div>
 *   </div>
 *
 * One delegated document listener drives every menu, so rows / cards drawn later by
 * DataTables (paging, filters, reloads) work without re-binding. Click / tap or
 * Enter / Space / ArrowDown opens; Esc, Tab out, outside click or picking an item closes;
 * ↑ ↓ Home End move between items; one menu open at a time.
 *
 * Floating menus (row actions, anything inside a datatable card) use position: fixed from
 * the trigger so no scroll box or card clips them, flip up near the viewport bottom, follow
 * the trigger on scroll / resize and open as a bottom sheet under 640 px. Ancestors that
 * would become the fixed containing block (the cards' hover lift transform, filters,
 * will-change) are neutralised while the menu is open; any containing block left
 * (e.g. backdrop-filter) is measured and compensated.
 */
let bound = false;
let frame = 0;

const GAP = 4;
const EDGE = 8;
const PHONE = '(max-width: 639px)';

const menuOf = (dropdown) => dropdown?.querySelector(':scope > [data-dropdown-menu]');
const triggerOf = (dropdown) => dropdown?.querySelector(':scope > [data-dropdown-trigger]');
const itemsOf = (menu) => [...menu.querySelectorAll('[role="menuitem"]:not([disabled]), [data-menu-item]:not([disabled])')];
const isOpen = (dropdown) => menuOf(dropdown)?.dataset.open !== undefined;
const isFloating = (dropdown) => dropdown.hasAttribute('data-dropdown-float') || Boolean(dropdown.closest('[data-datatable-card]'));

const MENU_PROPS = ['position', 'top', 'left', 'right', 'bottom', 'margin', 'width', 'max-height', 'z-index'];
const HOST_PROPS = ['transform', 'translate', 'scale', 'rotate', 'filter', 'perspective', 'will-change', 'transition'];

/** Ancestors that turn into the containing block of a fixed child get these inline overrides while open. */
function pinHosts(dropdown) {
    const hosts = [];

    for (let el = dropdown.parentElement; el && el !== document.body; el = el.parentElement) {
        const cs = getComputedStyle(el);
        const traps = cs.transform !== 'none' || cs.translate !== 'none' || cs.scale !== 'none' || cs.rotate !== 'none'
            || cs.filter !== 'none' || cs.perspective !== 'none' || /transform|filter|perspective|translate|scale|rotate/.test(cs.willChange);

        if (!traps) {
            continue;
        }

        el.dataset.dropdownHost = el.getAttribute('style') ?? '';
        ['transform', 'translate', 'scale', 'rotate', 'filter', 'perspective'].forEach((prop) => el.style.setProperty(prop, 'none', 'important'));
        el.style.setProperty('will-change', 'auto', 'important');
        el.style.setProperty('transition', 'none', 'important');
        hosts.push(el);
    }

    return hosts;
}

function unpinHosts(hosts = []) {
    hosts.forEach((el) => {
        const original = el.dataset.dropdownHost;
        HOST_PROPS.forEach((prop) => el.style.removeProperty(prop));

        if (original) {
            el.setAttribute('style', original);
        } else if (!el.getAttribute('style')) {
            el.removeAttribute('style');
        }

        delete el.dataset.dropdownHost;
    });
}

/** Place a floating menu next to its trigger (or as a bottom sheet on phones). */
function placeMenu(dropdown) {
    const menu = menuOf(dropdown);
    const trigger = triggerOf(dropdown);

    if (!menu || !trigger) {
        return;
    }

    const rect = trigger.getBoundingClientRect();
    const sheet = window.matchMedia(PHONE).matches;
    const vw = document.documentElement.clientWidth;
    const vh = window.innerHeight;
    // Re-measuring below briefly lifts max-height, which would clamp the menu's own scroll position back to 0.
    const scrollTop = menu.scrollTop;

    menu.toggleAttribute('data-sheet', sheet);
    // Keep the width the Blade component set (x-ui::dropdown width) for every reopen.
    menu.dataset.menuWidth ??= menu.style.width;
    Object.assign(menu.style, { position: 'fixed', top: '0px', left: '0px', right: 'auto', bottom: 'auto', margin: '0', zIndex: '70' });

    if (sheet) {
        menu.style.width = `${vw - EDGE * 2}px`;
    }

    menu.style.maxHeight = `${Math.max(160, vh - EDGE * 2)}px`;

    // Any containing block left between the menu and the viewport shifts "fixed" 0/0; measure it.
    const origin = menu.getBoundingClientRect();
    const width = menu.offsetWidth;
    const height = menu.offsetHeight;
    let top;
    let left;

    if (sheet) {
        left = EDGE;
        top = vh - height - EDGE;
    } else {
        const rtl = getComputedStyle(dropdown).direction === 'rtl';
        left = rtl ? rect.left : rect.right - width;
        left = Math.max(EDGE, Math.min(left, vw - width - EDGE));
        top = rect.bottom + GAP;
        const below = vh - rect.bottom - GAP - EDGE;
        const above = rect.top - GAP - EDGE;

        if (height > below && above > below) {
            top = Math.max(EDGE, rect.top - GAP - height);
            menu.dataset.side = 'top';
        } else {
            delete menu.dataset.side;
        }

        menu.style.maxHeight = `${Math.max(120, height > below && above > below ? above : below)}px`;
    }

    menu.style.top = `${top - origin.top}px`;
    menu.style.left = `${left - origin.left}px`;
    menu.scrollTop = scrollTop;
}

function unplaceMenu(menu) {
    MENU_PROPS.forEach((prop) => menu.style.removeProperty(prop));

    if (menu.dataset.menuWidth) {
        menu.style.width = menu.dataset.menuWidth;
    }

    menu.removeAttribute('data-sheet');
    delete menu.dataset.side;
}

const hostsOf = new WeakMap();

export function closeDropdown(dropdown, { focusTrigger = false } = {}) {
    const menu = menuOf(dropdown);

    if (!menu || menu.dataset.open === undefined) {
        return;
    }

    delete menu.dataset.open;
    dropdown.removeAttribute('data-dropdown-open');

    if (hostsOf.has(dropdown)) {
        // Let the fade-out finish before releasing the position, so the menu does not jump.
        const hosts = hostsOf.get(dropdown);
        hostsOf.delete(dropdown);
        window.setTimeout(() => {
            if (menu.dataset.open === undefined) {
                unplaceMenu(menu);
                unpinHosts(hosts);
            }
        }, 120);
    }

    triggerOf(dropdown)?.setAttribute('aria-expanded', 'false');
    dropdown.dispatchEvent(new CustomEvent('dropdown:close', { bubbles: true }));

    if (focusTrigger) {
        triggerOf(dropdown)?.focus({ preventScroll: true });
    }
}

export function openDropdown(dropdown, { focusFirst = false } = {}) {
    document.querySelectorAll('[data-dropdown-open]').forEach((other) => other !== dropdown && !other.contains(dropdown) && closeDropdown(other));
    const menu = menuOf(dropdown);
    const trigger = triggerOf(dropdown);

    if (!menu) {
        return;
    }

    if (menu.id && trigger && !trigger.hasAttribute('aria-controls')) {
        trigger.setAttribute('aria-controls', menu.id);
    }

    if (isFloating(dropdown)) {
        if (!hostsOf.has(dropdown)) {
            hostsOf.set(dropdown, pinHosts(dropdown));
        }

        placeMenu(dropdown);
    }

    menu.dataset.open = '';
    dropdown.setAttribute('data-dropdown-open', '');
    trigger?.setAttribute('aria-expanded', 'true');
    dropdown.dispatchEvent(new CustomEvent('dropdown:open', { bubbles: true }));

    if (focusFirst) {
        itemsOf(menu)[0]?.focus({ preventScroll: true });
    }
}

/** Keep open floating menus glued to their trigger; close one whose trigger left the viewport. */
function follow(event) {
    // Scrolling inside an open menu is not the page moving: leave the menu where it is.
    if (event?.type === 'scroll' && event.target instanceof Element && event.target.closest('[data-dropdown-menu][data-open]')) {
        return;
    }

    cancelAnimationFrame(frame);
    frame = requestAnimationFrame(() => {
        document.querySelectorAll('[data-dropdown-open]').forEach((dropdown) => {
            if (!hostsOf.has(dropdown)) {
                return;
            }

            const rect = triggerOf(dropdown)?.getBoundingClientRect();
            const sheet = menuOf(dropdown)?.hasAttribute('data-sheet');

            if (!rect || (!sheet && (rect.bottom < 0 || rect.top > window.innerHeight || rect.width === 0))) {
                closeDropdown(dropdown);
                return;
            }

            placeMenu(dropdown);
        });
    });
}

export function initDropdowns() {
    if (bound) {
        return;
    }

    bound = true;
    window.addEventListener('scroll', follow, { capture: true, passive: true });
    window.addEventListener('resize', follow, { passive: true });

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest?.('[data-dropdown-trigger]');
        const triggerDropdown = trigger?.closest('[data-dropdown]');

        if (trigger && triggerOf(triggerDropdown) === trigger) {
            event.preventDefault();
            event.stopPropagation();
            isOpen(triggerDropdown) ? closeDropdown(triggerDropdown) : openDropdown(triggerDropdown);
            return;
        }

        document.querySelectorAll('[data-dropdown-open]').forEach((dropdown) => {
            const outside = !dropdown.contains(event.target);
            const pickedItem = menuOf(dropdown)?.contains(event.target) && event.target.closest('[role="menuitem"], [data-menu-item]') && event.target.closest('[data-dropdown]') === dropdown;

            if (outside || pickedItem) {
                closeDropdown(dropdown);
            }
        });
    }, true);

    document.addEventListener('keydown', (event) => {
        const dropdown = event.target.closest?.('[data-dropdown]');

        if (!dropdown) {
            return;
        }

        const menu = menuOf(dropdown);
        const open = isOpen(dropdown);

        if (event.key === 'Escape' && open) {
            event.preventDefault();
            closeDropdown(dropdown, { focusTrigger: true });
            return;
        }

        if (event.key === 'Tab' && open) {
            closeDropdown(dropdown);
            return;
        }

        if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) {
            return;
        }

        if (!open && event.target.matches('[data-dropdown-trigger]')) {
            event.preventDefault();
            openDropdown(dropdown, { focusFirst: true });
            return;
        }

        const items = itemsOf(menu);
        const index = items.indexOf(document.activeElement);

        if (!items.length) {
            return;
        }

        event.preventDefault();

        if (index === -1) {
            items[event.key === 'ArrowUp' || event.key === 'End' ? items.length - 1 : 0].focus();
            return;
        }

        const next = { ArrowDown: index + 1, ArrowUp: index - 1, Home: 0, End: items.length - 1 }[event.key];
        items[(next + items.length) % items.length].focus();
    });
}
