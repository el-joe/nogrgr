{{--
    Elora Breeze "New In" (Figma 1:28307, phone m 1:25625): multicolour mesh band, heading + "see all",
    v2 (274:10448 / 274:10672 / 274:10896): swipeable pages of two columns of cards - 3 wide cards per column
    (190 / 170 high) on desktop and tablet, 2 vertical cards per column on phones. Shared Elora wide card. Touch swipe + mouse drag + trackpad.
--}}
@props(['cards' => [], 'section' => [], 'delivery' => null])
@if ($cards !== [])
    @php
        $title = $section['title_text'] ?? __st($section['title']);
        $more = isset($section['more']) && $section['more'] && Route::has($section['more']) ? route($section['more']) : null;
        $pages = array_chunk(array_values($cards), 6);
        $phonePages = array_chunk(array_values($cards), 4);
    @endphp
    <section class="brz-new" aria-label="{{ $title }}">
        <div class="brz-wrap">
            <div class="brz-heading" data-reveal="fade-up">
                <h2 class="brz-heading-title">{{ $title }}</h2>
                @if ($more)<a href="{{ $more }}" class="brz-heading-link brz-heading-link-ink">{{ __st('elora.home.see_all') }}</a>@endif
            </div>
            {{-- Desktop / tablet pages: 6 cards = 2 columns of 3. --}}
            <div class="swiper brz-new-rail brz-new-rail-wide" data-rail='{"spaceBetween":24,"slidesPerView":1,"freeMode":false}' aria-label="{{ $title }}">
                <div class="swiper-wrapper">
                    @foreach ($pages as $page)
                        <div class="swiper-slide brz-new-page" data-reveal="fade-up">
                            @foreach ($page as $card)
                                <x-sf::elora.noir.card :card="$card" size="brz-new" :delivery="$delivery" />
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
            {{-- Phone pages: 4 cards = 2 columns of 2 vertical cards. --}}
            <div class="swiper brz-new-rail brz-new-rail-narrow" data-rail='{"spaceBetween":10,"slidesPerView":1,"freeMode":false}' aria-label="{{ $title }}">
                <div class="swiper-wrapper">
                    @foreach ($phonePages as $page)
                        <div class="swiper-slide brz-new-page">
                            @foreach ($page as $card)
                                <x-sf::elora.noir.card :card="$card" size="brz-new" :delivery="$delivery" />
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>
@endif
