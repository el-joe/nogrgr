{{--
    Elora Noir flash sale (Figma 1:27037, phone m 1:24571): full-bleed mesh-gradient panel
    (CSS layered gradients, decisions.md #162), "Flash Sale" between two yellow bolts, a swipeable
    row — first big card, then the middle column (flip countdown "Ends in" + two wide cards),
    then big cards — and the outlined "Shop now" pill. Big cards are the shared Elora card scaled
    up (zoom). Hidden without a live sale or deals.
--}}
@props(['sale' => null, 'deals' => [], 'delivery' => null])
@if ($sale && $deals !== [])
    @php
        $more = route('storefront.offers', ['flash' => 1]);
        $slides = [];
        $rest = array_values($deals);
        $slides[] = ['big', array_splice($rest, 0, 1)];
        $slides[] = ['mid', array_splice($rest, 0, 2)];
        while ($rest !== []) {
            $slides[] = ['big', array_splice($rest, 0, 1)];
        }
    @endphp
    <section class="noir-flash" aria-labelledby="noir-flash-title">
        <div class="noir-flash-inner">
            <div class="noir-flash-head" data-reveal="zoom">
                <span class="nz-ico nz-ico-bolt" data-bolt aria-hidden="true"></span>
                <h2 id="noir-flash-title" class="noir-flash-title">{{ __st('elora.flash.title') }}</h2>
                <span class="nz-ico nz-ico-bolt nz-ico-bolt-end" data-bolt aria-hidden="true"></span>
            </div>
            <div class="noir-flash-railwrap" data-reveal="fade-up">
                <div class="swiper noir-flash-rail" data-rail='{"spaceBetween":12}' aria-label="{{ __st('elora.flash.title') }}">
                    <div class="swiper-wrapper">
                        @foreach ($slides as [$kind, $cards])
                            @continue($cards === [])
                            @if ($kind === 'big')
                                <div class="swiper-slide noir-flash-big"><x-sf::elora.product-card :card="$cards[0]" :badges="false" :delivery="$delivery" tight /></div>
                            @else
                                <div class="swiper-slide noir-flash-mid">
                                    <div class="noir-flash-timer">
                                        <span class="noir-flash-ends">{{ __st('elora.flash.ends_in') }}</span>
                                        <x-sf::elora.countdown :ends-at="$sale->endsAt" :days="false" data-countdown-total class="noir-countdown" />
                                    </div>
                                    @foreach ($cards as $card)
                                        <x-sf::elora.noir.card :card="$card" size="flash" :delivery="$delivery" />
                                    @endforeach
                                </div>
                            @endif
                        @endforeach
                    </div>
                </div>
                <button type="button" class="elo-round-btn noir-arrow noir-arrow-prev" data-motion-prev aria-label="{{ __st('catalog.rail.previous') }}"><x-ui::icon name="chevron-left" :size="20" class="rtl:-scale-x-100" /></button>
                <button type="button" class="elo-round-btn noir-arrow noir-arrow-next" data-motion-next aria-label="{{ __st('catalog.rail.next') }}"><x-ui::icon name="chevron-right" :size="20" class="rtl:-scale-x-100" /></button>
            </div>
            <a href="{{ $more }}" class="noir-flash-more mo-press" data-reveal="fade-up">{{ __st('elora.home.shop_now') }}</a>
        </div>
    </section>
@endif
