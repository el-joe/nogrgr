{{--
    Swipeable columns of wide product cards ($rows cards stacked per slide): Flash grid
    (v4 / v6), "New In" (v3 / v5 / v6) and "Trending Now" (v2–v6).
--}}
@props(['cards' => [], 'rows' => 1, 'v2' => false])
@php
    $columns = array_chunk($cards, max(1, (int) $rows));
    /* Trending v2: one card per swipe (no free mode) on phones (gap 12) and tablets (2 cards, gap 24), bullet dots; desktop keeps the free-mode rail. */
    $rail = json_encode($v2
        ? ['spaceBetween' => 24, 'paginationType' => 'bullets', 'breakpoints' => ['0' => ['spaceBetween' => 12, 'freeMode' => ['enabled' => false]], '768' => ['spaceBetween' => 24, 'freeMode' => ['enabled' => false]], '1024' => ['spaceBetween' => 24, 'freeMode' => ['enabled' => true, 'sticky' => true, 'momentumRatio' => 0.6, 'momentumBounceRatio' => 0.4]]]]
        : ['spaceBetween' => 24]);
@endphp
<div {{ $attributes->class(['elo-rail relative']) }}>
    <div @class(['swiper !overflow-visible', 'lg:!overflow-hidden' => ! $v2, 'md:!overflow-hidden' => $v2]) data-rail="{{ $rail }}">
        <div class="swiper-wrapper">
            @foreach ($columns as $column)
                <div @class(['swiper-slide !h-auto', '!w-[310px] lg:!w-[461px]' => ! $v2, '!w-[calc((100%-24px)/2)] lg:!w-[461px]' => $v2]) data-reveal="fade-up">
                    <div class="grid gap-4">
                        @foreach ($column as $card)
                            <x-sf::elora.product-card :card="$card" variant="wide" :v2="$v2" />
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    @if ($v2)<div class="elo-dots" data-motion-pagination></div>@endif
    <button type="button" class="elo-round-btn absolute -start-4 top-1/2 z-10 -translate-y-1/2 max-lg:hidden" data-motion-prev aria-label="{{ __st('catalog.rail.previous') }}"><x-ui::icon name="chevron-left" :size="20" class="rtl:-scale-x-100" /></button>
    <button type="button" class="elo-round-btn absolute -end-4 top-1/2 z-10 -translate-y-1/2 max-lg:hidden" data-motion-next aria-label="{{ __st('catalog.rail.next') }}"><x-ui::icon name="chevron-right" :size="20" class="rtl:-scale-x-100" /></button>
</div>
