/**
 * Vendor › Analytics (VEN-045, Figma 12:16223 Orders / 12:16815 CLV).
 *
 * - Charts: Chart.js (imported through Vite only when a chart scrolls into view) draws the
 *   Figma line / bar / donut cards from the JSON island [data-analytics-config]; time axes
 *   stay left-to-right in RTL, colours come from the island palette, charts redraw on theme
 *   change, no draw animation with prefers-reduced-motion.
 * - Period select: Orders / CLV fetch `summaryUrl?period=` and swap KPIs, charts, the status
 *   table, top customers and insights in place (loading veil, error state with retry,
 *   "No data in this period" empties), reload the Yajra table with the period filter and
 *   update the export link + URL. Other tabs reload the page with ?period=.
 * - [data-drag-scroll] rows (KPI swipe row on phones, wide charts / tables) scroll with a
 *   mouse drag on desktop; touch keeps native swipe.
 */
import http from '../../core/http';
import { numberLocale } from '../../core/i18n';

const reduceMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const css = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();
const charts = new Map();
let ChartLib = null;
let config = { palette: {}, tones: {}, money: [], texts: {}, summary: {} };

/* ---------- Chart building ---------- */

function withAlpha(hex, alpha) {
    const value = hex.replace('#', '');
    const [r, g, b] = [0, 2, 4].map((offset) => parseInt(value.slice(offset, offset + 2), 16));

    return `rgba(${r}, ${g}, ${b}, ${alpha})`;
}

function compactMoney(value) {
    const formatter = new Intl.NumberFormat(numberLocale(), { notation: 'compact', maximumFractionDigits: 1 });

    return `$${formatter.format(value)}`;
}

function lineBarConfig(spec, animate) {
    const colors = config.palette[spec.id] ?? ['#FD6F04', '#10B981'];
    const bar = spec.type === 'bar' && !(config.lines ?? []).includes(spec.id);
    const money = config.money.includes(spec.id);
    const muted = css('--vnd-text-faint') || '#9ca3af';
    const grid = css('--vnd-table-line') || '#f0f0f0';
    const surface = css('--nog-surface') || '#ffffff';
    const font = { family: getComputedStyle(document.body).fontFamily, size: 12 };
    const allZero = spec.series.every((series) => series.data.every((value) => Number(value) === 0));

    return {
        type: bar ? 'bar' : 'line',
        data: {
            labels: spec.labels,
            datasets: spec.series.map((series, index) => {
                const color = colors[index] ?? colors[0];

                return bar
                    ? { label: series.label, data: series.data, backgroundColor: color, borderRadius: 4, maxBarThickness: 14, categoryPercentage: 0.6, barPercentage: 0.9 }
                    : {
                          label: series.label,
                          data: series.data,
                          borderColor: color,
                          borderWidth: 1.5,
                          backgroundColor: (context) => {
                              const area = context.chart.chartArea;

                              if (!area) {
                                  return withAlpha(color, 0.12);
                              }

                              const gradient = context.chart.ctx.createLinearGradient(0, area.top, 0, area.bottom);
                              gradient.addColorStop(0, withAlpha(color, 0.18));
                              gradient.addColorStop(1, withAlpha(color, 0.04));

                              return gradient;
                          },
                          fill: true,
                          tension: 0,
                          pointRadius: spec.labels.length > 40 ? 0 : 3.5,
                          pointHoverRadius: 5,
                          pointBackgroundColor: surface,
                          pointBorderColor: color,
                          pointBorderWidth: 1.5,
                      };
            }),
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: animate && !reduceMotion() ? { duration: 600, easing: 'easeOutCubic' } : false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: {
                    rtl: document.documentElement.dir === 'rtl',
                    titleFont: font,
                    bodyFont: font,
                    callbacks: money ? { label: (item) => ` ${item.dataset.label}: ${compactMoney(item.parsed.y)}` } : {},
                },
            },
            scales: {
                x: { grid: { display: false }, border: { display: false }, ticks: { color: muted, font, maxRotation: 0, autoSkipPadding: 16 } },
                y: {
                    beginAtZero: true,
                    suggestedMax: allZero ? 4 : undefined,
                    grid: { color: grid },
                    border: { display: false },
                    ticks: { color: muted, font, maxTicksLimit: 5, precision: money ? undefined : 0, callback: money ? (value) => compactMoney(value) : undefined },
                },
            },
        },
    };
}

