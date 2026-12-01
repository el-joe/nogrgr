{{--
    Server-side table card of an analytics tab (Figma 12:16594 Monthly Performance / CLV
    Customer Ranking): white r12 p16, title SemiBold 24 + subtitle 16 #787878, Yajra table
    (vendor table look; $brandHead paints the CLV header row #FD6F04 with white text). The
    period travels as hidden filters so a period switch reloads the rows in place.
    Data: $tab, $tableTitle, $columns, $order, $period, $filters, $brandHead?
--}}
<section @class(['grid gap-6 rounded-[12px] bg-surface p-4', 'vnd-analytics-brand-head' => $brandHead ?? false]) aria-labelledby="analytics-table-title" data-reveal="fade-up">
    <header class="grid gap-2 leading-[1.5]">
        <h3 id="analytics-table-title" class="text-xl font-semibold text-[var(--vnd-card-title)] sm:text-2xl">{{ $tableTitle }}</h3>
        <p class="text-sm text-[var(--vnd-text-sub)] sm:text-base">{{ __('reporting::vendor_analytics.page.table_subtitles.'.$tab->value) }}</p>
    </header>
    <div data-filter-for="analytics-table" hidden>
        <input type="hidden" name="period" value="{{ $period?->value }}" data-filter data-analytics-filter="period">
        <input type="hidden" name="from" value="{{ $period === null ? $filters->start()->toDateString() : '' }}" data-filter data-analytics-filter="from">
        <input type="hidden" name="to" value="{{ $period === null ? $filters->end()->toDateString() : '' }}" data-filter data-analytics-filter="to">
    </div>
    <x-ui::datatable
        id="analytics-table"
        :url="vendor_route('analytics.data', ['tab' => $tab->value])"
        :columns="$columns"
        :order="[$order]"
        :page-length="12"
        :per-page="[12, 24, 48]"
        :empty-title="__('reporting::vendor_analytics.table_empty_title')"
        :empty-description="__('reporting::vendor_analytics.table_empty_description')"
    />
</section>
