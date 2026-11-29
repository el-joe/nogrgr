{{--
    Elora Noir "Recommended For You" (Figma 1:27200, phone m 1:24837): desktop = rows of 210-wide
    cards, each row its own swipe / drag rail with a right-edge fade and a round next button
    (cards bleed past the container); phone = two-column grid, 15 / 12 px gaps.
--}}
@props(['rows' => [], 'delivery' => null])
@php($cards = array_slice(array_merge(...($rows ?: [[]])), 0, 18))
@if ($rows !== [] && $cards !== [])
    <section class="noir-rec" aria-labelledby="noir-rec-title">
        <div class="elo-home-wrap">
            <x-sf::elora.heading id="noir-rec-title" :title="__st('elora.home.recommended')" :more="Route::has('storefront.new-in') ? route('storefront.new-in') : null" class="noir-heading" />
            <div class="noir-rec-rows max-lg:hidden">
                @foreach (array_slice($rows, 0, 7) as $row)
                    <div class="noir-rec-row" data-reveal="fade-up">
                        <div class="swiper !overflow-visible" data-rail='{"spaceBetween":24}'>
                            <div class="swiper-wrapper">
                                @foreach ($row as $card)
                                    <div class="swiper-slide noir-rec-slide"><x-sf::elora.product-card :card="$card" :badges="false" :delivery="$delivery" class="h-full" /></div>
                                @endforeach
                            </div>
                        </div>
                        <button type="button" class="noir-rec-next" data-motion-next aria-label="{{ __st('catalog.rail.next') }}"><x-ui::icon name="chevron-right" :size="20" class="rtl:-scale-x-100" /></button>
                    </div>
                @endforeach
            </div>
            <div class="noir-rec-grid lg:hidden" data-reveal-stagger>
                @foreach ($cards as $card)
                    <x-sf::elora.product-card :card="$card" :badges="false" :delivery="$delivery" class="h-full" data-reveal="fade-up" />
                @endforeach
            </div>
        </div>
    </section>
@endif
