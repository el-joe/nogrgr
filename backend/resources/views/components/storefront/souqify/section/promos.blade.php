{{--
    Souqify promo pair (v1 1:73196: two 670×309 rounded banners — eyebrow, title, white CTA).
    Uses the 'home.promo' banners ($promoBanners; the hero side tiles have their own
    placement, home.side); phone: one whole banner per view, swipeable.
--}}
@props(['banners' => []])
@if ($banners !== [])
    <section class="sq-section" aria-label="{{ __st('souqify.home.promotions') }}">
        <div class="sq-hwrap">
            <div class="swiper" data-rail='{"spaceBetween":16,"breakpoints":{"768":{"spaceBetween":36}}}'>
                <div class="swiper-wrapper">
                    @foreach (array_slice($banners, 0, 4) as $banner)
                        <div class="swiper-slide !h-auto !w-full md:!w-[calc(50%-18px)]" data-reveal="fade-up">
                            <x-sf::souqify.banner :banner="$banner" size="promo" />
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>
@endif
