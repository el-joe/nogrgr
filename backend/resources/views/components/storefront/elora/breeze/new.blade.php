{{--
    Elora Breeze "New In" (Figma 1:28307, phone m 1:25625): multicolour mesh band, heading + "see all",
    a swipeable rail of columns of three wide cards (photo panel with "N% Sold" tag, heart and cart at
    the start; text at the end) — the shared Elora wide card (elora/noir/card) at the Breeze size.
    Columns 493 wide on desktop, the container width on phones. Touch swipe + mouse drag + trackpad.
--}}
@props(['cards' => [], 'section' => [], 'delivery' => null])
@if ($cards !== [])
    @php
        $title = $section['title_text'] ?? __st($section['title']);
        $more = isset($section['more']) && $section['more'] && Route::has($section['more']) ? route($section['more']) : null;
        $columns = array_chunk(array_values($cards), 3);
    @endphp
    <section class="brz-new" aria-label="{{ $title }}">
        <div class="brz-wrap">
            <div class="brz-heading" data-reveal="fade-up">
                <h2 class="brz-heading-title">{{ $title }}</h2>
                @if ($more)<a href="{{ $more }}" class="brz-heading-link brz-heading-link-ink">{{ __st('elora.home.see_all') }}</a>@endif
            </div>
            <div class="swiper brz-new-rail !overflow-visible" data-rail='{"spaceBetween":17.24,"breakpoints":{"0":{"spaceBetween":12}, "1024":{"spaceBetween":17.24}}}' aria-label="{{ $title }}">
                <div class="swiper-wrapper">
                    @foreach ($columns as $column)
                        <div class="swiper-slide brz-new-col" data-reveal="fade-up">
                            @foreach ($column as $card)
                                <x-sf::elora.noir.card :card="$card" size="brz-new" :delivery="$delivery" />
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>
@endif
