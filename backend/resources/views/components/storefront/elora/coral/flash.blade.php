{{--
    Elora Coral flash sale (Figma 1:27547, phone m 1:24948): accent panel with diagonal stripes,
    "Flash Sale" + the yellow bolt and "see all", a swipeable rail of columns of three wide cards
    (photo panel, "N% Sold" tag, heart, cart), then the "Ends in" boxes and the full-width white
    "Shop now" pill. Touch swipe + mouse drag + trackpad. Hidden without a live sale or deals.
--}}
@props(['sale' => null, 'deals' => [], 'delivery' => null])
@if ($sale && $deals !== [])
    @php
        $more = route('storefront.offers', ['flash' => 1]);
        $columns = array_chunk(array_values($deals), 3);
        /* Below 1024: one column per swipe, no peek, dots; desktop keeps the free-mode rail. */
        $rail = json_encode(['spaceBetween' => 12, 'paginationType' => 'bullets', 'slidesPerView' => 1, 'slidesPerGroup' => 1, 'freeMode' => ['enabled' => false], 'breakpoints' => ['0' => ['spaceBetween' => 16], '768' => ['spaceBetween' => 24], '1024' => ['slidesPerView' => 'auto', 'slidesPerGroup' => 1, 'spaceBetween' => 20, 'freeMode' => ['enabled' => true, 'sticky' => true, 'momentumRatio' => 0.6, 'momentumBounceRatio' => 0.4]]]]);
    @endphp
    <section class="coral-flash" aria-labelledby="coral-flash-title">
        <div class="coral-flash-inner">
            <div class="elo-heading coral-flash-head" data-reveal="fade-up">
                <h2 id="coral-flash-title" class="elo-heading-title"><span>{{ __st('elora.flash.title') }}</span><span class="coral-bolt" data-bolt aria-hidden="true"></span></h2>
                <a href="{{ $more }}" class="elo-see-all elo-heading-link">{{ __st('elora.home.see_all') }}</a>
            </div>
            <div class="coral-flash-railwrap" data-reveal="fade-up">
                <div class="swiper coral-flash-rail" data-rail="{{ $rail }}" aria-label="{{ __st('elora.flash.title') }}">
                    <div class="swiper-wrapper">
                        @foreach ($columns as $column)
                            <div class="swiper-slide coral-flash-col">
                                @foreach ($column as $card)
                                    <x-sf::elora.noir.card :card="$card" size="coral-flash" :delivery="$delivery" />
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="coral-flash-dots" data-motion-pagination></div>
                <button type="button" class="elo-round-btn coral-arrow coral-arrow-prev" data-motion-prev aria-label="{{ __st('catalog.rail.previous') }}"><x-ui::icon name="chevron-left" :size="20" class="rtl:-scale-x-100" /></button>
                <button type="button" class="elo-round-btn coral-arrow coral-arrow-next" data-motion-next aria-label="{{ __st('catalog.rail.next') }}"><x-ui::icon name="chevron-right" :size="20" class="rtl:-scale-x-100" /></button>
            </div>
            <div class="coral-flash-foot" data-reveal="fade-up">
                <div class="coral-flash-timer">
                    <span class="coral-flash-ends">{{ __st('elora.flash.ends_in') }}</span>
                    <x-sf::elora.countdown :ends-at="$sale->endsAt" class="coral-countdown" />
                </div>
                <a href="{{ $more }}" class="coral-flash-more mo-press">{{ __st('elora.home.shop_now') }}</a>
            </div>
        </div>
    </section>
@endif
