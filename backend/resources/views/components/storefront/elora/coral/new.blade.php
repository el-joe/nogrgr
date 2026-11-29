{{--
    Elora Coral "New In" (Figma 1:27785, phone m 1:25113): pale-yellow band, heading + "see all",
    a swipeable rail of the Essence vertical card scaled to the frame's 282 / 192 wide cards.
--}}
@props(['cards' => [], 'section' => [], 'delivery' => null])
@if ($cards !== [])
    @php
        $title = $section['title_text'] ?? __st($section['title']);
        $more = isset($section['more']) && $section['more'] && Route::has($section['more']) ? route($section['more']) : null;
    @endphp
    <section class="coral-new" aria-label="{{ $title }}">
        <div class="elo-home-wrap">
            <x-sf::elora.heading :title="$title" :more="$more" class="coral-heading" />
            <div class="swiper coral-new-rail !overflow-visible" data-rail='{"spaceBetween":16,"breakpoints":{"1024":{"spaceBetween":24}}}' aria-label="{{ $title }}">
                <div class="swiper-wrapper">
                    @foreach ($cards as $index => $card)
                        <div class="swiper-slide coral-new-slide" data-reveal="fade-up">
                            <x-sf::elora.product-card :card="$card" :eager="$index < 2" :badges="false" :delivery="$delivery" class="coral-new-card" />
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>
@endif
