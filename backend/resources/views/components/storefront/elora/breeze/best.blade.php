{{--
    Elora Breeze "Best Seller" (Figma 1:28861, phone m 1:25702): accent band with the hard-light photo
    texture and a fade to the accent at the foot, centred white title, pager dots at the end, then
    swipeable groups of two vertical cards (the second one stepped down) — elora/breeze/card at 309.4
    wide (phone 163.5) — and the outlined "Explore all" pill. Touch swipe + mouse drag + trackpad.
--}}
@props(['cards' => [], 'section' => [], 'delivery' => null])
@if ($cards !== [])
    @php
        $title = $section['title_text'] ?? __st($section['title']);
        $more = isset($section['more']) && $section['more'] && Route::has($section['more']) ? route($section['more']) : null;
        $groups = array_chunk(array_values($cards), 2);
    @endphp
    <section class="brz-best" aria-label="{{ $title }}">
        <div class="brz-wrap">
            <h2 class="brz-best-title" data-reveal="fade-up">{{ $title }}</h2>
            <div class="brz-best-dots" aria-hidden="true"><span class="is-active"></span><span></span><span></span></div>
            <div class="swiper brz-best-rail !overflow-visible" data-rail='{"spaceBetween":9.9,"breakpoints":{"1024":{"spaceBetween":32}}}' aria-label="{{ $title }}">
                <div class="swiper-wrapper">
                    @foreach ($groups as $group)
                        <div class="swiper-slide brz-best-group" data-reveal="fade-up">
                            @foreach ($group as $card)
                                <x-sf::elora.breeze.card :card="$card" size="best" :delivery="$delivery" />
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
            @if ($more)
                <a href="{{ $more }}" class="brz-pill brz-pill-light mo-press">{{ __st('elora.home.explore_all') }}</a>
            @endif
        </div>
    </section>
@endif
