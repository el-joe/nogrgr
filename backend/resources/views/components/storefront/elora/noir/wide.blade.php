{{--
    Elora Noir wide-card sections: "New In" (Figma 1:27108, gold band, one row, sold bar) and
    "Trending Now" (1:27281, two stacked rows per column). Heading + swipeable columns of
    noir wide cards (touch + mouse drag); phones use the 285 / 316-wide cards of the phone frame.
--}}
@props(['cards' => [], 'section' => [], 'delivery' => null])
@if ($cards !== [])
    @php
        $title = $section['title_text'] ?? __st($section['title']);
        $more = isset($section['more']) && Route::has($section['more']) ? route($section['more']) : null;
        $isNew = ($section['band'] ?? null) === 'new';
        $rows = max(1, (int) ($section['rows'] ?? 1));
        $columns = array_chunk($cards, $rows);
    @endphp
    <section @class(['noir-wide', 'noir-wide-new elo-band-new' => $isNew, 'noir-wide-trend' => ! $isNew]) aria-label="{{ $title }}">
        <div class="elo-home-wrap">
            <x-sf::elora.heading :title="$title" :more="$more" class="noir-heading" />
            @unless ($isNew)
                {{-- Phones (<768): the v2 two-row Trending column rail (Figma 359:10506); tablet/desktop keep the Noir rail below. --}}
                <x-sf::elora.wide-grid class="elo-rail-one md:hidden" :cards="$cards" :rows="$rows" :v2="true" :delivery="$delivery" />
            @endunless
            <div @class(['noir-wide-railwrap', 'max-md:hidden' => ! $isNew])>
                <div class="swiper noir-wide-rail !overflow-visible" data-rail='{"spaceBetween":16}'>
                    <div class="swiper-wrapper">
                        @foreach ($columns as $column)
                            <div class="swiper-slide noir-wide-col" data-reveal="slide-start">
                                @foreach ($column as $card)
                                    <x-sf::elora.noir.card :card="$card" :size="$isNew ? 'new' : 'trend'" :bar="$isNew" :delivery="$delivery" />
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </section>
@endif
