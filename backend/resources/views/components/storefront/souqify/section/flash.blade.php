{{--
    Souqify flash sale (live sale of the shopping country that ends first + its products).
      deck       v1 1:72860: amber band — "Today's Flash Sale", "Ends in" hour / minute / second
                 tiles, side deal cards around one featured deal card (phone: side-card rail)
      rail       v2: dark striped band — card rail, vertical "Ends in" + boxes, "Shop now" pill
      stack      v3 (Tech): teal band — the title + countdown block turned a quarter at the start,
                 rail of [Deal Card + three wide cards] groups, "Shop now"
      fan        v4: green ray band — centred title with bolt, vertical countdown, tilted card fan
                 (spotlight, old-system-docs/home-pages-custom-sliders.md), "Shop now"
      cards      v5 (Kids 1:83319 / m 1:79451): orange band (baked colour-dodge photo, 200 corner cuts),
                 title + bolt bubble, two-row rail of SideProductCards, "Shop now" + vertical
                 "Ends in" and the hour / minute / second boxes
      spotlight  v6 (Style 1:84315 / m 1:79846): the accent head bar from the start edge (title,
                 "Ends in" turned a quarter + three round boxes, the hours carry the whole time
                 left), the white panel with its round top-end corner, the Figma card fan (spotlight
                 slots: six cards 289.73 → 188.49, phone three 160 → 125), outline "Shop now"
    Hidden without a live sale or without sellable deal products.
--}}
@props(['sale' => null, 'deals' => [], 'style' => 'deck'])
@if ($sale && $deals !== [])
    @php
        $more = Route::has('storefront.offers') ? route('storefront.offers', ['flash' => 1]) : null;
        $title = $sale->title !== '' ? $sale->title : __st('souqify.flash.title');
    @endphp
    <section @class(['sq-flash', 'sq-flash-'.$style]) aria-labelledby="sq-flash-title">
        @if ($style === 'deck')
            <div class="sq-hwrap">
                <div class="sq-flash-head" data-reveal="fade-up">
                    <div class="flex min-w-0 items-center gap-7 max-lg:flex-wrap max-lg:gap-3">
                        <h2 id="sq-flash-title" class="sq-flash-title">{{ $title }}</h2>
                        <span class="text-5xl font-medium text-[#242424] max-lg:hidden">{{ __st('souqify.flash.ends_in') }}</span>
                        <x-sf::souqify.countdown :ends-at="$sale->endsAt" style="boxes" labels />
                    </div>
                    @if ($more)<a href="{{ $more }}" class="sq-see-all sq-see-all-lg">{{ __st('souqify.home.view_all') }}<span class="sq-ico sq-ico-arrow rtl:-scale-x-100" aria-hidden="true"></span></a>@endif
                </div>
                @php
                    $featured = $deals[0];
                    $start = array_slice($deals, 1, 3);
                    $end = array_slice($deals, 4, 3);
                @endphp
                <div class="grid items-center gap-8 max-lg:hidden lg:grid-cols-[minmax(0,472fr)_minmax(0,368fr)_minmax(0,472fr)]">
                    <div class="grid gap-5" data-reveal-stagger>
                        @foreach ($start as $card)<x-sf::souqify.product-card :card="$card" variant="side" data-reveal="slide-start" />@endforeach
                    </div>
                    <x-sf::souqify.product-card :card="$featured" variant="deal" data-reveal="zoom" />
                    <div class="grid gap-5" data-reveal-stagger>
                        @foreach ($end as $card)<x-sf::souqify.product-card :card="$card" variant="side" data-reveal="fade-up" />@endforeach
                    </div>
                </div>
                <x-sf::souqify.rail :cards="$deals" variant="side" :rows="2" :label="$title" class="lg:hidden" />
            </div>
        @elseif ($style === 'rail' || $style === 'cards')
            @if ($style === 'cards')
                {{-- Kids 1:83320 / m 1:79452: the second Figma bolt bubble sits in the band's cut bottom-start corner. --}}
                <span class="sq-flash-bubble sq-flash-bubble-end" aria-hidden="true"></span>
            @endif
            <div class="sq-hwrap">
                @if ($style === 'cards')
                    {{-- Kids: the Figma head is the title + a bolt bubble (no "see all"; "Shop now" below links the offers). --}}
                    <div class="sq-heading sq-heading-light mb-6 max-lg:mb-3" data-reveal="fade-up">
                        <h2 id="sq-flash-title" class="sq-heading-title">{{ $title }}</h2>
                        <span class="sq-flash-bubble" aria-hidden="true"></span>
                    </div>
                @else
                    <x-sf::souqify.heading id="sq-flash-title" :title="$title" :more="$more" tone="light" class="mb-6 max-lg:mb-3" />
                @endif
                @if ($style === 'rail')
                    <x-sf::souqify.rail :cards="$deals" :label="$title" />
                @else
                    <x-sf::souqify.rail :cards="$deals" variant="side" tone="accent" :rows="2" :label="$title" :desktop-space="30.4" />
                @endif
                <div @class(['mt-6 flex items-center gap-6 max-lg:mt-4 max-lg:gap-3', 'flex-row-reverse justify-between' => $style === 'cards'])>
                    <div class="flex items-center gap-2">
                        <span class="sq-flash-ends">{{ __st('souqify.flash.ends_in') }}</span>
                        <x-sf::souqify.countdown :ends-at="$sale->endsAt" />
                    </div>
                    @if ($more)<a href="{{ $more }}" @class(['sq-pill-btn mo-press', 'flex-1' => $style === 'rail'])>{{ __st('souqify.home.shop_now') }}</a>@endif
                </div>
            </div>
        @elseif ($style === 'stack')
            @php
                $groups = [];
                $rest = $deals;
                while ($rest !== []) {
                    $groups[] = array_splice($rest, 0, 4);
                }
            @endphp
            {{-- Tech 1:82442 / m 1:78693: the head is the Figma block turned a quarter (title + "Ends in"
                 + boxes) at the start, upright above the rail below lg. Desktop: groups of a Deal Card and
                 three wide cards. Below lg (as Best Seller 372:10147): a Deal Card slide, then a slide of
                 two wide cards; phones snap to each slide, tablets to the pair. --}}
            <div class="sq-hwrap sq-fstack">
                <div class="sq-fstack-head" data-reveal="fade">
                    <div class="sq-fstack-turn">
                        <h2 id="sq-flash-title" @class(['sq-fstack-title', 'sq-fstack-title-long' => mb_strlen($title) > 10, 'sq-fstack-title-longer' => mb_strlen($title) > 14])>{{ $title }}</h2>
                        <div class="sq-fstack-timer">
                            <span class="sq-flash-ends">{{ __st('souqify.flash.ends_in') }}</span>
                            <x-sf::souqify.countdown :ends-at="$sale->endsAt" />
                        </div>
                    </div>
                </div>
                <div class="min-w-0 lg:hidden">
                    <div class="swiper !overflow-visible" data-rail='{"spaceBetween":8,"freeMode":false,"paginationType":"bullets","breakpoints":{"768":{"spaceBetween":12,"slidesPerGroup":2}}}' aria-label="{{ $title }}">
                        <div class="swiper-wrapper">
                            @foreach (array_chunk($deals, 3) as $group)
                                <div class="swiper-slide sq-fstack-m sq-fstack-m-big" data-reveal="fade-up">
                                    <x-sf::souqify.product-card :card="$group[0]" class="h-full" />
                                </div>
                                @if (count($group) > 1)
                                    <div class="swiper-slide sq-fstack-m sq-fstack-m-list" data-reveal="fade-up">
                                        @foreach (array_slice($group, 1) as $card)<x-sf::souqify.product-card :card="$card" variant="wide" />@endforeach
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </div>
                    <div class="sq-dots sq-fstack-m-dots"><div class="swiper-pagination !static" data-motion-pagination></div></div>
                </div>
                <div class="min-w-0 max-lg:hidden">
                    <div class="swiper !overflow-visible" data-rail='{"spaceBetween":21}' aria-label="{{ $title }}">
                        <div class="swiper-wrapper">
                            @foreach ($groups as $group)
                                <div class="swiper-slide !h-auto sq-fstack-slide" data-reveal="fade-up">
                                    <div class="sq-fstack-group">
                                        <x-sf::souqify.product-card :card="$group[0]" class="h-full" />
                                        @if (count($group) > 1)
                                            <div class="sq-fstack-list">
                                                @foreach (array_slice($group, 1) as $card)<x-sf::souqify.product-card :card="$card" variant="wide" />@endforeach
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
                @if ($more)<div class="sq-fstack-more"><a href="{{ $more }}" class="sq-pill-btn sq-pill-btn-sm mo-press">{{ __st('souqify.home.shop_now') }}</a></div>@endif
            </div>
        @elseif ($style === 'spotlight')
            @php
                /* [x, y, scale] of each Figma card in first-card widths (1:84327: 289.73 / 278.46 / 250.3 / 224.85 /
                   205.99 / 188.49 at x 0 / 267.71 / 514.04 / 740.39 / 946.32 / 1139.51, y 0 / 9 / 31 / 57 / 75 / 95;
                   phone 1:79858: 160 / 146.2 / 125.03 at 0 / 111.9 / 194.48, y 0 / 17 / 40), first card on top. */
                $fan = [
                    'loop' => count($deals) >= 13,
                    'slots' => [[0, 0, 1], [0.92402, 0.03106, 0.96111], [1.77419, 0.107, 0.86391], [2.55545, 0.19673, 0.77608], [3.26624, 0.25886, 0.71099], [3.93302, 0.3279, 0.65057]],
                    'endGap' => 56,
                    'mobile' => ['slots' => [[0, 0, 1], [0.69941, 0.10625, 0.91373], [1.21553, 0.25, 0.78145]], 'endGap' => 16],
                ];
            @endphp
            <div class="sq-sflash-head" data-reveal="slide-start">
                <h2 id="sq-flash-title" @class(['sq-sflash-title', 'sq-sflash-title-long' => mb_strlen($title) > 10, 'sq-sflash-title-longer' => mb_strlen($title) > 16])>{{ $title }}</h2>
                <div class="sq-sflash-timer">
                    <span class="sq-flash-ends">{{ __st('souqify.flash.ends_in') }}</span>
                    <x-sf::souqify.countdown :ends-at="$sale->endsAt" style="round" total />
                </div>
            </div>
            <div class="sq-sflash-panel">
                <div class="sq-hwrap">
                    <x-sf::souqify.spotlight :cards="$deals" layout="left" :tune="$fan" />
                    @if ($more)<div class="sq-sflash-more"><a href="{{ $more }}" class="sq-sflash-btn mo-press">{{ __st('souqify.home.shop_now') }}</a></div>@endif
                </div>
            </div>
        @else
            <div class="sq-hwrap">
                @if ($style === 'fan')
                    <h2 id="sq-flash-title" class="sq-flash-center" data-reveal="fade-up"><span class="sq-flash-bolt" aria-hidden="true"></span>{{ $title }}</h2>
                @else
                    <div class="sq-flash-pill" data-reveal="slide-start">
                        <h2 id="sq-flash-title">{{ $title }}</h2>
                        <span class="sq-flash-ends">{{ __st('souqify.flash.ends_in') }}</span>
                        <x-sf::souqify.countdown :ends-at="$sale->endsAt" style="round" />
                    </div>
                @endif
                <div @class(['grid items-center gap-6', 'lg:grid-cols-[auto_minmax(0,1fr)]' => $style === 'fan', 'sq-flash-panel' => $style === 'spotlight'])>
                    @if ($style === 'fan')
                        <div class="flex items-center gap-3 lg:flex-col-reverse max-lg:justify-center">
                            <span class="sq-flash-ends text-[#ffd428]">{{ __st('souqify.flash.ends_in') }}</span>
                            <x-sf::souqify.countdown :ends-at="$sale->endsAt" vertical />
                        </div>
                    @endif
                    {{-- v4 1:82955: near full-size Deal Cards leaning about 10° each way across the band. --}}
                    <x-sf::souqify.spotlight :cards="$deals" :layout="$style === 'fan' ? 'fan' : 'left'" :tune="$style === 'fan' ? ['step' => 0.04, 'minScale' => 0.84, 'overlap' => 0.1, 'tilt' => 10] : []" />
                    @if ($more)<div @class(['flex justify-center', 'lg:col-span-2' => $style === 'fan'])><a href="{{ $more }}" @class(['sq-pill-btn sq-pill-btn-sm mo-press', 'sq-pill-outline' => $style === 'spotlight'])>{{ __st('souqify.home.shop_now') }}</a></div>@endif
                </div>
            </div>
        @endif
    </section>
@endif
