{{--
    Elora Breeze "Trending Now" (Figma 1:28612, phone m 1:25830): heading + "see all", then a swipeable
    rail of vertical cards (photo with "N% Sold" tag, heart and cart; name + weight, summary, sold bar,
    rating, price, delivery) — elora/breeze/card at 245.7 wide (phone 192). Touch swipe + mouse drag +
    trackpad (Swiper rail), cards slide in from the start side.
--}}
@props(['cards' => [], 'section' => [], 'delivery' => null])
@if ($cards !== [])
    @php
        $title = $section['title_text'] ?? __st($section['title']);
        $more = isset($section['more']) && $section['more'] && Route::has($section['more']) ? route($section['more']) : null;
    @endphp
    <section class="brz-trend" aria-label="{{ $title }}">
        <div class="brz-wrap">
            <div class="brz-heading" data-reveal="fade-up">
                <h2 class="brz-heading-title">{{ $title }}</h2>
                @if ($more)<a href="{{ $more }}" class="brz-heading-link">{{ __st('elora.home.see_all') }}</a>@endif
            </div>
            <div class="swiper brz-trend-rail !overflow-visible" data-rail='{"spaceBetween":16,"breakpoints":{"1024":{"spaceBetween":20.5}}}' aria-label="{{ $title }}">
                <div class="swiper-wrapper">
                    @foreach ($cards as $index => $card)
                        <div class="swiper-slide brz-trend-slide" data-reveal="slide-start">
                            <x-sf::elora.breeze.card :card="$card" size="trend" :eager="$index < 2" :delivery="$delivery" />
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>
@endif
