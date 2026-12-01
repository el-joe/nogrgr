{{--
    Donut + legend card: Status Mix (Figma 12:16344, 448 × 275, donut 151 beside the legend)
    and Buyer Mix (12:16815, big donut above the legend, $stacked). Card white r16 p24;
    title SemiBold 16 #111, subtitle 12 #9CA3AF; centre total Bold + small caps caption;
    legend rows: 10 px dot · label 14 · count SemiBold 14 · share 12 #9CA3AF.
    Data: $id, $title, $subtitle, $rows (list<{label, display, percent_label, tone}>), $total,
    $center (caption), $tones (tone => hex), $stacked (bool), $class?
--}}
@php
    $stacked ??= false;
@endphp
<section @class(['flex min-w-0 flex-col gap-4 rounded-[16px] bg-surface p-6', $class ?? null]) aria-labelledby="mix-{{ $id }}-title" data-analytics-mix="{{ $id }}" data-reveal="fade-up">
    <header class="grid gap-2">
        <h3 id="mix-{{ $id }}-title" class="text-base font-semibold leading-5 text-[var(--vnd-card-title)]">{{ $title }}</h3>
        <p class="text-xs leading-[18px] text-[var(--vnd-text-faint)]">{{ $subtitle }}</p>
    </header>
    <div @class(['flex gap-6', 'flex-col items-stretch' => $stacked, 'flex-col items-center sm:flex-row' => ! $stacked])>
        <div @class(['relative shrink-0 self-center', 'size-[220px] sm:size-[280px]' => $stacked, 'size-[151px]' => ! $stacked]) dir="ltr">
            <canvas data-analytics-donut="{{ $id }}" role="img" aria-label="{{ $title }}"></canvas>
            <p class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center leading-none">
                <span @class(['font-bold text-[var(--vnd-title)]', 'text-[56px] sm:text-[64px]' => $stacked, 'text-[23px]' => ! $stacked]) data-mix-total>{{ $total }}</span>
                <span @class(['uppercase text-[var(--vnd-text-faint)]', 'mt-2 text-sm' => $stacked, 'mt-1.5 text-[8px]' => ! $stacked])>{{ $center }}</span>
            </p>
        </div>
        <ul class="grid min-w-0 flex-1 content-center gap-3 self-stretch" data-mix-legend>
            @forelse ($rows as $row)
                <li class="grid grid-cols-[1fr_auto_3.5rem] items-center gap-3">
                    <span class="flex min-w-0 items-center gap-2 text-sm leading-[19.5px] text-[var(--vnd-text-sub)]">
                        <span class="size-2.5 shrink-0 rounded-full" @style(['background-color: '.($tones[$row['tone']] ?? $tones['muted'])]) aria-hidden="true"></span>
                        <span class="truncate">{{ $row['label'] }}</span>
                    </span>
                    <span class="text-sm font-semibold leading-[19.5px] text-[var(--vnd-card-title)]" dir="ltr">{{ $row['display'] }}</span>
                    <span class="text-end text-xs text-[var(--vnd-text-faint)]" dir="ltr">{{ $row['percent_label'] }}</span>
                </li>
            @empty
                <li class="text-sm text-[var(--vnd-text-faint)]">{{ __('reporting::vendor_analytics.page.chart_empty') }}</li>
            @endforelse
        </ul>
    </div>
</section>