function donutConfig(rows, animate) {
    const tones = config.tones;
    const surface = css('--nog-surface') || '#ffffff';
    const empty = rows.length === 0 || rows.every((row) => Number(row.count) === 0);

    return {
        type: 'doughnut',
        data: {
            labels: empty ? [''] : rows.map((row) => row.label),
            datasets: [
                {
                    data: empty ? [1] : rows.map((row) => row.count),
                    backgroundColor: empty ? [css('--vnd-box') || '#f5f5f5'] : rows.map((row) => tones[row.tone] ?? tones.muted),
                    borderColor: surface,
                    borderWidth: 2,
                    hoverOffset: empty ? 0 : 4,
                },
            ],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '68%',
            animation: animate && !reduceMotion() ? { animateRotate: true, duration: 700, easing: 'easeOutCubic' } : false,
            plugins: { legend: { display: false }, tooltip: { enabled: !empty, rtl: document.documentElement.dir === 'rtl' } },
        },
    };
}

/* ---------- Summary → rows ---------- */

const chartSpec = (summary, id) => (summary.charts ?? []).find((chart) => chart.id === id);

function mixRows(summary, id) {
    if (id === 'status_mix') {
        return (summary.breakdown?.rows ?? []).map((row) => ({ label: row.label, count: row.count, display: row.display, percent_label: row.percent_label, tone: row.tone }));
    }

    const spec = chartSpec(summary, id);
    const series = spec?.series?.[0] ?? { data: [], tones: [] };
    const sum = series.data.reduce((total, value) => total + Number(value), 0);
    const number = new Intl.NumberFormat(numberLocale());
    const percent = new Intl.NumberFormat(numberLocale(), { style: 'percent', maximumFractionDigits: 1 });

    return (spec?.labels ?? []).map((label, index) => ({
        label,
        count: Number(series.data[index] ?? 0),
        display: number.format(Number(series.data[index] ?? 0)),
        percent_label: percent.format(sum > 0 ? Number(series.data[index] ?? 0) / sum : 0),
        tone: series.tones?.[index] ?? 'muted',
    }));
}

function mixTotal(summary, id) {
    if (id === 'status_mix') {
        return new Intl.NumberFormat(numberLocale()).format(summary.breakdown?.total ?? 0);
    }

    return chartSpec(summary, id)?.total ?? '0';
}

/* ---------- Mounting ---------- */

async function chartLib() {
    if (!ChartLib) {
        ChartLib = (await import('chart.js/auto')).default;
    }

    return ChartLib;
}

async function mount(canvas, animate = true) {
    const Chart = await chartLib();
    const lineId = canvas.dataset.analyticsCanvas;
    const donutId = canvas.dataset.analyticsDonut;
    const key = lineId ?? donutId;
    let chartConfig = null;

    if (lineId) {
        const spec = chartSpec(config.summary, lineId);
        chartConfig = spec ? lineBarConfig(spec, animate) : null;
    } else {
        chartConfig = donutConfig(mixRows(config.summary, donutId), animate);
    }

    if (!chartConfig) {
        return;
    }

    charts.get(key)?.destroy();
    charts.set(key, new Chart(canvas, chartConfig));
}

function observeCharts(root) {
    const canvases = [...root.querySelectorAll('canvas[data-analytics-canvas], canvas[data-analytics-donut]')];

    if (!('IntersectionObserver' in window)) {
        canvases.forEach((canvas) => mount(canvas));
        return;
    }

    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    observer.unobserve(entry.target);
                    entry.target.dataset.mounted = '';
                    mount(entry.target);
                }
            });
        },
        { rootMargin: '120px' },
    );

    canvases.forEach((canvas) => observer.observe(canvas));
}

function redrawMounted(root, animate) {
    root.querySelectorAll('canvas[data-mounted]').forEach((canvas) => mount(canvas, animate));
}

/* ---------- Applying a fetched summary ---------- */

function cell(tag, className, text) {
    const element = document.createElement(tag);

    if (className) {
        element.className = className;
    }

    if (text !== undefined) {
        element.textContent = text;
    }

    return element;
}

function bar(percent, color) {
    const track = cell('span', 'block h-2 overflow-hidden rounded-[39px] bg-[#D9D9D9] dark:bg-[#2B2B2B]');
    track.setAttribute('role', 'presentation');
    const fill = cell('span', 'vnd-analytics-bar block h-full rounded-[39px]');
    fill.style.width = `${Math.max(0, Math.min(100, Number(percent)))}%`;
    fill.style.backgroundColor = color;
    track.append(fill);

    return track;
}

function emptyRow(columns, text) {
    const row = document.createElement('tr');
    const td = cell('td', 'px-2 text-center', text);
    td.colSpan = columns;
    row.append(td);

    return row;
}

