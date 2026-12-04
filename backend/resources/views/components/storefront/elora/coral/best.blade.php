{{--
    Elora Coral "Best Seller" (Figma 1:27986, phone m 1:25121): yellow band (phone: green
    gradient), heading + "see all", then a swipeable row of groups — one big vertical card, then
    a column with two small vertical cards over one wide card — repeated; phone shows the same
    groups smaller with dots. The cards are the shared Elora cards (vertical scaled, wide =
    elora/noir/card). Not the spotlight fan (Figma shows plain rails here).
--}}
@props(['cards' => [], 'section' => [], 'delivery' => null])
@if ($cards !== [])
    @php
        $title = $section['title_text'] ?? __st($section['title']);
        $more = isset($section['more']) && $section['more'] && Route::has($section['more']) ? route($section['more']) : null;
        $groups = array_chunk(array_values($cards), 4);
        $all = array_values($cards);
        /* Phone/tablet pill (Figma 366:10147): "-20%" or "70% Sold" from the card data, none without. */
        $pill = function ($c) {
            if ($c->discount) {
                return '-'.$c->discount.'%';
            }
            $sold = $c->flash !== null ? $c->flashProgress() : ($c->stockLeft !== null && $c->soldCount > 0 ? (int) round($c->soldCount / ($c->soldCount + max(0, $c->stockLeft)) * 100) : null);

            return $sold ? __st('elora.card.sold_percent', ['percent' => $sold]) : null;
        };
    @endphp
    <section class="coral-best" aria-label="{{ $title }}">
        <div class="elo-home-wrap">
            <x-sf::elora.heading :title="$title" :more="$more" class="coral-heading" />
            <div class="coral-best-desktop">
            <div class="swiper coral-best-rail !overflow-visible" data-rail='{"spaceBetween":9,"breakpoints":{"1024":{"spaceBetween":15}}}' aria-label="{{ $title }}">
                <div class="swiper-wrapper">
                    @foreach ($groups as $group)
                        <div class="swiper-slide coral-best-big" data-reveal="fade-up"><x-sf::elora.product-card :card="$group[0]" :badges="false" :delivery="$delivery" /></div>
                        @if (count($group) > 1)
                            <div class="swiper-slide coral-best-col" data-reveal="fade-up">
                                <div class="coral-best-pair">
                                    @foreach (array_slice($group, 1, 2) as $card)
                                        <x-sf::elora.product-card :card="$card" :badges="false" :delivery="$delivery" class="coral-best-small" />
                                    @endforeach
                                </div>
                                @if (isset($group[3]))
                                    <x-sf::elora.noir.card :card="$group[3]" size="coral-best" :delivery="$delivery" />
                                @endif
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
            </div>
            {{-- Phone / tablet (< 1024): big card + one flat swipeable rail of full-size small cards. --}}
            <div class="coral-best-mobile">
                <div class="coral-best-big"><x-sf::elora.product-card :card="$all[0]" :badges="false" :delivery="$delivery" /></div>
                @if (count($all) > 1)
                    <div class="swiper coral-best-mrail" data-rail='{"spaceBetween":9,"paginationType":"bullets","breakpoints":{"768":{"spaceBetween":12}}}' aria-label="{{ $title }}">
                        <div class="swiper-wrapper">
                            @foreach (array_slice($all, 1) as $card)
                                <div class="swiper-slide"><x-sf::elora.product-card :card="$card" :badges="false" :pill="$pill($card)" :delivery="$delivery" class="coral-best-sm" /></div>
                            @endforeach
                        </div>
                    </div>
                    <div class="coral-best-dots" data-motion-pagination></div>
                @endif
            </div>
        </div>
    </section>
@endif
