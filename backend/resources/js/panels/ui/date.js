/**
 * Date picker (x-ui::date, x-ui::daterange — Figma Date Picker 27:10490).
 * Single or range; popover with a presets column (range: Today, Last 7 days,
 * Last 30 days, This month, Custom) and a month grid of 28px cells. Range ends use a
 * brand fill, days in between brand-subtle. Values are ISO dates in hidden inputs
 * ([data-date-value="single|from|to"]); each update fires a bubbling `change` on them
 * (filters bars listen to that). Display text follows the page locale.
 *
 * Quick jump: the "November 2026" title opens a month grid, whose year title opens a
 * year grid (12 per page), so far dates (a date of birth) take a few clicks. min/max
 * (data-min / data-max) disable out-of-range days, months, years and arrows.
 *
 * Keyboard: arrows move the focused day/month/year, Enter/Space picks, PageUp/PageDown
 * change month (year in the month grid, 12 years in the year grid), Esc closes, Tab
 * cycles inside the popover.
 *
 * The popover re-renders its whole content on navigation, so the clicked node is
 * detached by the time the click reaches `document`; outside clicks are therefore
 * decided with event.composedPath() (captured at dispatch), not root.contains(target).
 */
import { t, numberLocale } from '../../core/i18n';
import chevronLeft from '../../../svg/icons/chevron-left.svg?raw';
import chevronRight from '../../../svg/icons/chevron-right.svg?raw';
import chevronDown from '../../../svg/icons/chevron-down.svg?raw';
import chevronUp from '../../../svg/icons/chevron-up.svg?raw';

const pad = (value) => String(value).padStart(2, '0');
const iso = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
const parse = (value) => {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value || '');

    return match ? new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3])) : null;
};
const sameDay = (a, b) => a && b && iso(a) === iso(b);
const addDays = (date, days) => new Date(date.getFullYear(), date.getMonth(), date.getDate() + days);
const monthStart = (year, month) => new Date(year, month, 1);
const monthEnd = (year, month) => new Date(year, month + 1, 0);
const today = () => {
    const now = new Date();

    return new Date(now.getFullYear(), now.getMonth(), now.getDate());
};
const YEARS_PER_PAGE = 12;

const locale = () => numberLocale();
const formatter = () => new Intl.DateTimeFormat(locale(), { day: '2-digit', month: 'short', year: 'numeric' });
const yearFormatter = () => new Intl.DateTimeFormat(locale(), { year: 'numeric' });
const icon = (svg, flip = true) => svg.replace('<svg', `<svg width="16" height="16" class="ui-icon" aria-hidden="true"${flip ? ' data-flip' : ''}`);

function presets() {
    const now = today();

    return [
        { key: 'today', label: t('date.today'), range: [now, now] },
        { key: '7d', label: t('date.last_7_days'), range: [addDays(now, -6), now] },
        { key: '30d', label: t('date.last_30_days'), range: [addDays(now, -29), now] },
        { key: 'month', label: t('date.this_month'), range: [new Date(now.getFullYear(), now.getMonth(), 1), now] },
    ];
}

