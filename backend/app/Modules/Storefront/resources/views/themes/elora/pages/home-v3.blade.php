{{--
    Elora Noir (theme elora-3) home — Figma "Elora Variants" Theme #2: desktop 1:26978, phone
    m 1:24477. Section list and order from EloraVariants v3 / the store's page builder; the
    Noir pixel layer (.noir-home, css/storefront/elora-noir.css) and the elora/noir/* sections.
    Every section hides itself when it has no data; Noir draws no badge shelves (not in Figma).
--}}
@php
    use App\Modules\Storefront\Support\EloraVariants;

    $store = \App\Modules\Storefront\Support\StorefrontTheme::storeName();
    $variant = 3;
    $delivery = $deliveryBy ?? null;
    $tiles = $tiles ?? [];
    /* Category tiles (1:26666) and the mosaic (1:26945) list sub-categories too, like Essence. */
    $rails = [
        'trending' => $trending ?? [],
        'best' => $best->cards,
        'newRail' => $newRail ?? [],
        'topRated' => $topRated ?? [],
        'offers' => $offers ?? [],
        'deals' => $deals,
        'recommended' => $recommended[0] ?? [],
    ];
    $empty = $hero === [] && $deals === [] && $best->isEmpty() && ($newRail ?? []) === [] && ($categories ?? []) === [] && $tiles === [];
@endphp
<x-sf::layout :seo="$seo" nav="home" page="home" class="elo-home noir-home bg-[var(--elo-page)]">
    <h1 class="sr-only">{{ $store }}</h1>

    @if ($empty)
        <section class="mx-auto grid max-w-[1440px] justify-items-center gap-4 px-4 py-24 text-center">
            <x-ui::icon name="store" :size="48" class="text-sf-muted" />
            <h2 class="text-xl font-medium">{{ __st('catalog.home.empty_title') }}</h2>
            <p class="max-w-md text-sm text-sf-muted">{{ __st('catalog.home.empty_body') }}</p>
        </section>
    @else
        {{-- "Recommended For You" (infinite scroll) always closes the page, right above the footer. --}}
        @foreach (collect($homeSections ?? array_values(array_filter(EloraVariants::sections($variant), static fn (array $section): bool => $section['enabled'] ?? true)))->sortBy(static fn (array $section): bool => $section['type'] === 'recommended')->values() as $section)
            @switch($section['type'])
                @case('hero')
                    <x-sf::elora.section.hero :banners="$section['banners'] ?? $hero" style="full" accent />
                    @break
                @case('features')
                    <x-sf::elora.noir.features />
                    @break
                @case('tabs')
                    <x-sf::elora.section.tabs :rails="$rails" />
                    @break
                @case('categories')
                    <x-sf::elora.noir.categories :tiles="$tiles" :categories="$categories ?? []" />
                    @break
                @case('flash')
                    <x-sf::elora.noir.flash :sale="$flash" :deals="$deals" :delivery="$delivery" />
                    @break
                @case('rail')
                    <x-sf::elora.section.rail :cards="$section['cards'] ?? $rails[$section['data']]" :section="$section" />
                    @break
                @case('wide')
                    <x-sf::elora.noir.wide :cards="$section['cards'] ?? $rails[$section['data']]" :section="$section" :delivery="$delivery" />
                    @break
                @case('spotlight')
                    <x-sf::elora.noir.best :cards="$section['cards'] ?? $rails[$section['data']]" :section="$section" :delivery="$delivery" />
                    @break
                @case('category-band')
                    <x-sf::elora.section.category-band :categories="$categories" />
                    @break
                @case('shop-categories')
                    <x-sf::elora.noir.shop-categories :tiles="$tiles" />
                    @break
                @case('badges')
                    {{-- Noir draws no badge shelves (not in Figma 1:26978): Best Seller is followed by Recommended For You. --}}
                    @break
                @case('promo-rail')
                    <x-sf::elora.section.promo-rail :cards="$rails['offers'] !== [] ? $rails['offers'] : $rails['topRated']" :more="route($rails['offers'] !== [] ? 'storefront.offers' : 'storefront.top-rated')" />
                    @break
                @case('recommended')
                    <x-sf::elora.noir.recommended :cards="$recommendedPage ?? []" :next="$recommendedNext ?? null" :delivery="$delivery" />
                    @break
            @endswitch
        @endforeach
    @endif
</x-sf::layout>
