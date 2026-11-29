{{--
    Elora Noir categories (Figma 1:26992, phone m 1:24541): "Categories" + "see all", then a
    swipeable row of cut-out items — a bright blue blob with the category photo on it, bold name
    under. Items: the store's categories (sub-categories too) with their image or a product photo
    (HomeService::eloraBase tiles), else the plain categories. Touch + mouse drag, RTL aware.
--}}
@props(['tiles' => [], 'categories' => []])
@php
    $items = $tiles !== [] ? $tiles : array_map(static fn ($category): array => ['category' => $category, 'image' => null], $categories);
    $all = Route::has('storefront.categories.index') ? route('storefront.categories.index') : null;
@endphp
@if ($items !== [])
    <section class="noir-cats" aria-labelledby="noir-cats-title">
        <div class="elo-home-wrap">
            <x-sf::elora.heading id="noir-cats-title" :title="__st('elora.home.categories')" :more="$all" class="noir-heading" />
            <div class="swiper noir-cats-rail !overflow-visible" data-rail='{"spaceBetween":12,"breakpoints":{"1024":{"spaceBetween":27}}}'>
                <div class="swiper-wrapper" data-reveal-stagger>
                    @foreach ($items as $item)
                        <div class="swiper-slide noir-cat" data-reveal="fade-up">
                            <a href="{{ route('storefront.category', $item['category']->slug) }}" class="noir-cat-link group">
                                <span class="noir-cat-art">
                                    @if ($item['image'])
                                        <img src="{{ $item['image'] }}" alt="" width="117" height="117" loading="lazy" decoding="async" class="noir-cat-img{{ $item['image'] !== $item['category']->thumbnailUrl() ? ' noir-cat-img-photo' : '' }}">
                                    @else
                                        <x-sf::category-image :category="$item['category']" :size="117" class="noir-cat-img" />
                                    @endif
                                </span>
                                <span class="noir-cat-name" dir="auto">{{ $item['category']->name }}</span>
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>
@endif