const BARS = { success: '#03AA00', warning: '#F0C800', info: '#424AFF', danger: '#FD6F04', brand: '#FD6F04', muted: '#A3A3A3', ink: '#525252' };
const LEADERS = ['#03AA00', '#F0C800', '#424AFF', '#FD6F04'];

function applyKpis(root, summary) {
    (summary.kpis ?? []).forEach((kpi) => {
        const value = root.querySelector(`[data-kpi="${CSS.escape(kpi.key)}"] [data-kpi-value]`);

        if (value) {
            value.textContent = kpi.value;
        }
    });
}

function applyCharts(root, summary) {
    root.querySelectorAll('[data-analytics-chart]').forEach((card) => {
        const spec = chartSpec(summary, card.dataset.analyticsChart);
        const sum = (spec?.series ?? []).reduce((total, series) => total + series.data.reduce((part, value) => part + Number(value), 0), 0);
        card.querySelector('[data-chart-empty]').hidden = sum > 0;
    });
}

function applyMixes(root, summary) {
    root.querySelectorAll('[data-analytics-mix]').forEach((card) => {
        const id = card.dataset.analyticsMix;
        const rows = mixRows(summary, id);
        const legend = card.querySelector('[data-mix-legend]');
        card.querySelector('[data-mix-total]').textContent = mixTotal(summary, id);
        legend.replaceChildren();

        if (rows.length === 0) {
            legend.append(cell('li', 'text-sm text-[var(--vnd-text-faint)]', config.texts.empty));
            return;
        }

        rows.forEach((row) => {
            const item = cell('li', 'grid grid-cols-[1fr_auto_3.5rem] items-center gap-3');
            const name = cell('span', 'flex min-w-0 items-center gap-2 text-sm leading-[19.5px] text-[var(--vnd-text-sub)]');
            const dot = cell('span', 'size-2.5 shrink-0 rounded-full');
            dot.style.backgroundColor = config.tones[row.tone] ?? config.tones.muted;
            dot.setAttribute('aria-hidden', 'true');
            name.append(dot, cell('span', 'truncate', row.label));
            const count = cell('span', 'text-sm font-semibold leading-[19.5px] text-[var(--vnd-card-title)]', row.display);
            count.dir = 'ltr';
            const share = cell('span', 'text-end text-xs text-[var(--vnd-text-faint)]', row.percent_label);
            share.dir = 'ltr';
            item.append(name, count, share);
            legend.append(item);
        });
    });
}

function applyBreakdown(root, summary) {
    const card = root.querySelector('[data-analytics-breakdown]');

    if (!card) {
        return;
    }

    const body = card.querySelector('[data-breakdown-rows]');
    const rows = summary.breakdown?.rows ?? [];
    body.replaceChildren();
    card.querySelector('[data-breakdown-footer]').textContent = summary.breakdown?.footer ?? '';

    if (rows.length === 0) {
        body.append(emptyRow(4, config.texts.breakdownEmpty));
        return;
    }

    rows.forEach((row) => {
        const color = BARS[row.tone] ?? BARS.muted;
        const tr = document.createElement('tr');
        const status = cell('td', 'px-2');
        const pill = cell('span', 'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium');
        pill.style.color = color;
        pill.style.backgroundColor = `color-mix(in srgb, ${color} 14%, transparent)`;
        const dot = cell('span', 'size-1.5 rounded-full bg-current');
        dot.setAttribute('aria-hidden', 'true');
        pill.append(dot, document.createTextNode(row.label));
        status.append(pill);
        const orders = cell('td', 'px-2 text-center', row.display);
        orders.dir = 'ltr';
        const proportion = cell('td', 'px-2');
        proportion.append(bar(row.percent, color));
        const share = cell('td', 'px-2 text-center', row.percent_label);
        share.dir = 'ltr';
        tr.append(status, orders, proportion, share);
        body.append(tr);
    });
}

function applyLeaders(root, summary) {
    const body = root.querySelector('[data-leaders-rows]');

    if (!body) {
        return;
    }

    const leaders = summary.leaders ?? [];
    body.replaceChildren();

    if (leaders.length === 0) {
        body.append(emptyRow(4, config.texts.leadersEmpty));
        return;
    }

    leaders.forEach((leader, index) => {
        const tr = document.createElement('tr');
        const name = cell('td', 'max-w-[150px] truncate px-2', leader.name);
        name.title = leader.slug ?? '';
        const orders = cell('td', 'px-2 text-center', leader.detail);
        const spend = cell('td', 'px-2');
        spend.append(bar(leader.percent, LEADERS[index % LEADERS.length]));
        const value = cell('td', 'w-[85px] px-2 text-center text-sm font-medium text-[var(--vnd-card-title)]', leader.value);
        value.dir = 'ltr';
        tr.append(name, orders, spend, value);
        body.append(tr);
    });
}

