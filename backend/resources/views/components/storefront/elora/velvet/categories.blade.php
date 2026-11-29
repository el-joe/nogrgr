{{--
    Elora Velvet categories (Figma 1:29041, phone m 1:26050): "Categories" + "see all", then one swipeable
    row of cut-out items — the accent block (rounded bottom-start / top-end corners) with the category photo
    breaking out above it, bold name under. Items: the store's categories with their image or a product photo
    (HomeService::eloraBase), else the plain categories. Swiper rail: touch swipe on phones and tablets, mouse
    drag + trackpad + arrow keys on desktop, RTL aware.
--}}
@props(['tiles' => [], 'categories' => []])
@php
    $items = $tiles !== [] ? $tiles : array_map(static fn ($category): array => ['category' => $category, 'image' => null], $categories);
    $all = Route::has('storefront.categories.index') ? route('storefront.categories.index') : null;
@endphp
@if ($items !== [])
    <section class="vlv-cats" aria-labelledby="vlv-cats-title">
        <div class="vlv-wrap">
            <div class="vlv-heading" data-reveal="fade-up">
                <h2 id="vlv-cats-title" class="vlv-heading-title">{{ __st('elora.home.categories') }}</h2>
                @if ($all)<a href="{{ $all }}" class="vlv-heading-link">{{ __st('elora.home.see_all') }}</a>@endif
            </div>
            <div class="swiper vlv-cats-rail !overflow-visible" data-rail='{"spaceBetween":22,"breakpoints":{"1024":{"spaceBetween":37}}}'>
                <div class="swiper-wrapper" data-reveal-stagger>
                    @foreach ($items as $item)
                        <div class="swiper-slide vlv-cat-slide" data-reveal="fade-up">
                            <a href="{{ route('storefront.category', $item['category']->slug) }}" class="vlv-cat group">
                                <span class="vlv-cat-art">
                                    @if ($item['image'])
                                        <img src="{{ $item['image'] }}" alt="" width="96" height="96" loading="lazy" decoding="async" class="vlv-cat-img">
                                    @else
                                        <x-sf::category-image :category="$item['category']" :size="96" class="vlv-cat-img" />
                                    @endif
                                </span>
                                <span class="vlv-cat-name" dir="auto">{{ $item['category']->name }}</span>
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>
@endif
