{{--
    Souqify "Shop by Category" (white band, centred title, "Explore all" outline pill).
      mosaic    v2: one large tile + two stacked tiles per group, accent name tab at the bottom
      slanted   v3 (Tech 1:82703 / m 1:78902): photo tiles 200 / 203 / 258 wide with the Figma accent
                triangle (rounded foot) and the Figma mark, white name at the bottom
      arch      v4: accent arch tiles, photo, white name at the bottom
      dots      v5 (Kids 1:83807 / m 1:79617): photo over the Figma accent shape (local SVG), name under
      outline   v6 (Style 1:84235 / m 1:79977): photo over the Figma accent arch (local SVG), accent
                name; the title is outlined in the accent (transparent fill)
    Swipeable rail (touch + mouse drag, keys, RTL); hidden without categories.
--}}
@props(['categories' => [], 'style' => 'mosaic'])
@if ($categories !== [])
    @php $all = Route::has('storefront.categories.index') ? route('storefront.categories.index') : null; @endphp
    <section @class(['sq-shop', 'sq-shop-'.$style]) aria-labelledby="sq-shop-title">
        <div class="sq-hwrap">
            @if (in_array($style, ['slanted', 'arch', 'dots'], true) && $all)
                {{-- Tech / Home / Kids phones (m 1:78899 / 1:79214 / 1:79618): title at the start, "Explore all" (Kids: "see all") link at the end. --}}
                <div class="sq-shop-head" data-reveal="fade-up">
                    <h2 id="sq-shop-title" class="sq-shop-title">{{ __st('souqify.home.shop_by_category') }}</h2>
                    <a href="{{ $all }}" class="sq-see-all lg:hidden">{{ $style === 'dots' ? __st('souqify.home.see_all') : __st('souqify.home.explore_all') }}</a>
                </div>
            @else
                <h2 id="sq-shop-title" class="sq-shop-title" data-reveal="fade-up">{{ __st('souqify.home.shop_by_category') }}</h2>
            @endif
            <div class="swiper !overflow-visible" data-rail='{"spaceBetween":{{ $style === 'mosaic' ? 12 : ($style === 'outline' ? 5 : 16) }}@if ($style === 'outline'),"breakpoints":{"1024":{"spaceBetween":36.88}}@endif}'>
                <div class="swiper-wrapper">
                    @if ($style === 'mosaic')
                        @php
                            $groups = [];
                            $rest = $categories;
                            while ($rest !== []) {
                                $groups[] = array_splice($rest, 0, count($groups) % 2 === 0 ? 1 : 2);
                            }
                        @endphp
                        @foreach ($groups as $group)
                            <div class="swiper-slide !h-auto !w-[170px] lg:!w-[322px]" data-reveal="fade-up">
                                <div @class(['grid h-[236px] gap-3 lg:h-[328px]', 'grid-rows-2' => count($group) === 2])>
                                    @foreach ($group as $category)
                                        <a href="{{ route('storefront.category', $category->slug) }}" class="sq-tile group">
                                            <x-sf::category-image :category="$category" :size="322" class="sq-fill transition duration-700 group-hover:scale-105" />
                                            <span class="sq-tile-name">{{ $category->name }}</span>
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    @else
                        @foreach ($categories as $category)
                            <div class="swiper-slide !h-auto sq-shop-slide" data-reveal="fade-up">
                                <a href="{{ route('storefront.category', $category->slug) }}" class="sq-shop-item group">
                                    <span class="sq-shop-art">
                                        <span class="sq-shop-shape" aria-hidden="true">@if ($style === 'slanted')<span class="sq-shop-mark"></span>@endif</span>
                                        <span class="sq-shop-img"><x-sf::category-image :category="$category" :size="200" class="sq-fill transition duration-700 group-hover:scale-105" /></span>
                                    </span>
                                    <span class="sq-shop-name">{{ $category->name }}</span>
                                </a>
                            </div>
                        @endforeach
                    @endif
                </div>
            </div>
            @if ($all)
                <div @class(['mt-6 flex justify-center', 'max-lg:hidden' => in_array($style, ['slanted', 'arch', 'dots'], true)])><a href="{{ $all }}" class="sq-outline-btn mo-press">{{ __st('souqify.home.explore_all') }}</a></div>
            @endif
        </div>
    </section>
@endif
