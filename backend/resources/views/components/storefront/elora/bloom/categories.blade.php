{{--
    Elora Bloom categories (Figma 1:26666, phone m 1:24288): "Categories" + "see all", then white
    tiles with the accent name and a cut-out photo — single tall tiles and stacked pairs (columns
    1, 1, 2, 1, 2, 1, repeating). Tiles: the store's categories (sub-categories too) with their own image or
    a product photo of the category (HomeService::eloraBase). Swipeable rail (touch + mouse drag).
--}}
@props(['tiles' => []])
@if ($tiles !== [])
    @php
        $all = Route::has('storefront.categories.index') ? route('storefront.categories.index') : null;
        $groups = [];
        $rest = $tiles;
        while ($rest !== []) {
            /* Column pattern of the frame: 1, 1, 2, 1, 2, 1 tiles. */
            $groups[] = array_splice($rest, 0, in_array(count($groups) % 6, [2, 4], true) ? 2 : 1);
        }
    @endphp
    <section class="elo-cats elo-cats-tiles bloom-cats mt-12 max-lg:mt-6" aria-labelledby="bloom-cats-title">
        <div class="elo-home-wrap"><x-sf::elora.heading id="bloom-cats-title" :title="__st('elora.home.categories')" :more="$all" class="mb-6 max-lg:mb-4" /></div>
        <div class="elo-home-wrap">
            <div class="swiper !overflow-visible" data-rail='{"spaceBetween":16,"breakpoints":{"1024":{"spaceBetween":32}}}'>
                <div class="swiper-wrapper">
                    @foreach ($groups as $group)
                        <div @class(['swiper-slide !h-auto', '!w-[91px] lg:!w-[167px]' => count($group) === 1, '!w-[132px] lg:!w-[261px]' => count($group) === 2]) data-reveal="fade-up">
                            <div @class(['grid h-[115px] gap-3 lg:h-[227px] lg:gap-6', 'grid-rows-[58fr_44fr]' => count($group) === 2])>
                                @foreach ($group as $tile)
                                    <a href="{{ route('storefront.category', $tile['category']->slug) }}" @class(['elo-cat-tile group', 'elo-cat-tile-wide' => count($group) === 2])>
                                        <span class="elo-cat-tile-name" dir="auto">{{ $tile['category']->name }}</span>
                                        @if ($tile['image'])
                                            <img src="{{ $tile['image'] }}" alt="" width="140" height="152" loading="lazy" decoding="async" class="elo-cat-tile-img">
                                        @else
                                            <x-sf::category-image :category="$tile['category']" :size="140" class="elo-cat-tile-img" />
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>
@endif
