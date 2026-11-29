{{--
    Elora Velvet "New In" (Figma 1:29315, phone m 1:26090): accent band with concentric rings, heading + "see all",
    then a swipeable rail repeating one tall vertical card (270 x 408) and a column of two wide cards
    (611 x 193). Phones use the same pattern at the phone scale (126 x 190 / 285 x 90). Touch swipe + mouse drag
    + trackpad (Swiper rail), items fade up in sequence.
--}}
@props(['cards' => [], 'section' => [], 'delivery' => null])
@if ($cards !== [])
    @php
        $title = $section['title_text'] ?? __st($section['title']);
        $more = isset($section['more']) && $section['more'] && Route::has($section['more']) ? route($section['more']) : null;
        $groups = array_chunk(array_values($cards), 3);
    @endphp
    <section class="vlv-new" aria-label="{{ $title }}">
        <div class="vlv-wrap">
            <div class="vlv-heading" data-reveal="fade-up">
                <h2 class="vlv-heading-title">{{ $title }}</h2>
                @if ($more)<a href="{{ $more }}" class="vlv-heading-link vlv-heading-link-ink">{{ __st('elora.home.see_all') }}</a>@endif
            </div>
            <div class="swiper vlv-new-rail !overflow-visible" data-rail='{"spaceBetween":12}' aria-label="{{ $title }}">
                <div class="swiper-wrapper">
                    @foreach ($groups as $group)
                        <div class="swiper-slide vlv-new-tall" data-reveal="fade-up">
                            <x-sf::elora.breeze.card :card="$group[0]" size="vlv-new" :delivery="$delivery" :eager="$loop->first" />
                        </div>
                        @if (count($group) > 1)
                            <div class="swiper-slide vlv-new-pair" data-reveal="fade-up">
                                @foreach (array_slice($group, 1) as $card)
                                    <x-sf::elora.noir.card :card="$card" size="vlv-new" :delivery="$delivery" />
                                @endforeach
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        </div>
    </section>
@endif
