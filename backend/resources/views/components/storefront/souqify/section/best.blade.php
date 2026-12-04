{{--
    Souqify "Best Seller" band (v2–v6).
      groups     v2: gradient band — slides of [large card + three wide cards] (below lg: [large card] [two wide cards]), pill pagination
      rail       v3: teal band — centred title, card rail, "Explore all"
      spotlight  v4: green band — progressive left spotlight slider, pagination
      fan        v5 (Kids 1:83907 / m 1:79643): the Figma scalloped orange band (local SVG), the
                 Figma groups of three tilted Deal Cards placed by spotlight slots (swipe / drag,
                 no dots or arrows: the frame draws none)
      stagger    v6 (Style 1:84349 / m 1:79997): the Figma scalloped band with its 20% water caustic
                 (baked webp), a rail of Deal Cards at the Figma offsets (5-card rhythm 0 / 43 / 12 /
                 43 / 0, 235 wide, 38 apart); phones: a rail of two-card columns, every other
                 column 36 lower (1:80011 / 1:80014)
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
                {{-- Phone + tablet (Figma 376:11001 / 376:11477): per three cards a large card slide and a slide of two wide
                     cards. Phones snap to each slide, tablets to the pair. --}}
                <div class="relative lg:hidden">
                    <div class="swiper !overflow-visible" data-rail='{"spaceBetween":8,"freeMode":false,"paginationType":"bullets","breakpoints":{"768":{"spaceBetween":12,"slidesPerGroup":2}}}' aria-label="{{ $title }}">
                        <div class="swiper-wrapper">
                            @foreach (array_chunk($cards, 3) as $group)
                                <div class="swiper-slide sq-best-m sq-best-m-big" data-reveal="fade-up">
                                    <x-sf::souqify.product-card :card="$group[0]" />
                                </div>
                                @if (count($group) > 1)
                                    <div class="swiper-slide sq-best-m sq-best-m-list" data-reveal="fade-up">
                                        @foreach (array_slice($group, 1) as $card)<x-sf::souqify.product-card :card="$card" variant="wide" />@endforeach
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </div>
                    <div class="sq-dots sq-best-m-dots"><div class="swiper-pagination !static" data-motion-pagination></div></div>
                </div>
                <div class="relative max-lg:hidden">
                    {{-- Fresh 1:82089: a 251 card + a column of three 401 wide cards per group, two groups per view (desktop only). --}}
                    <div class="swiper" data-rail='{"spaceBetween":18,"paginationType":"bullets"}' aria-label="{{ $title }}">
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
                        'tablet' => ['slots' => [[0, 0, 1], [0.92402, 0.03046, 0.96111], [1.77419, 0.10493, 0.86391], [2.55545, 0.19293, 0.77608], [3.26624, 0.25385, 0.71099]], 'endGap' => 16, 'maxFit' => 1.12],
                    ] : [
                        /* v5 Kids 1:83928 (m 1:79657): two groups of three Deal Cards (228.76 x 366.14; phone 160 x 256.1)
                           as the frame draws them — [x, y, scale, rotate°, z] of each card's upright box in first-card widths:
                           tilted -12° at the start, upright on top, tilted 9° at the end; the next group starts under the first. */
                        'layout' => 'left',
                        'loop' => count($cards) >= 13,
                        'hideQueued' => true,
                        'slots' => [[0.48659, 0.44030, 1, -12, 4], [1.34995, 0, 1, 0, 6], [2.39719, 0.21897, 1, 9, 5], [2.82680, 0.36161, 1, -12, 1], [3.65078, 0.03712, 1, 0, 3], [4.60477, 0.32611, 1, 9, 2]],
                        'endGap' => 30,
                        'mobile' => ['slots' => [[0.15519, 0.40013, 1, -12, 1], [0.5875, 0, 1, 0, 3], [1.25569, 0.23688, 1, 9, 2]], 'endGap' => 0],
                    ];
                @endphp
                <x-sf::souqify.spotlight :cards="$cards" :layout="$style === 'fan' ? 'fan' : 'left'" :tune="$fan" :dots="$style === 'spotlight'" />
            @else
                @if ($style === 'stagger')
                    <x-sf::souqify.rail :cards="$cards" :label="$title" :desktop-space="38" class="sq-rail-stagger max-lg:hidden" />
                    <x-sf::souqify.rail :cards="$cards" :rows="2" :label="$title" :space="22" class="sq-rail-stagger-m lg:hidden" />
                @else
                    <x-sf::souqify.rail :cards="$cards" :label="$title" />
                @endif
                @if ($style === 'rail' && $more)
                    <div class="mt-6 flex justify-center"><a href="{{ $more }}" class="sq-outline-btn sq-outline-light mo-press">{{ __st('souqify.home.explore_all') }}</a></div>
                @endif
            @endif
        </div>
    </section>
@endif
