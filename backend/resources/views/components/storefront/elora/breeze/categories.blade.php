{{--
    Elora Breeze categories (Figma 1:28159, phone m 1:25526): "Categories" + "see all", then one
    swipeable row of white pills — the accent slanted block with the category name at the start and
    the category photo at the end. Items: the store's categories with their image or a product photo
    (HomeService::eloraBase), else the plain categories. Swiper rail: touch swipe on phones and
    tablets, mouse drag + trackpad + arrow keys on desktop, RTL aware.
--}}
@props(['tiles' => [], 'categories' => []])
@php
    $items = $tiles !== [] ? $tiles : array_map(static fn ($category): array => ['category' => $category, 'image' => null], $categories);
    $all = Route::has('storefront.categories.index') ? route('storefront.categories.index') : null;
@endphp
@if ($items !== [])
    <section class="brz-cats" aria-labelledby="brz-cats-title">
        <div class="brz-wrap">
            <div class="brz-heading" data-reveal="fade-up">
                <h2 id="brz-cats-title" class="brz-heading-title">{{ __st('elora.home.categories') }}</h2>
                @if ($all)<a href="{{ $all }}" class="brz-heading-link">{{ __st('elora.home.see_all') }}</a>@endif
            </div>
            <div class="swiper brz-cats-rail !overflow-visible" data-rail='{"spaceBetween":8,"breakpoints":{"768":{"spaceBetween":12},"1024":{"spaceBetween":14}}}'>
                <div class="swiper-wrapper" data-reveal-stagger>
                    @foreach ($items as $item)
                        <div class="swiper-slide brz-cat-slide" data-reveal="fade-up">
                            <a href="{{ route('storefront.category', $item['category']->slug) }}" class="brz-cat group">
                                <span class="brz-cat-name" dir="auto">{{ $item['category']->name }}</span>
                                <span class="brz-cat-art">
                                    @if ($item['image'])
                                        <img src="{{ $item['image'] }}" alt="" width="67" height="67" loading="lazy" decoding="async" class="brz-cat-img">
                                    @else
                                        <x-sf::category-image :category="$item['category']" :size="67" class="brz-cat-img" />
                                    @endif
                                </span>
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>
@endif
