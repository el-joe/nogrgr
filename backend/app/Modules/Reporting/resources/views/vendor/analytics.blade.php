{{--
    Vendor › Analytics (VEN-045, client Tenant Panel Layout): "Analytics" Bold 48 + outline
    "download report", swipeable pill tabs, tab heading Bold 32 + intro with the period
    select (212 × 56) on the end, then the tab body.
      Orders (045a, 12:16223 / m 12:24731): KPI row, Gross vs Collected + Status Mix,
        Customer momentum + Orders vs paid, Monthly performance table, Status table.
      CLV (045c, 12:16815 / m 12:25310): KPI row, Top customer spend + Buyer mix, Customer
        momentum, What to watch, Customer ranking table (brand header row).
      Shipping / Profitability (045b / 045d) keep the generic summary + table body.
    The period select swaps the Orders / CLV summary in place from $summaryUrl (JSON) with
    loading, error (retry) and empty states (panels/vendor/analytics.js); the other tabs
    reload with ?period=. Charts: Chart.js through Vite, lazily.
    Data: $tab, $tabs, $filters, $periods, $period, $summary, $summaryUrl, $tableTitle, $columns, $order.
--}}
@php
    /** @var \App\Modules\Reporting\DTOs\ReportFilterData $filters */
    $live = in_array($tab, [\App\Modules\Reporting\Enums\VendorAnalyticsTab::Orders, \App\Modules\Reporting\Enums\VendorAnalyticsTab::Clv], true) && $summaryUrl !== null;
    $query = $period !== null ? ['period' => $period->value] : ['from' => $filters->start()->toDateString(), 'to' => $filters->end()->toDateString()];
    $tabItems = [];
    foreach ($tabs as $item) {
        $tabItems[$item->value] = ['label' => $item->label(), 'href' => vendor_route('analytics', ['tab' => $item->value, ...$query])];
    }
    $heading = $live ? __('reporting::vendor_analytics.page.headings.'.$tab->value) : $tab->label();
    $intro = $live
        ? __('reporting::vendor_analytics.page.intros.'.$tab->value)
        : __('reporting::vendor_analytics.subtitles.'.$tab->value, ['period' => \App\Modules\Reporting\Support\ReportFormat::period($filters)]);
    $periodOptions = collect($periods)->mapWithKeys(fn ($item) => [$item->value => $item->label()])->all();
    if ($period === null) {
        $periodOptions = ['' => __('reporting::vendor_analytics.page.period_custom').' · '.\App\Modules\Reporting\Support\ReportFormat::period($filters)] + $periodOptions;
    }
    /* Figma chart / legend colours (12:16223, 12:16815); dark mode keeps the same hues. */
    $palette = [
        'gross_vs_collected' => ['#3B82F6', '#10B981'],
        'customer_momentum' => ['#FD6F04', '#10B981'],
        'orders_vs_paid' => ['#A78BFA', '#3B82F6'],
        'clv_momentum' => ['#3B82F6', '#FD6F04'],
    ];
    $tones = ['success' => '#10B981', 'warning' => '#F59E0B', 'info' => '#3B82F6', 'danger' => '#EF4444', 'brand' => '#FD6F04', 'muted' => '#9CA3AF', 'ink' => '#525252'];
    $analyticsConfig = [
        'palette' => $palette,
        'tones' => $tones,
        'money' => ['gross_vs_collected'],
        /* Figma draws the second momentum card (12:16382) as a line chart. */
        'lines' => ['orders_vs_paid'],
        'texts' => [
            'loading' => __('reporting::vendor_analytics.page.loading'),
            'empty' => __('reporting::vendor_analytics.page.chart_empty'),
            'breakdownEmpty' => __('reporting::vendor_analytics.page.breakdown_empty'),
            'leadersEmpty' => __('reporting::vendor_analytics.page.leaders_empty'),
        ],
        'summary' => $summary,
    ];
@endphp
<x-vendor::layout
    :title="__('reporting::vendor_analytics.title').' · '.$tab->label()"
    :heading="$heading"
    :subheading="$intro"
    page="vendor-analytics"
