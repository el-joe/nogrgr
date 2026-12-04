{{--
    Elora Bloom Best Seller (Figma "Elora Variants" Theme #1: desktop 1:26967, phone m 1:24434): the
    yellow band with "Best Seller" + "see all" and five cards fanned around the spotlight card
    (centre 296 wide, then 241, then 199 — each row centred, overlapping, the centre on top; phone 162 /
    132 / 109 with the outer pair cropped by the screen). The best seller (first card of the HomeService
    best-selling order) is the centre card, the next ones sit beside it alternately. Shared spotlight
    slider (core/motion/spotlight.js `seats`: swipe, mouse drag, wheel, keys, RTL, reduced motion).
    Fewer than three cards fall back to the plain rail; every product the section receives is in the fan.
--}}
@props(['cards' => [], 'section' => [], 'delivery' => null])
@php
    $cards = array_values($cards);
    /* The first five fan out around rank 1 as in Figma ([4, 2, 1, 3, 5]); every further product follows to the end side and is reached by swiping. */
    $head = array_slice($cards, 0, 5);
    $left = array_reverse(array_filter($head, static fn ($key) => $key % 2 === 1, ARRAY_FILTER_USE_KEY));
    $right = array_filter($head, static fn ($key) => $key % 2 === 0, ARRAY_FILTER_USE_KEY);
    $fan = array_merge(array_values($left), array_values($right), array_slice($cards, 5));
    $seats = '[[0,1],[0.78,0.8148],[1.51,0.6728]]';
    $title = $section['title_text'] ?? __st($section['title']);
    $more = isset($section['more']) && Route::has($section['more']) ? route($section['more']) : null;
@endphp
@if (count($cards) >= 3)
    <section class="elo-section elo-band-best bloom-best" aria-label="{{ $title }}">
        <div class="elo-home-wrap">
            <x-sf::elora.heading :title="$title" :subtitle="$section['subtitle_text'] ?? null" :more="$more" />
        </div>
        {{-- Phones draw the same fan at the Figma phone size (m 1:24434: centre card, one beside it on each side, the outer pair cropped). --}}
        <div class="bloom-best-fan" data-reveal="fade-up">
            <div class="swiper mo-spotlight elo-spotlight" data-spotlight='{"layout":"center","loop":false,"initial":{{ count($left) }},"seats":{{ $seats }},"mobileMax":767,"mobile":{"seats":[[0,1],[0.53,0.8148],[1.26,0.6728]]},"depth":0,"fade":0}' aria-roledescription="carousel" aria-label="{{ $title }}">
                <div class="swiper-wrapper">
                    @foreach ($fan as $card)
                        <div class="swiper-slide !h-auto">
                            <x-sf::elora.v1.card :card="$card" size="grid" :delivery="$delivery" :badges="false" />
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>
@elseif ($cards !== [])
    <x-sf::elora.section.rail :cards="$cards" :section="$section + ['heading' => 'start', 'band' => 'best']" />
@endif
