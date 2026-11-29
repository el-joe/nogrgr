{{--
    Elora Noir "Best Seller" (Figma 1:27458, phone m 1:24825): yellow band on desktop, navy
    ring band on phones; heading + the card fan (custom spotlight slider, old-system-docs/
    home-pages-custom-sliders.md — Figma shows it here): six overlapping vertical cards, the front
    one largest, the rest tucked behind and smaller; swipe / drag / arrow keys bring the next
    one forward. Phone: three cards and dots. The cards are the shared Elora card scaled up.
--}}
@props(['cards' => [], 'section' => [], 'delivery' => null])
@if (count($cards) >= 3)
    @php
        $title = $section['title_text'] ?? __st($section['title']);
        $more = isset($section['more']) && Route::has($section['more']) ? route($section['more']) : null;
        $cards = array_slice($cards, 0, 8);
    @endphp
    <section class="noir-best" aria-label="{{ $title }}">
        <div class="elo-home-wrap">
            <x-sf::elora.heading :title="$title" :more="$more" class="noir-heading" />
            <div class="noir-fan" data-reveal="fade-up">
                <div class="swiper mo-spotlight elo-spotlight noir-fan-swiper" data-spotlight='{"layout":"left","loop":false,"minScale":0.55,"step":0.056,"overlap":0.29,"cap":6,"depth":0,"fade":0,"mobile":{"step":0.155,"overlap":0.33,"cap":2}}' aria-roledescription="carousel" aria-label="{{ $title }}">
                    <div class="swiper-wrapper">
                        @foreach ($cards as $card)
                            <div class="swiper-slide !h-auto">
                                <x-sf::elora.product-card :card="$card" :badges="false" :delivery="$delivery" class="elo-card-spot" />
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="noir-fan-dots lg:hidden" data-spotlight-dots role="presentation"></div>
            </div>
        </div>
    </section>
@endif
