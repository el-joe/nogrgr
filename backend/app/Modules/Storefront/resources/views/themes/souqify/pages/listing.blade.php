{{--
    Souqify product listing — one template, six entry points (Figma 1:75532 / m 1:76311,
    offers m 1:77354, variant notes 137:114609): categories, search results, best selling
    (period pills), new in, top rated and offers. Same filters, pills, actions and states as
    the Elora listing. Desktop: white filter sidebar (applies on change), title + count,
    "Sort by:" pills, 3-up grid and numbered pagination. Phones: back + search + favourites +
    share, swipeable pills, filter sheet, 2-up grid that loads the next page on scroll and
    the "items in cart" bar. Every filter is a query parameter.
    Data as the Ecommet listing (RendersListings) plus $deliveryBy.
    Styles: css/storefront/souqify-pages.css; JS: storefront/souqify/pages/listing.js.
--}}
@use('App\Modules\Storefront\Enums\ListingKind')
@use('App\Modules\Storefront\Enums\ListingSort')
@use('App\Modules\Storefront\Enums\SalesPeriod')
@php
    /** @var \App\Modules\Storefront\DTOs\Catalog\ListingQuery $query */
    /** @var \App\Modules\Storefront\DTOs\Catalog\ListingResult $result */
    $isCategory = $kind === ListingKind::Category;
    $sortOptions = $kind->sorts();
    $filtersActive = $query->activeFilters();
    $subcategories ??= [];
    $popular ??= [];
    $category ??= null;
    $parentCategory ??= null;
    $sortUrl = static fn (ListingSort $sort): string => request()->fullUrlWithQuery(['sort' => $sort === $kind->defaultSort() ? null : $sort->value, 'page' => null, 'fragment' => null]);
    $toggle = static fn (string $name, int $value, bool $on): string => request()->fullUrlWithQuery([$name => $on ? null : $value, 'page' => null, 'fragment' => null]);
    /* Quick filters (as Elora): toggles of this listing; the page that already is that list links back to all products. */
    $quick = [
        ['key' => 'flash', 'param' => 'flash', 'value' => 1, 'on' => $query->flashOnly, 'is' => false],
        ['key' => 'top_rated', 'param' => 'rating', 'value' => 4, 'on' => $query->minRating !== null && $query->minRating >= 4, 'is' => $kind === ListingKind::TopRated],
        ['key' => 'fast', 'param' => 'in_stock', 'value' => 1, 'on' => $query->inStockOnly, 'is' => false],
        ['key' => 'coupon', 'param' => 'sale', 'value' => 1, 'on' => $query->onSale, 'is' => $kind === ListingKind::Offers],
        ['key' => 'new_in', 'param' => 'added', 'value' => 30, 'on' => $query->addedWithinDays !== null, 'is' => $kind === ListingKind::NewIn],
    ];
    $clearUrl = url()->current().($query->term ? '?q='.urlencode($query->term) : '');

    /* Back goes one level up the category tree, ending at /category. */
    $upUrl = $category === null ? null : ($parentCategory !== null ? route('storefront.category', ['slug' => $parentCategory->slug]) : route('storefront.category.all'));
    $upName = $category === null ? null : ($parentCategory !== null ? (string) $parentCategory->name : __st('souqify_pages.listing.all_categories'));
    $back = $upUrl ?? ($isCategory || url()->previous() === url()->current() ? route('storefront.home') : url()->previous());
    /* Category rail: the page's sub-categories, else the store's top-level ones. */
    $circles = $isCategory ? $subcategories : array_map(static fn (array $node) => $node['category'], app(\App\Modules\Storefront\Services\Catalog\CategoryCatalog::class)->tree());

    /* Applied filters as removable chips: [label, query without that value]. */
    $params = \Illuminate\Support\Arr::except(request()->query(), ['page', 'fragment']);
    $without = static function (array $names, array $values = []) use ($params): string {
        $rest = \Illuminate\Support\Arr::except($params, $names);

        foreach ($values as $path => $drop) {
            $kept = array_values(array_diff(array_map('strval', (array) \Illuminate\Support\Arr::get($rest, $path, [])), $drop));
            $kept === [] ? \Illuminate\Support\Arr::forget($rest, $path) : \Illuminate\Support\Arr::set($rest, $path, $kept);
        }

        return url()->current().($rest === [] ? '' : '?'.http_build_query($rest));
    };
    $chips = [];

    foreach ($result->facets['categories'] as $option) {
        if (in_array($option['id'], $query->categoryIds, true)) {
            $chips[] = [$option['name'], $without([], ['cat' => [(string) $option['id']]])];
        }
    }

    foreach ($result->facets['options'] as $attribute) {
        $selected = $query->options[$attribute['id']] ?? [];

        foreach (($attribute['swatches'] ?? null) ?: [] as $swatch) {
            if (array_intersect($swatch['values'], $selected) !== []) {
                $chips[] = [$swatch['label'], $without([], ['opt.'.$attribute['id'] => $swatch['values']])];
                $selected = array_diff($selected, $swatch['values']);
            }
        }

        foreach ($selected as $value) {
            $chips[] = [$value, $without([], ['opt.'.$attribute['id'] => [$value]])];
        }
    }

    if ($query->priceMin !== null || $query->priceMax !== null) {
        $context = app(\App\Modules\Storefront\Services\StorefrontContext::class);
        $from = $query->priceMin !== null ? $context->formatMoney($query->priceMin) : '';
        $to = $query->priceMax !== null ? $context->formatMoney($query->priceMax) : '';
        $label = match (true) {
            $from === '' => __st('catalog.filters.price_under', ['amount' => $to]),
            $to === '' => __st('catalog.filters.price_over', ['amount' => $from]),
            default => $from.' – '.$to,
        };
        $chips[] = [$label, $without(['price', 'min', 'max'])];
    }

    foreach ([
        [$query->minRating !== null && $kind !== ListingKind::TopRated, 'rating', __st('souqify_pages.listing.chip_rating', ['stars' => $query->minRating])],
        [$query->inStockOnly, 'in_stock', __st('catalog.filters.in_stock')],
        [$query->outOfStockOnly, 'out_of_stock', __st('catalog.card.out_of_stock')],
        [$query->onSale && isset($params['sale']), 'sale', __st('souqify_pages.listing.on_sale')],
        [$query->flashOnly, 'flash', __st('souqify_pages.listing.flash_sale')],
        [$query->featuredOnly, 'featured', __st('souqify_pages.listing.featured')],
        [$query->addedWithinDays !== null && isset($params['added']), 'added', __st($query->addedWithinDays === 7 ? 'catalog.filters.added_7' : 'catalog.filters.added_30')],
        [$query->minDiscount !== null && isset($params['discount']), 'discount', __st('catalog.filters.discount_min', ['percent' => $query->minDiscount])],
    ] as [$active, $param, $label]) {
        if ($active) {
            $chips[] = [$label, $without([$param])];
        }
    }

    $pages = $result->perPage > 0 ? (int) ceil($result->total / $result->perPage) : 1;
    $current = min(max(1, $query->page), max(1, $pages));
    $pageUrl = static fn (int $page): string => request()->fullUrlWithQuery(['page' => $page > 1 ? $page : null, 'fragment' => null]);
    $window = collect([1, $current - 1, $current, $current + 1, $current === 1 ? 3 : $current, $pages])->filter(static fn (int $n): bool => $n >= 1 && $n <= $pages)->unique()->sort()->values();
    $description = $isCategory ? trim(strip_tags((string) ($category->description ?? ''))) : '';
    $imageSearch = \App\Modules\Ai\Services\Tools\OpenAiTools::storefrontImageSearch();
    $rail = '{"spaceBetween":8,"freeMode":{"enabled":true,"sticky":false}}';