>
    <div
        class="vnd-analytics grid gap-6 *:min-w-0"
        data-analytics
        data-tab="{{ $tab->value }}"
        @if ($live) data-summary-url="{{ $summaryUrl }}" @endif
        data-page-url="{{ vendor_route('analytics', ['tab' => $tab->value]) }}"
        data-export-base="{{ vendor_route('analytics.export', ['tab' => $tab->value]) }}"
    >
        <header class="hidden flex-wrap items-center justify-between gap-4 lg:flex" data-reveal="fade-up">
            <h1 class="text-[48px] font-bold leading-[1.5] text-[var(--vnd-title)]">{{ __('reporting::vendor_analytics.title') }}</h1>
            <a href="{{ vendor_route('analytics.export', ['tab' => $tab->value, ...$query]) }}" class="vnd-cta vnd-cta-outline vnd-analytics-export w-[212px]" data-analytics-export>
                <x-ui::icon name="download" :size="20" />{{ __('reporting::vendor_analytics.export') }}
            </a>
        </header>

        <x-ui::tabs id="analytics-tabs" variant="pill" :active="$tab->value" :label="__('reporting::vendor_analytics.tabs_label')" :items="$tabItems" />

        <header class="flex flex-wrap items-end justify-between gap-4" data-reveal="fade-up">
            <div class="hidden min-w-0 flex-1 basis-[320px] gap-1 lg:grid">
                <h2 class="text-[26px] font-bold leading-[1.5] text-[var(--vnd-title)] sm:text-[32px]">{{ $heading }}</h2>
                <p class="text-sm leading-[1.5] text-[var(--vnd-text-sub)]">{{ $intro }}</p>
            </div>
            <div class="flex w-full flex-wrap items-center gap-3 sm:w-auto">
                <x-ui::select
                    name="period"
                    id="analytics-period"
                    :label="__('reporting::vendor_analytics.period')"
                    label-hidden
                    :options="$periodOptions"
                    :selected="$period?->value ?? ''"
                    :search="false"
                    class="vnd-analytics-period w-full sm:w-[212px]"
                    data-analytics-period
                />
                <a href="{{ vendor_route('analytics.export', ['tab' => $tab->value, ...$query]) }}" class="vnd-cta vnd-cta-outline vnd-analytics-export w-full sm:w-auto lg:hidden" data-analytics-export>
                    <x-ui::icon name="download" :size="20" />{{ __('reporting::vendor_analytics.export') }}
                </a>
            </div>
        </header>

        @if ($live)
            <div class="grid gap-6 *:min-w-0" data-analytics-body aria-live="polite">
                <p class="sr-only" data-analytics-status></p>
                <div class="grid gap-3 rounded-[16px] bg-surface p-6" data-analytics-error hidden>
                    <x-ui::error-state :title="__('reporting::vendor_analytics.page.load_error')" :retry-label="__('reporting::vendor_analytics.page.retry')" retry-event="analytics:retry" compact />
                </div>
                <div class="flex items-start gap-3 rounded-[12px] bg-surface p-4" data-analytics-empty @unless ($summary->isEmpty()) hidden @endunless>
                    <x-ui::icon name="chart" :size="24" class="shrink-0 text-primary" />
                    <div class="grid gap-1">
                        <p class="text-base font-semibold text-[var(--vnd-card-title)]">{{ __('reporting::vendor_analytics.empty_title') }}</p>
                        <p class="text-sm text-[var(--vnd-text-sub)]">{{ __('reporting::vendor_analytics.empty_description') }}</p>
                    </div>
                </div>
                @include('reporting::vendor.analytics._'.$tab->value)
            </div>
            <script type="application/json" data-analytics-config>@json($analyticsConfig)</script>
        @else
            @include('reporting::vendor._body', ['dataUrl' => vendor_route('analytics.data', ['tab' => $tab->value, ...$query])])
        @endif
    </div>
</x-vendor::layout>