class DatePicker {
    constructor(root) {
        this.root = root;
        this.range = root.dataset.mode === 'range';
        this.trigger = root.querySelector('[data-date-trigger]');
        this.display = root.querySelector('[data-date-display]');
        this.popover = root.querySelector('[data-date-popover]');
        this.inputs = {
            single: root.querySelector('[data-date-value="single"]'),
            from: root.querySelector('[data-date-value="from"]'),
            to: root.querySelector('[data-date-value="to"]'),
        };
        this.min = parse(root.dataset.min);
        this.max = parse(root.dataset.max);
        this.from = parse(this.range ? this.inputs.from?.value : this.inputs.single?.value);
        this.to = this.range ? parse(this.inputs.to?.value) : null;
        this.view = 'days';
        this.resetCursor();

        this.trigger.addEventListener('click', () => (this.isOpen() ? this.close() : this.open()));
        root.querySelector('[data-date-clear]')?.addEventListener('click', () => this.clear());
        this.popover.addEventListener('click', (event) => this.onClick(event));
        this.popover.addEventListener('keydown', (event) => this.onKey(event));
        document.addEventListener('click', (event) => {
            if (this.isOpen() && !event.composedPath().includes(root)) {
                this.close();
            }
        });
        root.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && this.isOpen()) {
                event.preventDefault();
                event.stopPropagation();

                // Esc steps back from the year/month grids to the day grid first.
                if (this.view !== 'days') {
                    this.view = this.view === 'years' ? 'months' : 'days';
                    this.render();
                    this.focusActive();
                    return;
                }

                this.close(true);
            }
        });
        this.renderDisplay();
    }

    /** Clamp a date into [min, max]. */
    clamp(date) {
        if (this.min && date < this.min) {
            return this.min;
        }

        if (this.max && date > this.max) {
            return this.max;
        }

        return date;
    }

    resetCursor() {
        const anchor = this.from ?? this.clamp(today());

        this.cursor = monthStart(anchor.getFullYear(), anchor.getMonth());
        this.focusDay = anchor;
    }

    isOpen() {
        return this.popover.dataset.open !== undefined;
    }

    open() {
        this.view = 'days';
        this.resetCursor();
        this.popover.dataset.open = '';
        this.trigger.setAttribute('aria-expanded', 'true');
        this.render();
        this.focusActive();
    }

    close(focusTrigger = false) {
        delete this.popover.dataset.open;
        this.trigger.setAttribute('aria-expanded', 'false');

        if (focusTrigger) {
            this.trigger.focus();
        }
    }

    clear() {
        this.from = null;
        this.to = null;
        this.commit();
    }

    disabled(date) {
        return (this.min && date < this.min) || (this.max && date > this.max);
    }

    monthDisabled(year, month) {
        return (this.min && monthEnd(year, month) < this.min) || (this.max && monthStart(year, month) > this.max);
    }

    yearDisabled(year) {
        return (this.min && year < this.min.getFullYear()) || (this.max && year > this.max.getFullYear());
    }

    pick(date) {
        if (this.disabled(date)) {
            return;
        }

        if (!this.range) {
            this.from = date;
            this.commit();
            this.close(true);
            return;
        }

        if (!this.from || this.to || date < this.from) {
            this.from = date;
            this.to = null;
            this.focusDay = date;
            this.render();
            this.focusActive();
            return;
        }

        this.to = date;
        this.commit();
        this.close(true);
    }

    commit() {
        const set = (input, value) => {
            if (input && input.value !== value) {
                input.value = value;
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }
        };

        if (this.range) {
            set(this.inputs.from, this.from ? iso(this.from) : '');
            set(this.inputs.to, this.to ? iso(this.to) : '');
        } else {
            set(this.inputs.single, this.from ? iso(this.from) : '');
        }

        this.renderDisplay();
        this.root.dispatchEvent(new CustomEvent('date:change', { bubbles: true, detail: { from: this.from, to: this.to } }));
    }

    renderDisplay() {
        const format = formatter();
        const placeholder = this.display.dataset.placeholder ?? '';
        let text = placeholder;

        if (this.range && this.from && this.to) {
            text = `${format.format(this.from)} → ${format.format(this.to)}`;
        } else if (this.from) {
            text = format.format(this.from);
        }

        this.display.textContent = text;
        this.display.classList.toggle('text-ink-muted', text === placeholder);
        this.root.querySelector('[data-date-clear]')?.toggleAttribute('hidden', !this.from);
    }

    /** Move the cursor by one step of the current view (month / year / year page). */
    step(direction) {
        const year = this.cursor.getFullYear();
        const month = this.cursor.getMonth();

        if (this.view === 'days') {
            this.cursor = monthStart(year, month + direction);
            this.focusDay = this.clamp(monthStart(this.cursor.getFullYear(), this.cursor.getMonth()));
        } else if (this.view === 'months') {
            this.cursor = monthStart(year + direction, month);
        } else {
            this.cursor = monthStart(year + direction * YEARS_PER_PAGE, month);
        }
    }

    canStep(direction) {
        const year = this.cursor.getFullYear();
        const month = this.cursor.getMonth();

        if (this.view === 'days') {
            return !this.monthDisabled(year, month + direction);
        }

        if (this.view === 'months') {
            return !this.yearDisabled(year + direction);
        }

        const first = this.yearPageStart() + direction * YEARS_PER_PAGE;

        return Array.from({ length: YEARS_PER_PAGE }, (_, index) => first + index).some((value) => !this.yearDisabled(value));
    }

    yearPageStart() {
        return Math.floor(this.cursor.getFullYear() / YEARS_PER_PAGE) * YEARS_PER_PAGE;
    }

    onClick(event) {
        // Only nodes inside this popover count: host pages use generic data-* names
        // (the compliance wizard wraps each step in [data-step]).
        const hit = (selector) => {
            const element = event.target.closest(selector);

            return element && this.popover.contains(element) ? element : null;
        };
        const day = hit('[data-day]');
        const nav = hit('[data-date-step]');
        const title = hit('[data-date-view]');
        const monthCell = hit('[data-date-month]');
        const yearCell = hit('[data-date-year]');
        const preset = hit('[data-preset]');

        if (day) {
            this.pick(parse(day.dataset.day));
        } else if (nav) {
            if (nav.getAttribute('aria-disabled') === 'true') {
                return;
            }

            this.step(Number(nav.dataset.dateStep));
            this.render();
            this.popover.querySelector(`[data-date-step="${nav.dataset.dateStep}"]`)?.focus();
        } else if (title) {
            this.view = title.dataset.dateView;
            this.render();
            this.focusActive();
        } else if (monthCell) {
            if (monthCell.getAttribute('aria-disabled') === 'true') {
                return;
            }

            this.cursor = monthStart(this.cursor.getFullYear(), Number(monthCell.dataset.dateMonth));
            this.focusDay = this.clamp(this.keepDay(this.cursor));
            this.view = 'days';
            this.render();
            this.focusActive();
        } else if (yearCell) {
            if (yearCell.getAttribute('aria-disabled') === 'true') {
                return;
            }

            this.cursor = monthStart(Number(yearCell.dataset.dateYear), this.cursor.getMonth());
            this.view = 'months';
            this.render();
            this.focusActive();
        } else if (preset) {
            if (preset.dataset.preset === 'custom') {
                this.from = null;
                this.to = null;
                this.render();
                return;
            }

            const match = presets().find((item) => item.key === preset.dataset.preset);
            [this.from, this.to] = match.range;
            this.commit();
            this.close(true);
        }
    }

    /** Same day-of-month as the focused/selected day, inside the cursor month. */
    keepDay(month) {
        const wanted = (this.focusDay ?? this.from ?? month).getDate();
        const last = monthEnd(month.getFullYear(), month.getMonth()).getDate();

        return new Date(month.getFullYear(), month.getMonth(), Math.min(wanted, last));
    }

    focusActive() {
        this.popover.querySelector('[data-date-cell][tabindex="0"]')?.focus();
    }

    onKey(event) {
        if (event.key === 'Tab') {
            this.trapTab(event);
            return;
        }

        const found = event.target.closest('[data-date-cell]');
        const cell = found && this.popover.contains(found) ? found : null;

        if (!cell) {
            return;
        }

        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            cell.click();
            return;
        }

        const rtl = document.documentElement.dir === 'rtl';
        const columns = this.view === 'days' ? 7 : 3;
        const moves = { ArrowLeft: rtl ? 1 : -1, ArrowRight: rtl ? -1 : 1, ArrowUp: -columns, ArrowDown: columns };
        const page = event.key === 'PageDown' ? 1 : event.key === 'PageUp' ? -1 : 0;

        if (!(event.key in moves) && !page) {
            return;
        }

        event.preventDefault();

        if (this.view === 'days') {
            const current = parse(cell.dataset.day);
            const next = page ? new Date(current.getFullYear(), current.getMonth() + page, Math.min(current.getDate(), monthEnd(current.getFullYear(), current.getMonth() + page).getDate())) : addDays(current, moves[event.key]);

            if (this.disabled(next)) {
                return;
            }

            this.focusDay = next;
            this.cursor = monthStart(next.getFullYear(), next.getMonth());
        } else if (this.view === 'months') {
            const index = Number(cell.dataset.dateMonth) + (page ? 0 : moves[event.key]);
            const next = monthStart(this.cursor.getFullYear() + page, index);

            if (this.monthDisabled(next.getFullYear(), next.getMonth())) {
                return;
            }

            this.cursor = next;
        } else {
            const year = Number(cell.dataset.dateYear) + (page ? page * YEARS_PER_PAGE : moves[event.key]);

            if (this.yearDisabled(year)) {
                return;
            }

            this.cursor = monthStart(year, this.cursor.getMonth());
        }

        this.render();
        this.focusActive();
    }

    trapTab(event) {
        const focusable = [...this.popover.querySelectorAll('button:not([disabled])')].filter((element) => element.tabIndex >= 0);

        if (!focusable.length) {
            return;
        }

        const first = focusable[0];
        const last = focusable[focusable.length - 1];

        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    }

    header(title, switchTo, switchLabel) {
        const arrow = (direction, svg, label) => {
            const off = !this.canStep(direction);

            return `<button type="button" data-date-step="${direction}" class="grid size-7 shrink-0 place-items-center rounded-chip text-ink-secondary hover:bg-subtle focus-visible:outline-2 focus-visible:outline-primary ${off ? 'pointer-events-none opacity-40' : ''}" aria-label="${label}" ${off ? 'aria-disabled="true"' : ''}>${icon(svg)}</button>`;
        };
        const labels = {
            days: [t('date.previous_month'), t('date.next_month')],
            months: [t('date.previous_year'), t('date.next_year')],
            years: [t('date.previous_years'), t('date.next_years')],
        }[this.view];
        const center = switchTo
            ? `<button type="button" data-date-view="${switchTo}" class="inline-flex h-7 items-center gap-1 rounded-chip px-2 text-[13px] font-medium text-ink hover:bg-subtle focus-visible:outline-2 focus-visible:outline-primary" aria-label="${switchLabel}: ${title}" aria-live="polite">${title}${icon(switchTo === 'days' ? chevronUp : chevronDown, false)}</button>`
            : `<p class="text-[13px] font-medium text-ink" aria-live="polite">${title}</p>`;

        return `<div class="mb-2 flex items-center justify-between gap-2">${arrow(-1, chevronLeft, labels[0])}${center}${arrow(1, chevronRight, labels[1])}</div>`;
    }

    renderDays() {
        const monthLabel = new Intl.DateTimeFormat(locale(), { month: 'long', year: 'numeric' }).format(this.cursor);
        const weekday = new Intl.DateTimeFormat(locale(), { weekday: 'narrow' });
        const first = this.cursor;
        const start = addDays(first, -first.getDay());
        const inCursor = (date) => date && date.getFullYear() === first.getFullYear() && date.getMonth() === first.getMonth();
        let focus = inCursor(this.focusDay) && !this.disabled(this.focusDay) ? this.focusDay : null;
        const now = today();

        if (!focus) {
            focus = this.clamp(this.keepDay(first));
            focus = inCursor(focus) ? focus : first;
        }

        let cells = '';

        for (let index = 0; index < 42; index++) {
            const date = addDays(start, index);

            if (date.getMonth() !== first.getMonth()) {
                cells += '<span class="size-7" aria-hidden="true"></span>';
                continue;
            }

            const isEnd = sameDay(date, this.from) || sameDay(date, this.to);
            const between = this.range && this.from && this.to && date > this.from && date < this.to;
            const off = this.disabled(date);
            const classes = [
                'grid size-7 place-items-center rounded-chip text-xs transition-colors focus-visible:outline-2 focus-visible:outline-primary',
                isEnd ? 'bg-primary text-on-primary font-medium' : between ? 'bg-primary-subtle text-ink' : 'text-ink hover:bg-subtle',
                sameDay(date, now) && !isEnd ? 'ring-1 ring-inset ring-primary' : '',
                off ? 'pointer-events-none text-ink-muted opacity-50' : '',
            ].join(' ');
            cells += `<button type="button" data-date-cell data-day="${iso(date)}" class="${classes}" tabindex="${sameDay(date, focus) ? 0 : -1}" aria-pressed="${isEnd}" ${off ? 'aria-disabled="true"' : ''} aria-label="${formatter().format(date)}">${date.getDate()}</button>`;
        }

        const weekdays = Array.from({ length: 7 }, (_, index) => `<span class="grid size-7 place-items-center text-xs text-ink-muted">${weekday.format(addDays(start, index))}</span>`).join('');

        return `${this.header(monthLabel, 'months', t('date.choose_month'))}<div class="grid grid-cols-7 gap-1" role="grid">${weekdays}${cells}</div>`;
    }

    renderMonths() {
        const year = this.cursor.getFullYear();
        const names = new Intl.DateTimeFormat(locale(), { month: 'short' });
        const longNames = new Intl.DateTimeFormat(locale(), { month: 'long', year: 'numeric' });
        const selected = this.from && this.from.getFullYear() === year ? this.from.getMonth() : null;
        const current = today();
        let cursorMonth = this.cursor.getMonth();

        if (this.monthDisabled(year, cursorMonth)) {
            cursorMonth = Array.from({ length: 12 }, (_, index) => index).find((index) => !this.monthDisabled(year, index)) ?? cursorMonth;
        }

        const cells = Array.from({ length: 12 }, (_, index) => {
            const off = this.monthDisabled(year, index);
            const isSelected = index === selected;
            const isNow = year === current.getFullYear() && index === current.getMonth();
            const classes = [
                'grid h-9 place-items-center rounded-chip px-2 text-xs transition-colors focus-visible:outline-2 focus-visible:outline-primary',
                isSelected ? 'bg-primary text-on-primary font-medium' : 'text-ink hover:bg-subtle',
                isNow && !isSelected ? 'ring-1 ring-inset ring-primary' : '',
                off ? 'pointer-events-none text-ink-muted opacity-50' : '',
            ].join(' ');

            return `<button type="button" data-date-cell data-date-month="${index}" class="${classes}" tabindex="${index === cursorMonth ? 0 : -1}" aria-pressed="${isSelected}" ${off ? 'aria-disabled="true"' : ''} aria-label="${longNames.format(monthStart(year, index))}">${names.format(monthStart(year, index))}</button>`;
        }).join('');

        return `${this.header(yearFormatter().format(this.cursor), 'years', t('date.choose_year'))}<div class="grid w-[220px] grid-cols-3 gap-1" role="grid">${cells}</div>`;
    }

    renderYears() {
        const first = this.yearPageStart();
        const format = yearFormatter();
        const selected = this.from?.getFullYear();
        const cursorYear = this.cursor.getFullYear();
        const current = today().getFullYear();
        const label = `${format.format(monthStart(first, 0))} – ${format.format(monthStart(first + YEARS_PER_PAGE - 1, 0))}`;
        const cells = Array.from({ length: YEARS_PER_PAGE }, (_, index) => {
            const year = first + index;
            const off = this.yearDisabled(year);
            const isSelected = year === selected;
            const classes = [
                'grid h-9 place-items-center rounded-chip px-2 text-xs transition-colors focus-visible:outline-2 focus-visible:outline-primary',
                isSelected ? 'bg-primary text-on-primary font-medium' : 'text-ink hover:bg-subtle',
                year === current && !isSelected ? 'ring-1 ring-inset ring-primary' : '',
                off ? 'pointer-events-none text-ink-muted opacity-50' : '',
            ].join(' ');

            return `<button type="button" data-date-cell data-date-year="${year}" class="${classes}" tabindex="${year === cursorYear ? 0 : -1}" aria-pressed="${isSelected}" ${off ? 'aria-disabled="true"' : ''}>${format.format(monthStart(year, 0))}</button>`;
        }).join('');

        return `${this.header(label, 'days', t('date.back_to_calendar'))}<div class="grid w-[220px] grid-cols-3 gap-1" role="grid">${cells}</div>`;
    }

    render() {
        const activePreset = this.range && this.from && this.to ? presets().find((item) => sameDay(item.range[0], this.from) && sameDay(item.range[1], this.to))?.key : null;

        const presetColumn = this.range
            ? `<div class="flex flex-col gap-1 border-line pe-3 sm:border-e" role="group" aria-label="${t('date.presets')}">
                ${[...presets(), { key: 'custom', label: t('date.custom') }]
                    .map(
                        (item) =>
                            `<button type="button" data-preset="${item.key}" class="ui-menu-item h-8 min-h-8 whitespace-nowrap text-[13px] ${activePreset === item.key || (item.key === 'custom' && !activePreset) ? 'bg-primary-subtle text-ink-brand' : ''}">${item.label}</button>`,
                    )
                    .join('')}
               </div>`
            : '';

        const body = this.view === 'months' ? this.renderMonths() : this.view === 'years' ? this.renderYears() : this.renderDays();

        this.popover.innerHTML = `
            <div class="flex flex-col gap-3 sm:flex-row">
                ${presetColumn}
                <div>${body}</div>
            </div>`;
    }
}

export function initDatePickers(root = document) {
    root.querySelectorAll('[data-datepicker]:not([data-datepicker-ready])').forEach((element) => {
        element.dataset.datepickerReady = '';
        element.__datepicker = new DatePicker(element);
    });
}
