{{--
    Elora Velvet "Trending Now" (Figma 1:29501, phone m 1:26268): heading + "see all", then a swipeable rail of
    wide cards (532 x 236: photo panel, sold bar, rating, price, delivery). Phones show pages of three stacked
    cards (343 x 90) you swipe through. Touch swipe + mouse drag + trackpad (Swiper rail).
--}}
@props(['cards' => [], 'section' => [], 'delivery' => null])
@if ($cards !== [])
    @php
        $title = $section['title_text'] ?? __st($section['title']);
        $more = isset($section['more']) && $section['more'] && Route::has($section['more']) ? route($section['more']) : null;
        $pages = array_chunk(array_values($cards), 3);
    @endphp
    <section class="vlv-trend" aria-label="{{ $title }}">
        <div class="vlv-wrap">
            <div class="vlv-heading" data-reveal="fade-up">
                <h2 class="vlv-heading-title">{{ $title }}</h2>
                @if ($more)<a href="{{ $more }}" class="vlv-heading-link">{{ __st('elora.home.see_all') }}</a>@endif
            </div>
            <div class="swiper vlv-trend-rail vlv-trend-rail-wide !overflow-visible" data-rail='{"spaceBetween":16}' aria-label="{{ $title }}">
                <div class="swiper-wrapper">
                    @foreach ($cards as $card)
                        <div class="swiper-slide vlv-trend-slide" data-reveal="slide-start">
                            <x-sf::elora.noir.card :card="$card" size="vlv-trend" :bar="true" :delivery="$delivery" />
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="swiper vlv-trend-rail vlv-trend-rail-narrow" data-rail='{"spaceBetween":10,"slidesPerView":1,"freeMode":false}' aria-label="{{ $title }}">
                <div class="swiper-wrapper">
                    @foreach ($pages as $page)
                        <div class="swiper-slide vlv-trend-page">
                            @foreach ($page as $card)
                                <x-sf::elora.noir.card :card="$card" size="vlv-mob" :delivery="$delivery" />
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>
@endif
