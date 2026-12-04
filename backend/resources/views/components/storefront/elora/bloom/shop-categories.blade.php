{{--
    Elora Bloom "Shop by Category" (Figma 1:26945, phone m 1:24341): white band, centred 32px
    title, photo mosaic in columns of 323 × 326 — tall tile, stacked pair, stacked pair, tall
    tile, repeating — each photo under a black → violet fade with the white name at the foot,
    then the outlined "Explore all" pill. Tiles: the store's categories (sub-categories too) with
    their image or a product photo of the category (HomeService::eloraBase). Swipeable rail
    (touch + mouse drag); hidden when no category has a photo.
--}}
@props(['tiles' => []])
@php
    $items = array_values(array_filter($tiles, static fn (array $tile): bool => $tile['image'] !== null));
    $columns = [];
    $rest = $items;
    while ($rest !== []) {
        /* Column pattern of the frame: 1, 2, 2, 1 tiles. */
        $columns[] = array_splice($rest, 0, in_array(count($columns) % 4, [1, 2], true) ? 2 : 1);
    }
    $all = Route::has('storefront.categories.index') ? route('storefront.categories.index') : null;
@endphp
@if ($items !== [])
    <section class="bloom-shop" aria-labelledby="bloom-shop-title">
        <div class="bloom-shop-inner">
            <h2 id="bloom-shop-title" class="bloom-shop-title" data-reveal="fade-up">{{ __st('elora.home.shop_by_category') }}</h2>
            <div class="swiper bloom-shop-rail" data-rail='{"spaceBetween":12,"breakpoints":{"0":{"enabled":false},"640":{"enabled":true}}}'>
                <div class="swiper-wrapper">
                    @foreach ($columns as $column)
                        <div class="swiper-slide bloom-shop-col" data-reveal="fade-up">
                            @foreach ($column as $tile)
                                <a href="{{ route('storefront.category', $tile['category']->slug) }}" class="bloom-shop-tile group">
                                    <img src="{{ $tile['image'] }}" alt="" width="323" height="326" loading="lazy" decoding="async" class="bloom-shop-img">
                                    <span class="bloom-shop-name" dir="auto">{{ $tile['category']->name }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
            @if ($all)
                <a href="{{ $all }}" class="bloom-shop-more mo-press" data-reveal="fade-up">{{ __st('elora.home.explore_all') }}</a>
            @endif
        </div>
    </section>
@endif
