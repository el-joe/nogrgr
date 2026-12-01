{{--
    Order analytics "Status" table card (Figma 12:16534, 1156 × 412): white r12 p16, title
    SemiBold 24 + subtitle 16 #787878; table Status (tinted pill with dot) · Orders ·
    Proportion (8 px bar r39 on #D9D9D9) · Share; footer 12 "366 total orders across 4
    statuses". Rows refresh in place ([data-breakdown-rows] / [data-breakdown-footer]).
    Data: $summary->breakdown, $bars (tone => hex).
--}}
@php
    $breakdown = $summary->breakdown ?? ['rows' => [], 'total' => 0, 'footer' => ''];
@endphp
<section class="grid gap-6 rounded-[12px] bg-surface p-4" aria-labelledby="analytics-breakdown-title" data-analytics-breakdown data-reveal="fade-up">
    <header class="grid gap-2 leading-[1.5]">
        <h3 id="analytics-breakdown-title" class="text-xl font-semibold text-[var(--vnd-card-title)] sm:text-2xl">{{ __('reporting::vendor_analytics.breakdown.title') }}</h3>
        <p class="text-sm text-[var(--vnd-text-sub)] sm:text-base">{{ __('reporting::vendor_analytics.page.breakdown_subtitle') }}</p>
    </header>
    <div class="overflow-x-auto" data-drag-scroll>
        <table class="vnd-table w-full min-w-[560px] text-start">
            <thead>
                <tr>
                    <th scope="col" class="w-[22%] px-2 text-start">{{ __('reporting::vendor_analytics.breakdown.columns.status') }}</th>
                    <th scope="col" class="w-[14%] px-2 text-center">{{ __('reporting::vendor_analytics.breakdown.columns.orders') }}</th>
                    <th scope="col" class="px-2 text-center">{{ __('reporting::vendor_analytics.breakdown.columns.proportion') }}</th>
                    <th scope="col" class="w-[10%] px-2 text-center">{{ __('reporting::vendor_analytics.breakdown.columns.share') }}</th>
                </tr>
            </thead>
            <tbody data-breakdown-rows>
                @forelse ($breakdown['rows'] as $row)
                    @php($color = $bars[$row['tone']] ?? $bars['muted'])
                    <tr>
                        <td class="px-2">
                            <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium" @style(['color: '.$color, 'background-color: color-mix(in srgb, '.$color.' 14%, transparent)'])>
                                <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>{{ $row['label'] }}
                            </span>
                        </td>
                        <td class="px-2 text-center" dir="ltr">{{ $row['display'] }}</td>
                        <td class="px-2">
                            <span class="block h-2 overflow-hidden rounded-[39px] bg-[#D9D9D9] dark:bg-[#2B2B2B]" role="presentation">
                                <span class="vnd-analytics-bar block h-full rounded-[39px]" @style(['width: '.max(0, min(100, $row['percent'])).'%', 'background-color: '.$color])></span>
                            </span>
                        </td>
                        <td class="px-2 text-center" dir="ltr">{{ $row['percent_label'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-2 text-center">{{ __('reporting::vendor_analytics.page.breakdown_empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <p class="text-xs text-[var(--vnd-text-faint)]" data-breakdown-footer>{{ $breakdown['footer'] }}</p>
</section>
