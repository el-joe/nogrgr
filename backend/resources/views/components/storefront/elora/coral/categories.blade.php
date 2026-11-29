{{--
    Elora Coral categories (Figma 1:27510, phone m 1:24923): "Categories" + "see all", then one
    swipeable row of outlined boxes — the category photo over its name in the accent colour. The
    box under the pointer / focus fills with the accent (the filled "Gaming" box of the frame).
    Items: the store's categories with their image or a product photo (HomeService::eloraBase),
    else the plain categories. Touch swipe + mouse drag + trackpad (Swiper rail), RTL aware.
--}}
@props(['tiles' => [], 'categories' => []])
@php
    $items = $tiles !== [] ? $tiles : array_map(static fn ($category): array => ['category' => $category, 'image' => null], $categories);
    $all = Route::has('storefront.categories.index') ? route('storefront.categories.index') : null;
@endphp
@if ($items !== [])
    <section class="coral-cats" aria-labelledby="coral-cats-title">
        <div class="elo-home-wrap">
            <x-sf::elora.heading id="coral-cats-title" :title="__st('elora.home.categories')" :more="$all" class="coral-heading" />
            <div class="swiper coral-cats-rail !overflow-visible" data-rail='{"spaceBetween":12,"breakpoints":{"1024":{"spaceBetween":22}}}'>
                <div class="swiper-wrapper" data-reveal-stagger>
                    @foreach ($items as $item)
                        <div class="swiper-slide coral-cat" data-reveal="fade-up">
                            <a href="{{ route('storefront.category', $item['category']->slug) }}" class="coral-cat-link group">
                                <span class="coral-cat-art">
                                    @if ($item['image'])
                                        <img src="{{ $item['image'] }}" alt="" width="73" height="73" loading="lazy" decoding="async" class="coral-cat-img">
                                    @else
                                        <x-sf::category-image :category="$item['category']" :size="73" class="coral-cat-img" />
                                    @endif
                                </span>
                                <span class="coral-cat-name" dir="auto">{{ $item['category']->name }}</span>
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>
@endif
