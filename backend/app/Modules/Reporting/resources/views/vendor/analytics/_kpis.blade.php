{{--
    Analytics KPI row (Figma "KPI Card" 271 × 145, 12:16245 / 12:16837): white r12, label 14
    #787878, value Bold 32, note 12 #A3A3A3, animated illustration on the end (Lottie GIF
    stills exported from the frame; Buyers = pulsing green dot). Four columns from xl, two
    from sm, a swipe row on phones. Values refresh in place ([data-kpi] / [data-kpi-value]).
--}}
@php
    $art = [
        'gross' => ['kpi-gross.gif', 61],
        'collected' => ['kpi-collected.gif', 42],
        'outstanding' => ['kpi-outstanding.gif', 72],
        'avg_order' => ['kpi-average.gif', 54],
        'customers' => ['kpi-customers.gif', 48],
        'repeat_buyers' => ['kpi-repeat.gif', 49],
        'avg_lifetime' => ['kpi-collected.gif', 42],
    ];
@endphp
<section class="vnd-analytics-kpis -mx-4 flex snap-x snap-mandatory gap-4 overflow-x-auto px-4 pb-1 sm:mx-0 sm:grid sm:grid-cols-2 sm:gap-6 sm:overflow-visible sm:px-0 sm:pb-0 xl:grid-cols-4" aria-label="{{ $heading }}" data-drag-scroll>
    @foreach ($summary->kpis as $kpi)
        <article class="flex min-h-[127px] w-[271px] shrink-0 snap-start items-center gap-2 rounded-[12px] bg-surface px-3 py-2 sm:w-auto" data-kpi="{{ $kpi['key'] }}" data-reveal="fade-up" data-reveal-delay="{{ $loop->index * 60 }}">
            <div class="grid min-w-0 flex-1 gap-3 leading-[1.5]">
                <p class="text-sm text-[var(--vnd-text-sub)]">{{ $kpi['label'] }}</p>
                <p class="truncate text-[28px] font-bold text-[var(--vnd-title)] sm:text-[32px]"><bdi dir="ltr" data-kpi-value>{{ $kpi['value'] }}</bdi></p>
                <p class="text-xs text-[var(--vnd-text-faint)]">{{ __('reporting::vendor_analytics.page.kpi_notes.'.$kpi['key']) }}</p>
            </div>
            @if ($kpi['key'] === 'buyers')
                <span class="vnd-analytics-pulse grid size-12 shrink-0 place-items-center" aria-hidden="true"><span></span></span>
            @elseif (isset($art[$kpi['key']]))
                <img src="{{ \Illuminate\Support\Facades\Vite::asset('resources/images/vendor/analytics/'.$art[$kpi['key']][0]) }}" alt="" width="{{ $art[$kpi['key']][1] }}" height="{{ $art[$kpi['key']][1] }}" class="shrink-0 object-contain" loading="lazy" decoding="async">
            @endif
        </article>
    @endforeach
</section>
