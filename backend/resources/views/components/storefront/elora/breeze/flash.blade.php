{{--
    Elora Breeze flash sale (Figma 1:28196, phone m 1:25547): accent panel with a sparkle layer and
    rounded top corners — bolt + "Flash Sale" at the start, "Ends in" + countdown boxes + a next
    arrow at the end — a swipeable rail of white product tiles (photo, "-N%" tag, heart, name, price
    + struck compare) and the outlined "Explore all" pill. Desktop: one tile per slide; phones and
    tablets: columns of two tiles (the 2 x 2 grid of the phone frame). Touch swipe + mouse drag +
    trackpad (Swiper rail). Hidden without a live sale or deals.
--}}
@props(['sale' => null, 'deals' => [], 'delivery' => null])
@if ($sale && $deals !== [])
    @php
        $more = route('storefront.offers', ['flash' => 1]);
        $columns = array_chunk(array_values($deals), 2);
    @endphp
    <section class="brz-flash" aria-labelledby="brz-flash-title">
        <div class="brz-flash-inner">
            <div class="brz-flash-head" data-reveal="fade-up">
                <h2 id="brz-flash-title" class="brz-flash-title"><span class="brz-ico brz-ico-bolt" aria-hidden="true"></span><span>{{ __st('elora.flash.title') }}</span></h2>
                <div class="brz-flash-timer">
                    <span class="brz-flash-ends">{{ __st('elora.flash.ends_in') }}</span>
                    <x-sf::elora.countdown :ends-at="$sale->endsAt" class="brz-countdown" />
                    <button type="button" class="brz-flash-next" data-flash-next aria-label="{{ __st('catalog.rail.next') }}"><span class="brz-ico brz-ico-arrow" aria-hidden="true"></span></button>
                </div>
            </div>
            <div class="brz-flash-railwrap" data-reveal="fade-up">
                {{-- Desktop rail: one tile per slide. --}}
                <div class="swiper brz-flash-rail brz-flash-rail-wide" data-rail='{"spaceBetween":25.4}' aria-label="{{ __st('elora.flash.title') }}">
                    <div class="swiper-wrapper">
                        @foreach ($deals as $card)
                            <div class="swiper-slide brz-tile-slide"><x-sf::elora.breeze.tile :card="$card" /></div>
                        @endforeach
                    </div>
                </div>
                {{-- Phone / tablet rail: columns of two tiles. --}}
                <div class="swiper brz-flash-rail brz-flash-rail-narrow" data-rail='{"spaceBetween":1}' aria-label="{{ __st('elora.flash.title') }}">
                    <div class="swiper-wrapper">
                        @foreach ($columns as $column)
                            <div class="swiper-slide brz-flash-col">
                                @foreach ($column as $card)
                                    <x-sf::elora.breeze.tile :card="$card" :lazy="true" />
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="brz-flash-foot" data-reveal="fade-up">
                <a href="{{ $more }}" class="brz-pill brz-pill-light mo-press">{{ __st('elora.home.explore_all') }}</a>
            </div>
        </div>
    </section>
@endif
