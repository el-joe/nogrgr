{{--
    Analytics chart card (Figma "ChartCard" 12:16271): white r16, header 20/20/12 (title
    SemiBold 14 #111, subtitle 12 #9CA3AF, legend 11 with 8 px dots on the end), canvas 203 h.
    Line charts draw dotted points over a soft area, bar charts grouped rounded bars, in the
    Figma colours ($palette[id]). On phones the plot keeps 560 px and swipes sideways (touch
    + mouse drag). Empty period → "No data in this period" over a blank plot.
    Data: $chart (ReportSummary chart spec), $palette, $class?
--}}
@php
    $colors = $palette[$chart['id']] ?? ['#FD6F04', '#10B981'];
    $sum = collect($chart['series'])->sum(fn ($series) => array_sum($series['data']));
@endphp
<section @class(['flex min-w-0 flex-col rounded-[16px] bg-surface', $class ?? null]) aria-labelledby="chart-{{ $chart['id'] }}-title" data-analytics-chart="{{ $chart['id'] }}" data-reveal="fade-up">
    <header class="flex flex-wrap items-start justify-between gap-3 px-5 pb-3 pt-5">
        <div class="grid min-w-0 gap-0.5">
            <h3 id="chart-{{ $chart['id'] }}-title" class="text-sm font-semibold leading-5 text-[var(--vnd-card-title)]">{{ $chart['title'] }}</h3>
            @if ($chart['subtitle'])
                <p class="text-xs leading-[18px] text-[var(--vnd-text-faint)]">{{ $chart['subtitle'] }}</p>
            @endif
        </div>
        <ul class="flex flex-wrap items-center gap-3" data-chart-legend>
            @foreach ($chart['series'] as $index => $series)
                <li class="flex items-center gap-1.5 text-[11px] leading-[16.5px] text-[var(--vnd-text-sub)]">
                    <span class="size-2 rounded-full" @style(['background-color: '.($colors[$index] ?? $colors[0])]) aria-hidden="true"></span>{{ $series['label'] }}
                </li>
            @endforeach
        </ul>
    </header>
    <div class="overflow-x-auto px-4 pb-5" data-drag-scroll>
        <div class="relative h-[203px] min-w-[560px] md:min-w-0" dir="ltr">
            <canvas data-analytics-canvas="{{ $chart['id'] }}" data-kind="{{ $chart['type'] }}" role="img" aria-label="{{ $chart['title'] }}"></canvas>
            <p class="pointer-events-none absolute inset-0 grid place-items-center text-sm text-[var(--vnd-text-faint)]" data-chart-empty @if ($sum > 0) hidden @endif>{{ __('reporting::vendor_analytics.page.chart_empty') }}</p>
        </div>
    </div>
</section>
