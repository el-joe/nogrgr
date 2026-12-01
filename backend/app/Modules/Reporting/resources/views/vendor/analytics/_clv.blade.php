{{--
    Customer lifetime value tab body (VEN-045c, Figma 12:16815 / m 12:25310): KPI row; Top
    customer spend (684) + Buyer mix donut (448); full-width Customer momentum line; What to
    watch insights; Customer ranking table with the brand header row.
--}}
@php
    $charts = collect($summary->charts)->keyBy('id');
    $mix = $charts['buyer_mix'] ?? null;
    $mixSeries = $mix['series'][0] ?? ['data' => [], 'tones' => []];
    $mixSum = array_sum($mixSeries['data']);
    $mixRows = [];
    foreach ($mix['labels'] ?? [] as $index => $label) {
        $value = $mixSeries['data'][$index] ?? 0;
        $mixRows[] = [
            'label' => $label,
            'display' => \App\Modules\Reporting\Support\ReportFormat::number($value),
            'percent_label' => \App\Modules\Reporting\Support\ReportFormat::percent($mixSum > 0 ? round($value / $mixSum * 100, 1) : 0),
            'tone' => $mixSeries['tones'][$index] ?? 'muted',
        ];
    }
    $leaderColors = ['#03AA00', '#F0C800', '#424AFF', '#FD6F04'];
@endphp
@include('reporting::vendor.analytics._kpis')

<div class="grid gap-6 xl:grid-cols-[minmax(0,684fr)_minmax(0,448fr)]">
    @include('reporting::vendor.analytics._leaders')
    @include('reporting::vendor.analytics._mix', [
        'id' => 'buyer_mix',
        'title' => $mix['title'] ?? __('reporting::vendor_analytics.charts.buyer_mix.title'),
        'subtitle' => $mix['subtitle'] ?? __('reporting::vendor_analytics.charts.buyer_mix.subtitle'),
        'rows' => $mixRows,
        'total' => $mix['total'] ?? '0',
        'center' => __('reporting::vendor_analytics.page.center.buyer_mix'),
        'stacked' => true,
    ])
</div>

@if ($charts->has('clv_momentum'))
    @include('reporting::vendor.analytics._chart', ['chart' => $charts['clv_momentum']])
@endif

@if ($summary->insights)
    <section class="grid gap-4 rounded-[12px] bg-surface p-4" aria-labelledby="analytics-insights-title" data-analytics-insights data-reveal="fade-up">
        <h3 id="analytics-insights-title" class="text-xl font-semibold leading-[1.5] text-[var(--vnd-card-title)]">{{ __('reporting::vendor_analytics.insights_title') }}</h3>
        <ul class="grid gap-4 sm:grid-cols-3">
            @foreach ($summary->insights as $insight)
                <li class="grid gap-1 rounded-[12px] bg-[var(--vnd-box)] p-4" data-insight="{{ $insight['key'] }}">
                    <p class="text-sm text-[var(--vnd-text-sub)]">{{ $insight['label'] }}</p>
                    <p class="truncate text-2xl font-bold leading-[1.5] text-[var(--vnd-title)]"><bdi data-insight-value>{{ $insight['value'] }}</bdi></p>
                    <p class="text-xs text-[var(--vnd-text-faint)]" data-insight-detail>{{ $insight['detail'] }}</p>
                </li>
            @endforeach
        </ul>
    </section>
@endif

@include('reporting::vendor.analytics._table', ['brandHead' => true])
