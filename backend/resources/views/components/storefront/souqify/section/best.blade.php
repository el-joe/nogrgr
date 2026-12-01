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
                {{-- v4 1:83145: 295 / 284 / 255 / 229 / 210 / 192 cards, each tucked under the one before; dots 1:83152. --}}
                <x-sf::souqify.spotlight :cards="$cards" :layout="$style === 'fan' ? 'fan' : 'left'" :tune="$style === 'spotlight' ? ['step' => 0.07, 'overlap' => 0.2, 'minScale' => 0.6, 'chain' => 0.06, 'fade' => 0] : []" :dots="$style === 'spotlight'" />
            @else
                <x-sf::souqify.rail :cards="$cards" :label="$title" :class="$style === 'stagger' ? 'sq-rail-stagger' : ''" />
                @if ($style === 'rail' && $more)
                    <div class="mt-6 flex justify-center"><a href="{{ $more }}" class="sq-outline-btn sq-outline-light mo-press">{{ __st('souqify.home.explore_all') }}</a></div>
                @endif
            @endif
        </div>
    </section>
@endif
