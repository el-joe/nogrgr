{{--
    Elora Noir "Shop by Category" (Figma 1:27433, phone m 1:24640): white band, centred title,
    photo mosaic — desktop 5 columns alternating one tall tile / two stacked; phone 3 columns
    (tall, stacked, stacked) in a swipe row — each photo under a navy fade with the white name
    at the foot, then the outlined "Explore all" pill. Tiles: the store's categories with
    their image or a product photo (HomeService::eloraBase); hidden when none has a photo.
--}}
@props(['tiles' => []])
@php
    $items = array_values(array_filter($tiles, static fn (array $tile): bool => $tile['image'] !== null));
    $layouts = ['desk' => static fn (int $n): int => $n % 2 === 1 ? 2 : 1, 'phone' => static fn (int $n): int => $n % 3 === 0 ? 1 : 2];
    $all = Route::has('storefront.categories.index') ? route('storefront.categories.index') : null;
@endphp
@if ($items !== [])
    <section class="noir-shop" aria-labelledby="noir-shop-title">
        <div class="noir-shop-inner">
            <h2 id="noir-shop-title" class="noir-shop-title" data-reveal="fade-up">{{ __st('elora.home.shop_by_category') }}</h2>
            @foreach ($layouts as $name => $size)
                @php
                    $columns = [];
                    $rest = $items;
                    while ($rest !== []) {
                        $columns[] = array_splice($rest, 0, $size(count($columns)));
                    }
                @endphp
                <div @class(['swiper noir-shop-rail', 'max-lg:hidden' => $name === 'desk', 'lg:hidden' => $name === 'phone'])
                    data-rail='{"spaceBetween":{{ $name === 'desk' ? 16 : 12 }}}'>
                    <div class="swiper-wrapper" @if ($name === 'desk') data-reveal-stagger @endif>
                        @foreach ($columns as $column)
                            <div class="swiper-slide noir-shop-col" data-reveal="fade-up">
                                @foreach ($column as $tile)
                                    <a href="{{ route('storefront.category', $tile['category']->slug) }}" class="noir-shop-tile group">
                                        <img src="{{ $tile['image'] }}" alt="" width="253" height="311" loading="lazy" decoding="async" class="noir-shop-img">
                                        <span class="noir-shop-name" dir="auto">{{ $tile['category']->name }}</span>
                                    </a>
                                @endforeach
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
            @if ($all)
                <a href="{{ $all }}" class="noir-shop-more mo-press" data-reveal="fade-up"><span>{{ __st('elora.home.explore_all') }}</span></a>
            @endif
        </div>
    </section>
@endif
