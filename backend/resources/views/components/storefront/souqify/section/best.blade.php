{{--
    Souqify "Best Seller" band (v2–v6).
      groups     v2: gradient band — slides of [large card + three wide cards], pill pagination
      rail       v3: teal band — centred title, card rail, "Explore all"
      spotlight  v4: green band — progressive left spotlight slider, pagination
      fan        v5: orange scalloped band — tilted centred card fan
      stagger    v6: pink scalloped band — rail with alternating card offsets
    Hidden when there are no best sellers.
--}}
@props(['cards' => [], 'section' => []])
@if ($cards !== [])
    @php
        $style = $section['style'] ?? 'rail';
        $title = $section['title_text'] ?? __st('souqify.home.best_seller');
        $more = isset($section['more']) && Route::has($section['more']) ? route($section['more']) : null;
    @endphp
    <section @class(['sq-best sq-section', 'sq-best-'.$style]) aria-label="{{ $title }}">
        <div class="sq-hwrap">
            <x-sf::souqify.heading :title="$title" :subtitle="$section['subtitle_text'] ?? null" :more="$style === 'rail' ? null : $more" :center="$style === 'rail'" tone="light" class="mb-6 max-lg:mb-3" />
            @if ($style === 'groups')
                @php
                    $groups = [];
                    $rest = $cards;
                    while ($rest !== []) {
                        $groups[] = array_splice($rest, 0, 4);
                    }
                @endphp
                <div class="relative">
                    {{-- Fresh 1:82089 / m 1:78489: a 251 card + a column of three 401 wide cards per group, two groups per view (phone: 178 + 285, one group and a peek). --}}
                    <div class="swiper !overflow-visible lg:!overflow-hidden" data-rail='{"spaceBetween":12,"paginationType":"bullets","breakpoints":{"1024":{"spaceBetween":18}}}' aria-label="{{ $title }}">
                        <div class="swiper-wrapper">
                            @foreach ($groups as $group)
                                <div class="swiper-slide !h-auto sq-best-slide" data-reveal="fade-up">
                                    <div class="sq-best-group">
                                        <x-sf::souqify.product-card :card="$group[0]" class="h-full" />
                                        @if (count($group) > 1)
                                            <div class="sq-best-list">
                                                @foreach (array_slice($group, 1) as $card)<x-sf::souqify.product-card :card="$card" variant="wide" />@endforeach
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="sq-dots mt-5"><div class="swiper-pagination !static" data-motion-pagination></div></div>
                </div>
            @elseif ($style === 'spotlight' || $style === 'fan')
                @php
                    /* v4 fan 1:83145 (m 1:79228): [x, y, scale] of each Figma card in first-card widths
                       (295.45 / 283.96 / 255.24 / 229.29 / 210.06 / 192.21 at 0 / 273 / 524.18 / 755 / 965 / 1162;
                       phone 171.76 / 156.94 / 134.22 at 0 / 120.13 / 208.78), each tucked under the one before; dots 1:83152. */
                    $fan = $style === 'spotlight' ? [
                        'loop' => count($cards) >= 13,
                        'slots' => [[0, 0, 1], [0.92402, 0.03046, 0.96111], [1.77419, 0.10493, 0.86391], [2.55545, 0.19293, 0.77608], [3.26624, 0.25385, 0.71099], [3.93302, 0.32155, 0.65057]],
                        'endGap' => 30,
                        'mobile' => ['slots' => [[0, 0, 1], [0.69941, 0.10625, 0.91373], [1.21553, 0.25, 0.78145]], 'endGap' => 16, 'maxFit' => 1.2],
                    ] : [];
                @endphp
                <x-sf::souqify.spotlight :cards="$cards" :layout="$style === 'fan' ? 'fan' : 'left'" :tune="$fan" :dots="$style === 'spotlight'" />
            @else
                <x-sf::souqify.rail :cards="$cards" :label="$title" :class="$style === 'stagger' ? 'sq-rail-stagger' : ''" />
                @if ($style === 'rail' && $more)
                    <div class="mt-6 flex justify-center"><a href="{{ $more }}" class="sq-outline-btn sq-outline-light mo-press">{{ __st('souqify.home.explore_all') }}</a></div>
                @endif
            @endif
        </div>
    </section>
@endif
