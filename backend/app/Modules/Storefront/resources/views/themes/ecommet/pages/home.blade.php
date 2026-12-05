{{--
    Ecommet home (Figma 1:1002 desktop, 1:2656 phone; phone alt "Star" 1:2710 = the
    5-Star Rated tab of the phone product tabs) with the old Ecommet home's sections and logic:
    hero brand fallback, interests + best-selling always shown (empty states), promotion banner;
    deals / flash band hide when empty;
    order / on-off from the store's page builder (VEN-032) or the theme's home sections (ADM-087).
--}}
<x-sf::layout :seo="$seo" nav="home" page="home">

    @php
        $store = \App\Modules\Storefront\Support\StorefrontTheme::storeName();
        /* Section order / visibility from the theme's home sections (ADM-087, decision #120);
           consecutive "why choose" + "deals" share one container as in the design. */
        /* Best-selling "See More": the best-sellers listing, or, while the store has no sales yet
           (HomeService fallback, old Ecommet behaviour), in-stock products in best-selling order. */
        $bestMore = ($bestFallback ?? false)
            ? route('storefront.new-in', ['page' => 2, 'per' => \App\Modules\Storefront\Services\Catalog\HomeService::ECOMMET_PAGE, 'ribbon' => 1, 'sort' => 'best_selling', 'in_stock' => 1])
            : route('storefront.best-sellers', ['page' => 2, 'per' => \App\Modules\Storefront\Services\Catalog\HomeService::ECOMMET_PAGE, 'ribbon' => 1]);
        $homeSections ??= \App\Modules\Storefront\Support\ThemeSectionLibrary::sections(\App\Modules\Storefront\Enums\ThemeFamily::Ecommet, 1);
        $groups = [];
        foreach ($homeSections as $section) {
            $key = $section['type'];
            $paired = in_array($key, ['why-choose', 'deals'], true);
            $last = array_key_last($groups);
            if ($paired && $last !== null && $groups[$last][0] === 'pair') {
                $groups[$last][1][] = $section;
            } else {
                $groups[] = [$paired ? 'pair' : $key, [$section]];
            }
        }
    @endphp
    <h1 class="sr-only">{{ $store }}</h1>
    {{-- "Explore your interests" (recommended, infinite scroll) always closes the page, right above the footer. --}}
    @php
        $groups = collect($groups)->sortBy(static fn (array $group): bool => $group[0] === 'interests')->values()->all();
    @endphp
    @foreach ($groups as [$group, $members])
        @php
            $section = $members[0];
        @endphp
        @switch($group)
            @case('category-strip')
                <x-sf::section.category-strip :tabs="$tabs" class="lg:hidden" />
                @break
            @case('hero')
                <x-sf::section.hero :banners="$section['banners'] ?? $hero" :fallback="$store" />
                @break
            @case('pair')
                <div class="eco-container mt-4 grid grid-cols-1 gap-6 pb-6 max-lg:px-0 lg:mt-6">
                    @foreach ($members as $member)
                        @if ($member['type'] === 'why-choose')
                            <x-sf::section.why-choose :store="$store" class="hidden lg:block" />
                        @else
                            <x-sf::section.deals :deals="$member['cards'] ?? $deals" :clearance="$clearance" class="max-lg:px-4" />
                        @endif
                    @endforeach
                </div>
                @break
            @case('interests')
                <x-sf::section.interests :tabs="$tabs" :result="$interests" :kicker="$flash?->title ?: __st('catalog.home.interests_kicker')" :next="$interests->hasMore() ? route('storefront.home.tab', ['tab' => 'recommended', 'page' => 2]) : null" class="eco-wide mt-0 pb-6 pt-6" />
                @break
            @case('flash-band')
                <x-sf::section.flash-band :sale="$flash" class="mt-0 lg:mx-auto lg:max-w-[1320px]" />
                @break
            @case('best-grid')
                <x-sf::section.product-grid :result="$best" id="sf-best-grid" :title="$section['title_text'] ?? __st('catalog.home.best_selling')" icon="award" ribbon :more-url="$bestMore" :empty="__st('catalog.home.best_empty')" class="eco-wide mb-0 mt-0 hidden py-6 lg:grid" />
                @break
            @case('promos')
                <x-sf::section.promo-banner :banners="$section['banners'] ?? $promo" class="mb-6 mt-0 pt-6" />
                @break
            @case('mobile-tabs')
                <x-sf::section.mobile-tabs class="mb-0 mt-0 py-6 lg:hidden" :tabs="[
                    ['key' => 'best', 'label' => __st('shell.nav.best_sellers'), 'icon' => 'award', 'result' => $best, 'more' => $bestMore, 'ribbon' => true, 'empty' => __st('catalog.home.best_empty')],
                    ['key' => 'rated', 'label' => __st('shell.nav.top_rated'), 'icon' => 'star', 'result' => $rated, 'more' => route('storefront.top-rated', ['page' => 2, 'per' => \App\Modules\Storefront\Services\Catalog\HomeService::ECOMMET_PAGE]), 'empty' => __st('catalog.home.rated_empty')],
                    ['key' => 'new', 'label' => __st('shell.nav.new_in'), 'icon' => 'sparkles', 'result' => $newest, 'more' => route('storefront.new-in', ['page' => 2, 'per' => \App\Modules\Storefront\Services\Catalog\HomeService::ECOMMET_PAGE]), 'tag' => 'new', 'empty' => __st('catalog.home.new_empty')],
                ]" />
                @break
        @endswitch
    @endforeach

    @if ($deals === [] && $clearance === [] && $interests->isEmpty() && $best->isEmpty() && $hero === [] && ($promo ?? []) === [])
        <section class="eco-container grid justify-items-center gap-4 py-24 text-center">
            <x-ui::icon name="store" :size="48" class="text-eco-semi" />
            <h2 class="text-xl font-medium">{{ __st('catalog.home.empty_title') }}</h2>
            <p class="max-w-md text-sm text-eco-gray">{{ __st('catalog.home.empty_body') }}</p>
        </section>
    @endif
</x-sf::layout>