function applyInsights(root, summary) {
    (summary.insights ?? []).forEach((insight) => {
        const item = root.querySelector(`[data-insight="${CSS.escape(insight.key)}"]`);

        if (item) {
            item.querySelector('[data-insight-value]').textContent = insight.value;
            item.querySelector('[data-insight-detail]').textContent = insight.detail;
        }
    });
}

function applyEmpty(root, summary) {
    const empty = (summary.kpis ?? []).length > 0 && summary.kpis.every((kpi) => Number(kpi.raw) === 0);
    const notice = root.querySelector('[data-analytics-empty]');

    if (notice) {
        notice.hidden = !empty;
    }
}

function apply(root, summary) {
    config.summary = summary;
    applyEmpty(root, summary);
    applyKpis(root, summary);
    applyCharts(root, summary);
    applyMixes(root, summary);
    applyBreakdown(root, summary);
    applyLeaders(root, summary);
    applyInsights(root, summary);
    redrawMounted(root, true);
}

/* ---------- Period switch ---------- */

function syncLinks(root, period) {
    const params = new URLSearchParams({ period });
    root.querySelectorAll('[data-analytics-export]').forEach((link) => (link.href = `${root.dataset.exportBase}?${params}`));
    document.querySelectorAll('#analytics-tabs a[href]').forEach((link) => {
        const url = new URL(link.href, window.location.href);
        url.searchParams.delete('from');
        url.searchParams.delete('to');
        url.searchParams.set('period', period);
        link.href = url.toString();
    });
    const here = new URL(window.location.href);
    here.searchParams.delete('from');
    here.searchParams.delete('to');
    here.searchParams.set('period', period);
    window.history.replaceState(window.history.state, '', here);
}

function reloadTable(root, period) {
    const filters = root.querySelector('[data-filter-for="analytics-table"]');

    if (!filters) {
        return;
    }

    filters.querySelector('[data-analytics-filter="period"]').value = period;
    filters.querySelector('[data-analytics-filter="from"]').value = '';
    filters.querySelector('[data-analytics-filter="to"]').value = '';
    root.querySelector('#analytics-table')?.closest('[data-datatable-card]')?.dispatchEvent(new CustomEvent('datatable:reload'));
}

function setBusy(root, busy) {
    const body = root.querySelector('[data-analytics-body]');
    body.toggleAttribute('data-loading', busy);
    body.setAttribute('aria-busy', String(busy));
    root.querySelector('[data-analytics-status]').textContent = busy ? config.texts.loading : '';
}

async function loadPeriod(root, period) {
    const url = root.dataset.summaryUrl;
    const error = root.querySelector('[data-analytics-error]');
    root.dataset.period = period;
    error.hidden = true;
    setBusy(root, true);

    try {
        const payload = await http.get(url, { period }, { silent: true });
        const summary = payload?.data?.summary ?? payload?.summary;

        if (!summary) {
            throw new Error('Empty summary');
        }

        apply(root, summary);
        syncLinks(root, period);
        reloadTable(root, period);
    } catch {
        error.hidden = false;
    } finally {
        setBusy(root, false);
    }
}

function bindPeriod(root) {
    const select = root.querySelector('select[data-analytics-period], [data-analytics-period] select');

    select?.addEventListener('change', () => {
        const period = select.value;

        if (!period) {
            return;
        }

        if (!root.dataset.summaryUrl) {
            const url = new URL(root.dataset.pageUrl, window.location.href);
            url.searchParams.set('period', period);
            window.location.assign(url.toString());
            return;
        }

        loadPeriod(root, period);
    });

    root.addEventListener('analytics:retry', () => {
        if (root.dataset.period) {
            loadPeriod(root, root.dataset.period);
        }
    });
}

/* ---------- Mouse drag on swipe rows ---------- */

export function initDragScroll(root) {
    root.querySelectorAll('[data-drag-scroll]:not([data-drag-ready])').forEach((row) => {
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
        row.addEventListener(
            'click',
            (event) => {
                if (moved) {
                    event.preventDefault();
                    event.stopPropagation();
                    moved = false;
                }
            },
            true,
        );
    });
}

export default function initAnalytics(page) {
    const root = page.querySelector('[data-analytics]') ?? page;
    const island = root.querySelector('script[data-analytics-config]');

    initDragScroll(root);
    bindPeriod(root);

    if (!island) {
        return;
    }

    config = { ...config, ...JSON.parse(island.textContent || '{}') };
    observeCharts(root);
    document.addEventListener('theme:change', () => redrawMounted(root, false));
}
