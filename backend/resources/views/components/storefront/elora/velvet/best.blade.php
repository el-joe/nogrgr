{{--
    Elora Velvet "Best Seller" (Figma 1:29683, phone m 1:26145): accent band with the hard-light photo texture,
    centred white title, then swipeable tilted vertical cards (193 x 317, each tilted and stepped like the frame)
    and the outlined "Explore all" pill. Phones: pages of a 2 x 2 staggered grid of tilted cards (164 wide).
    Touch swipe + mouse drag + trackpad (Swiper rail); the tilt straightens on hover.
--}}
@props(['cards' => [], 'section' => [], 'delivery' => null])
@if ($cards !== [])
    @php
        $title = $section['title_text'] ?? __st($section['title']);
        $more = isset($section['more']) && $section['more'] && Route::has($section['more']) ? route($section['more']) : null;
        $pages = array_chunk(array_values($cards), 4);
    @endphp
    <section class="vlv-best" aria-label="{{ $title }}">
        <div class="vlv-wrap">
            <h2 class="vlv-best-title" data-reveal="fade-up">{{ $title }}</h2>
            <div class="swiper vlv-best-rail vlv-best-rail-wide !overflow-visible" data-rail='{"spaceBetween":0}' aria-label="{{ $title }}">
                <div class="swiper-wrapper">
                    @foreach ($cards as $card)
                        <div class="swiper-slide vlv-best-slide" data-reveal="fade-up">
                            <x-sf::elora.breeze.card :card="$card" size="vlv-best" :delivery="$delivery" />
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="swiper vlv-best-rail vlv-best-rail-narrow" data-rail='{"spaceBetween":10,"slidesPerView":1,"freeMode":false}' aria-label="{{ $title }}">
                <div class="swiper-wrapper">
                    @foreach ($pages as $page)
                        <div class="swiper-slide vlv-best-page">
                            @foreach ($page as $card)
                                <x-sf::elora.breeze.card :card="$card" size="vlv-best" :delivery="$delivery" />
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
            @if ($more)
                <a href="{{ $more }}" class="vlv-pill vlv-pill-light mo-press">{{ __st('elora.home.explore_all') }}</a>
            @endif
        </div>
    </section>
@endif
