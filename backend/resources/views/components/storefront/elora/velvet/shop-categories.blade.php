{{--
    Elora Velvet "Shop by Category" (Figma 1:29593, phone m 1:26345): white band, centred title, a swipeable row
    of 201 x 128 photo tiles (accent slanted panel with "Explore", the bold name and a round arrow button) and
    the outlined "Explore all" pill. Phones: pages of a 2 x 2 grid of 174 x 128 tiles. Tiles: the store's
    categories with their image or a product photo (HomeService::eloraBase). Touch swipe + mouse drag + trackpad.
--}}
@props(['tiles' => []])
@php
    $items = array_values(array_filter($tiles, static fn (array $tile): bool => $tile['image'] !== null));
    $all = Route::has('storefront.categories.index') ? route('storefront.categories.index') : null;
    $palette = ['#d95f2b', '#2c7a6e', '#e8a838', '#2c1a0e'];
    $pages = array_chunk($items, 4, true);
@endphp
@if ($items !== [])
    <section class="vlv-shop" aria-labelledby="vlv-shop-title">
        <div class="vlv-wrap">
            <h2 id="vlv-shop-title" class="vlv-shop-title" data-reveal="fade">{{ __st('elora.home.shop_by_category') }}</h2>
            @foreach (['wide' => [$items], 'narrow' => $pages] as $mode => $slides)
                <div class="swiper vlv-shop-rail vlv-shop-rail-{{ $mode }}" data-rail='{"spaceBetween":{{ $mode === 'wide' ? 24 : 8 }}{{ $mode === 'narrow' ? ',"slidesPerView":1,"freeMode":false' : '' }}}' aria-label="{{ __st('elora.home.shop_by_category') }}">
                    <div class="swiper-wrapper" @if ($mode === 'wide') data-reveal-stagger @endif>
                        @foreach ($mode === 'wide' ? $items : $pages as $index => $slide)
                            @php($group = $mode === 'wide' ? [$index => $slide] : $slide)
                            <div @class(['swiper-slide', 'vlv-shop-slide' => $mode === 'wide', 'vlv-shop-page' => $mode === 'narrow'])>
                                @foreach ($group as $position => $tile)
                                    @php($color = $palette[$position % 4])
                                    <a href="{{ route('storefront.category', $tile['category']->slug) }}" class="vlv-shop-tile group" style="--tile: {{ $color }}">
                                        <img src="{{ $tile['image'] }}" alt="" width="201" height="128" loading="lazy" decoding="async" class="vlv-shop-img">
                                        <span class="vlv-shop-info">
                                            <span class="vlv-shop-explore">{{ __st('elora.home.explore') }}</span>
                                            <span class="vlv-shop-foot">
                                                <span class="vlv-shop-name" dir="auto">{{ $tile['category']->name }}</span>
                                                <span class="vlv-shop-go"><span class="vlv-ico vlv-ico-arrow rtl:-scale-x-100" aria-hidden="true"></span></span>
                                            </span>
                                        </span>
                                    </a>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
            @if ($all)
                <a href="{{ $all }}" class="vlv-pill vlv-pill-shop mo-press" data-reveal="fade-up">{{ __st('elora.home.explore_all') }}</a>
            @endif
        </div>
    </section>
@endif
