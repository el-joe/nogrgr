{{--
    CLV "Top Customer Spend" (Figma 12:16863, 684 wide): white r12 p16, title SemiBold 20 #111
    + subtitle 12 #888580; table Customer · Orders · spend bar (8 px r39 on #D9D9D9, colours
    cycle green / yellow / blue / orange) · amount Medium 14 #171717. Rows refresh in place
    ([data-leaders-rows]). Data: $summary->leaders, $leaderColors.
--}}
<section class="flex min-w-0 flex-col gap-4 rounded-[12px] bg-surface p-4" aria-labelledby="analytics-leaders-title" data-analytics-leaders data-reveal="fade-up">
    <header class="grid gap-1 leading-[1.5]">
        <h3 id="analytics-leaders-title" class="text-xl font-semibold text-[var(--vnd-card-title)]">{{ __('reporting::vendor_analytics.leaders_title') }}</h3>
        <p class="text-xs text-[var(--vnd-card-sub)]">{{ __('reporting::vendor_analytics.page.leaders_subtitle') }}</p>
    </header>
    <div class="overflow-x-auto" data-drag-scroll>
        <table class="vnd-table w-full min-w-[520px] text-start">
            <thead>
                <tr>
                    <th scope="col" class="w-[150px] px-2 text-start">{{ __('reporting::vendor_analytics.page.leaders_columns.customer') }}</th>
                    <th scope="col" class="w-[117px] px-2 text-center">{{ __('reporting::vendor_analytics.page.leaders_columns.orders') }}</th>
                    <th scope="col" colspan="2" class="px-2 text-center">{{ __('reporting::vendor_analytics.page.leaders_columns.spend') }}</th>
                </tr>
            </thead>
            <tbody data-leaders-rows>
                @forelse ($summary->leaders as $leader)
                    @php($color = $leaderColors[$loop->index % count($leaderColors)])
                    <tr>
                        <td class="max-w-[150px] truncate px-2" title="{{ $leader['slug'] }}">{{ $leader['name'] }}</td>
                        <td class="px-2 text-center">{{ $leader['detail'] }}</td>
                        <td class="px-2">
                            <span class="block h-2 overflow-hidden rounded-[39px] bg-[#D9D9D9] dark:bg-[#2B2B2B]" role="presentation">
                                <span class="vnd-analytics-bar block h-full rounded-[39px]" @style(['width: '.max(0, min(100, $leader['percent'])).'%', 'background-color: '.$color])></span>
                            </span>
                        </td>
                        <td class="w-[85px] px-2 text-center text-sm font-medium text-[var(--vnd-card-title)]" dir="ltr">{{ $leader['value'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-2 text-center">{{ __('reporting::vendor_analytics.page.leaders_empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