@endphp
<x-sf::layout :seo="$seo" :page="'listing-'.$kind->value" :nav="$isCategory ? 'categories' : null">
    {{-- Phone bar (m 1:76364): back, search with image search, favourites, share; language + bell (shell spec section 4). --}}
    <div class="sqp-mbar lg:hidden">
        <a href="{{ $back }}" class="sqp-round mo-press" data-sqp-back aria-label="{{ $upName !== null ? __st('souqify_pages.listing.back_to', ['name' => $upName]) : __st('shell.back') }}"><span class="sqp-ico sqp-ico-back ltr:rotate-180" aria-hidden="true"></span></a>
        <form method="GET" action="{{ route('storefront.search') }}" role="search" class="sqp-search">
            <span class="sqp-ico sqp-ico-search" aria-hidden="true"></span>
            <label for="sqp-m-search" class="sr-only">{{ __st('shell.search_submit') }}</label>
            <input id="sqp-m-search" type="search" name="q" value="{{ $query->term }}" placeholder="{{ __st('shell.search') }}" enterkeyhint="search" autocomplete="off" required>
            @if ($imageSearch)
                <button type="button" class="sqp-camera" data-image-search-open aria-label="{{ __st('search.image.open') }}"><span class="sqp-ico sqp-ico-camera" aria-hidden="true"></span></button>
            @endif
        </form>
        @if (Route::has('storefront.favorites'))
            <a href="{{ route('storefront.favorites') }}" class="sqp-round mo-press" aria-label="{{ __st('souqify_pages.listing.favorites') }}"><span class="sqp-ico sqp-ico-heart" aria-hidden="true"></span></a>
        @endif
        <button type="button" class="sqp-round mo-press" data-sq-share data-share-title="{{ $title }}" data-share-done="{{ __st('souqify_pages.product.link_copied') }}" aria-label="{{ __st('souqify_pages.product.share') }}"><span class="sqp-ico sqp-ico-share" aria-hidden="true"></span></button>
        {{-- Client item 13: language + notifications (the page and the bottom menu have neither). --}}
        <x-sf::top-actions />
    </div>

    <div class="sqp" data-cart-scope>
        {{-- Desktop filter sidebar (1:75534) --}}
        <aside class="sqp-side" aria-label="{{ __st('catalog.filters.title') }}">
            @include('storefront::themes.souqify.partials.filters', ['mode' => 'sidebar'])
        </aside>

        <div class="sqp-main">
            {{-- Not drawn in the design; kept for readers and search engines. --}}
            <nav aria-label="{{ __st('shell.breadcrumb') }}" class="sr-only">
                <ol>
                    @foreach ($crumbs as $crumb)
                        <li>@if (! $loop->last)<a href="{{ $crumb['url'] }}" tabindex="-1">{{ $crumb['name'] }}</a>@else<span aria-current="page">{{ $crumb['name'] }}</span>@endif</li>
                    @endforeach
                </ol>
            </nav>

            <header class="sqp-title" data-reveal="fade-up">
                <h1>{{ $title }}</h1>
                @if ($description !== '')
                    <p class="sqp-desc">{{ \Illuminate\Support\Str::limit($description, 160) }}</p>
                @endif
                @unless ($result->isEmpty())
                    <p class="sqp-total">{{ __st('souqify_pages.listing.items', ['count' => number_format($result->total)]) }}</p>
                @endunless
                <button type="button" class="sqp-filter-btn mo-press lg:hidden" data-sheet-open="sq-filters"><x-ui::icon name="filter" :size="14" />{{ __st('souqify_pages.listing.filter') }}@if ($filtersActive)<span class="sqp-badge">{{ $filtersActive }}</span>@endif</button>
            </header>

            {{-- Sort pills (1:75676, m 1:76312) --}}
            <div class="sqp-sort">
                <p class="sqp-sort-label">{{ __st('souqify_pages.listing.sort_by') }}</p>
                <div class="swiper min-w-0 flex-1" data-rail='{{ $rail }}'>
                    <ul class="swiper-wrapper" role="list" aria-label="{{ __st('catalog.sort.label') }}">
                        @foreach ($sortOptions as $sort)
                            <li class="swiper-slide !w-auto"><a href="{{ $sortUrl($sort) }}" class="sq-sort-pill mo-press" data-sqp-nav @if ($query->sort === $sort) aria-current="true" @endif>{{ $sort === ListingSort::Recommended ? __st('souqify_pages.listing.most_relevant') : __st('catalog.sort.'.$sort->value) }}</a></li>
                        @endforeach
                    </ul>
                </div>
            </div>

            {{-- Quick filters, then best-selling periods (same set as the Elora listing). --}}
            <div class="swiper sqp-rail" data-rail='{{ $rail }}'>
                <ul class="swiper-wrapper" role="list" aria-label="{{ __st('souqify_pages.listing.quick_label') }}">
                    @foreach ($quick as $pill)
                        <li class="swiper-slide !w-auto"><a href="{{ $pill['is'] ? route('storefront.category.all') : $toggle($pill['param'], $pill['value'], $pill['on']) }}" class="sq-sort-pill sq-sort-pill-ghost mo-press" data-sqp-nav @if ($pill['on'] || $pill['is']) aria-current="true" @endif>{{ __st('souqify_pages.listing.quick.'.$pill['key']) }}</a></li>
                    @endforeach
                </ul>
            </div>

            @if ($kind === ListingKind::BestSelling)
                <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __st('catalog.listing.best_selling.period') }}">
                    @foreach (SalesPeriod::cases() as $period)
                        <a href="{{ request()->fullUrlWithQuery(['period' => $period->value, 'page' => null, 'fragment' => null]) }}" class="sq-sort-pill sq-sort-pill-ghost mo-press" data-sqp-nav @if ($query->period === $period) aria-current="true" @endif>{{ __st('catalog.listing.best_selling.within', ['days' => $period->value]) }}</a>
                    @endforeach
                </div>
            @endif

            @if ($circles !== [] || $upUrl !== null)
                <nav class="flex min-w-0 items-center gap-2" aria-label="{{ __st('shell.nav.categories') }}">
                    @if ($upUrl !== null)
                        <a href="{{ $upUrl }}" class="sq-sort-pill sqp-up mo-press" rel="up" data-sqp-back aria-label="{{ __st('souqify_pages.listing.back_to', ['name' => $upName]) }}"><span class="sqp-ico sqp-ico-back ltr:rotate-180" aria-hidden="true"></span><span class="max-w-[160px] truncate">{{ $upName }}</span></a>
                    @endif
                    @if ($circles !== [])
                        <div class="swiper min-w-0 flex-1" data-rail='{{ $rail }}'>
                            <ul class="swiper-wrapper" role="list">
                                @foreach ($circles as $sub)
                                    <li class="swiper-slide !w-auto"><a href="{{ route('storefront.category', ['slug' => $sub->slug]) }}" class="sq-sort-pill sq-sort-pill-ghost mo-press" @if ($isCategory && $sub->id === $category?->id) aria-current="page" @endif>{{ $sub->name }}</a></li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </nav>
            @endif

            @if ($chips !== [])
                <ul class="sqp-chips" aria-label="{{ __st('souqify_pages.listing.applied') }}">
                    @foreach ($chips as [$label, $url])
                        <li><a href="{{ $url }}" class="sqp-chip mo-press" data-sqp-nav aria-label="{{ __st('souqify_pages.listing.remove_filter', ['name' => $label]) }}"><span dir="auto">{{ $label }}</span><x-ui::icon name="x" :size="12" /></a></li>
                    @endforeach
                    <li><a href="{{ $clearUrl }}" class="sqp-chips-clear" data-sqp-nav>{{ __st('souqify_pages.listing.clear_all') }}</a></li>
                </ul>
            @endif

            @if ($result->isEmpty())
                <section class="sq-empty sq-card" data-reveal="fade-up">
                    <span class="sq-empty-icon"><x-ui::icon :name="$kind === ListingKind::Search ? 'search' : 'box'" :size="40" /></span>
                    <h2>{{ $filtersActive ? __st('catalog.empty.filtered_title') : __st('catalog.empty.'.$kind->value.'_title', ['term' => $query->term ?? '']) }}</h2>
                    <p class="max-w-md">{{ $filtersActive ? __st('catalog.empty.filtered_body') : __st('catalog.empty.'.$kind->value.'_body') }}</p>
                    <div class="mt-2 flex flex-wrap justify-center gap-3">
                        @if ($filtersActive)
                            <a href="{{ $clearUrl }}" class="sq-btn sq-btn-primary mo-press">{{ __st('catalog.filters.reset') }}</a>
                        @elseif ($kind === ListingKind::BestSelling || $kind === ListingKind::TopRated)
                            <a href="{{ route('storefront.new-in') }}" class="sq-btn sq-btn-primary mo-press">{{ __st('catalog.empty.show_new') }}</a>
                        @else
                            <a href="{{ route('storefront.new-in') }}" class="sq-btn sq-btn-primary mo-press">{{ __st('catalog.empty.browse_all') }}</a>
                        @endif
                    </div>
                    @if ($kind === ListingKind::Offers && ! $filtersActive && Route::has('storefront.newsletter.store'))
                        <div class="mt-6 w-full max-w-3xl text-start">@include(\App\Modules\Storefront\Support\StorefrontView::resolve('partials.newsletter-signup'))</div>
                    @endif
                </section>
                @if ($popular !== [])
                    <section class="grid gap-4" aria-labelledby="sq-popular-title">
                        <h2 id="sq-popular-title" class="text-lg font-medium text-sq-ink lg:text-2xl" data-reveal="fade-up">{{ __st('search.popular') }}</h2>
                        <div class="sqp-grid" data-reveal-stagger>
                            @include('storefront::themes.souqify.partials.listing-grid', ['cards' => $popular, 'tag' => null, 'offset' => 0])
                        </div>
                    </section>
                @endif
            @else
                <div id="sq-listing-grid" class="sqp-grid" data-reveal-stagger>
                    @include('storefront::themes.souqify.partials.listing-grid', ['cards' => $result->cards, 'tag' => $cardTag ?? null, 'offset' => ($query->page - 1) * $result->perPage, 'eager' => $query->page === 1])
                </div>

                {{-- Phones: the next page loads as the end of the grid comes into view (catalog/auto-more.js); the link stays for keyboards and retries. --}}
                @if ($nextUrl)
                    <div class="sqp-more lg:hidden">
                        <a href="{{ $nextUrl }}" data-load-more data-auto data-target="#sq-listing-grid" data-loading-text="{{ __st('catalog.loading') }}" data-error-text="{{ __st('catalog.load_error') }}" rel="next"><span class="sqp-spinner" aria-hidden="true"></span><span data-load-more-label>{{ __st('catalog.see_more') }}</span></a>
                    </div>
                @endif

                @if ($pages > 1)
                    {{-- Desktop: numbered pagination (1:75700); real links, so crawlers and no-JS visitors page too. --}}
                    <nav class="sqp-pager" aria-label="{{ __st('souqify_pages.listing.pagination') }}" data-reveal="fade">
                        @if ($current > 1)
                            <a href="{{ $pageUrl($current - 1) }}" class="sq-page" rel="prev" data-sqp-nav aria-label="{{ __st('souqify_pages.listing.previous') }}"><span class="sqp-ico sqp-ico-prev rtl:-scale-x-100" aria-hidden="true"></span></a>
                        @else
                            <span class="sq-page opacity-40" aria-hidden="true"><span class="sqp-ico sqp-ico-prev rtl:-scale-x-100"></span></span>
                        @endif
                        @foreach ($window as $number)
                            @if (! $loop->first && $number - $window[$loop->index - 1] > 1)
                                <span class="px-2 text-[#737686]" aria-hidden="true">....</span>
                            @endif
                            <a href="{{ $pageUrl($number) }}" class="sq-page" data-sqp-nav @if ($number === $current) aria-current="page" @endif>{{ $number }}</a>
                        @endforeach
                        @if ($current < $pages)
                            <a href="{{ $pageUrl($current + 1) }}" class="sq-page" rel="next" data-sqp-nav aria-label="{{ __st('souqify_pages.listing.next') }}"><span class="sqp-ico sqp-ico-next rtl:-scale-x-100" aria-hidden="true"></span></a>
                        @else
                            <span class="sq-page opacity-40" aria-hidden="true"><span class="sqp-ico sqp-ico-next rtl:-scale-x-100"></span></span>
                        @endif
                    </nav>
                @endif
            @endif
        </div>

        {{-- Phone cart bar (m 1:76380): cart summary + the quantity the next "add to cart" uses. --}}
        @if (Route::has('storefront.cart'))
            <div class="sf-bar sqp-cartbar lg:hidden" data-sqp-cartbar data-template="{{ __st('souqify_pages.listing.cart_bar', ['count' => '__n__', 'total' => '__t__']) }}" hidden>
                <a href="{{ route('storefront.cart') }}" class="sqp-cartbar-go mo-press"><span class="sqp-ico sqp-ico-cart" aria-hidden="true"></span><span data-sqp-cart-label aria-live="polite"></span></a>
                <div class="sqp-qty" role="group" aria-label="{{ __st('product.qty') }}">
                    <button type="button" data-sqp-qty="-1" aria-label="{{ __st('souqify_pages.listing.qty_less') }}" disabled><span class="sqp-ico sqp-ico-minus" aria-hidden="true"></span></button>
                    <input type="text" value="1" readonly data-qty data-max="10" aria-label="{{ __st('product.qty') }}">
                    <button type="button" data-sqp-qty="1" aria-label="{{ __st('souqify_pages.listing.qty_more') }}"><span class="sqp-ico sqp-ico-plus" aria-hidden="true"></span></button>
                </div>
            </div>
        @endif
    </div>

    <x-sf::modal id="sq-filters" :title="__st('catalog.filters.title')" size="sm" data-sheet-mode="always" class="sq-sheet-tall flex flex-col bg-white">
        @include('storefront::themes.souqify.partials.filters', ['mode' => 'sheet'])
    </x-sf::modal></x-sf::layout>
