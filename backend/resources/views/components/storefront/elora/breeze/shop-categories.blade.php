{{--
    Elora Breeze "Shop by Category" (Figma 1:28791 white band; phone m 1:25838 accent band with a white
    title): centred title, a swipeable row of portrait photo tiles (name, item count and a "Shop →" pill
    on a dark fade) and the outlined "Explore all" pill. Tiles: the store's categories with their image
    or a product photo (HomeService::eloraBase). Touch swipe + mouse drag + trackpad (Swiper rail).
--}}
@props(['tiles' => []])
@php
    $items = array_values(array_filter($tiles, static fn (array $tile): bool => $tile['image'] !== null));
    $all = Route::has('storefront.categories.index') ? route('storefront.categories.index') : null;
@endphp
@if ($items !== [])
    <section class="brz-shop" aria-labelledby="brz-shop-title">
        <div class="brz-wrap">
            <h2 id="brz-shop-title" class="brz-shop-title" data-reveal="fade">{{ __st('elora.home.shop_by_category') }}</h2>
            <div class="swiper brz-shop-rail !overflow-visible" data-rail='{"spaceBetween":8,"breakpoints":{"1024":{"spaceBetween":12.7}}}'>
                <div class="swiper-wrapper" data-reveal-stagger>
                    @foreach ($items as $tile)
                        <div class="swiper-slide brz-shop-slide" data-reveal="fade-up">
                            <a href="{{ route('storefront.category', $tile['category']->slug) }}" class="brz-shop-tile group">
                                <img src="{{ $tile['image'] }}" alt="" width="240" height="382" loading="lazy" decoding="async" class="brz-shop-img">
                                <span class="brz-shop-info">
                                    <span class="brz-shop-name" dir="auto">{{ $tile['category']->name }}</span>
                                    @if (isset($tile['count']))<span class="brz-shop-count">{{ __st('elora.home.items_count', ['count' => number_format($tile['count'])]) }}</span>@endif
                                    <span class="brz-shop-btn">{{ __st('elora.home.shop') }}<span class="brz-arrow rtl:-scale-x-100" aria-hidden="true">&rarr;</span></span>
                                </span>
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
            @if ($all)
                <a href="{{ $all }}" class="brz-pill brz-pill-shop mo-press" data-reveal="fade-up">{{ __st('elora.home.explore_all') }}</a>
            @endif
        </div>
    </section>
@endif
