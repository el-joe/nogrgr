{{--
    Elora Coral "Trending Now" (Figma 1:27876, phone m 1:25191): heading + a swipeable row of
    wide cards (photo panel at the start, "N% Sold" tag, heart, cart; sold bar + "ordered" line).
    The card is the shared Elora wide card (elora/noir/card) at the Coral size.
--}}
@props(['cards' => [], 'section' => [], 'delivery' => null])
@if ($cards !== [])
    @php
        $title = $section['title_text'] ?? __st($section['title']);
        $more = isset($section['more']) && $section['more'] && Route::has($section['more']) ? route($section['more']) : null;
    @endphp
    <section class="coral-trend" aria-label="{{ $title }}">
        <div class="elo-home-wrap">
            <x-sf::elora.heading :title="$title" :more="$more" class="coral-heading" />
            <div class="swiper coral-trend-rail !overflow-visible" data-rail='{"spaceBetween":16}'>
                <div class="swiper-wrapper">
                    @foreach ($cards as $card)
                        <div class="swiper-slide coral-trend-slide" data-reveal="slide-start">
                            <x-sf::elora.noir.card :card="$card" size="coral-trend" :bar="true" :delivery="$delivery" />
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>
@endif
