{{--
    Elora Coral "Shop by Category" (Figma 1:27968, phone m 1:25254): white band with an accent
    edge at the start, the title rotated to read bottom-to-top, then a photo mosaic — one tall
    tile and columns of two stacked tiles, each photo under a dark fade with the white name at
    the foot — and the outlined "Explore all" pill. Tiles: the store's categories with their
    image or a product photo (HomeService::eloraBase). Swipeable on phones (touch / drag).
--}}
@props(['tiles' => []])
@php
    $items = array_values(array_filter($tiles, static fn (array $tile): bool => $tile['image'] !== null));
    $columns = [];
    $rest = $items;
    while ($rest !== []) {
        $columns[] = array_splice($rest, 0, count($columns) === 0 ? 1 : 2);
    }
    $all = Route::has('storefront.categories.index') ? route('storefront.categories.index') : null;
@endphp
@if ($items !== [])
    <section class="coral-shop" aria-labelledby="coral-shop-title">
        <div class="coral-shop-main">
            <h2 id="coral-shop-title" class="coral-shop-title" data-reveal="fade">{{ __st('elora.home.shop_by_category') }}</h2>
            <div class="swiper coral-shop-rail" data-rail='{"spaceBetween":12,"breakpoints":{"1024":{"spaceBetween":19}}}'>
                <div class="swiper-wrapper" data-reveal-stagger>
                    @foreach ($columns as $column)
                        <div class="swiper-slide coral-shop-col" data-reveal="fade-up">
                            @foreach ($column as $tile)
                                <a href="{{ route('storefront.category', $tile['category']->slug) }}" class="coral-shop-tile group">
                                    <img src="{{ $tile['image'] }}" alt="" width="405" height="376" loading="lazy" decoding="async" class="coral-shop-img">
                                    <span class="coral-shop-name" dir="auto">{{ $tile['category']->name }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
        @if ($all)
            <a href="{{ $all }}" class="coral-shop-more mo-press" data-reveal="fade-up"><span>{{ __st('elora.home.explore_all') }}</span></a>
        @endif
    </section>
@endif
