{{--
    Elora Coral (theme elora-4) home — Figma "Elora Variants" Theme #3: desktop 1:27464, phone
    m 1:24870. Section list and order from EloraVariants v4 / the store's page builder; the
    Coral pixel layer (.coral-home, css/storefront/elora-coral.css) and the elora/coral/*
    sections (wide cards = elora/noir/card). Every section hides itself when it has no data;
    Coral draws no badge shelves (not in Figma): Best Seller is followed by Recommended For You.
--}}
@php
    use App\Modules\Storefront\Support\EloraVariants;

    $store = \App\Modules\Storefront\Support\StorefrontTheme::storeName();
    $variant = 4;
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
<x-sf::layout :seo="$seo" nav="home" page="home" class="elo-home coral-home bg-[var(--elo-page)]">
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
                    <x-sf::elora.section.hero :banners="$section['banners'] ?? $hero" style="full" />
                    @break
                @case('features')
                    <x-sf::elora.coral.features />
                    @break
                @case('tabs')
                    <x-sf::elora.section.tabs :rails="$rails" />
                    @break
                @case('categories')
                    <x-sf::elora.coral.categories :tiles="$tiles" :categories="$categories ?? []" />
                    @break
                @case('flash')
                    <x-sf::elora.coral.flash :sale="$flash" :deals="$deals" :delivery="$delivery" />
                    @break
                @case('rail')
                    <x-sf::elora.coral.new :cards="$section['cards'] ?? $rails[$section['data']]" :section="$section" :delivery="$delivery" />
                    @break
                @case('wide')
                    <x-sf::elora.coral.wide :cards="$section['cards'] ?? $rails[$section['data']]" :section="$section" :delivery="$delivery" />
                    @break
                @case('spotlight')
                    <x-sf::elora.coral.best :cards="$section['cards'] ?? $rails[$section['data']]" :section="$section" :delivery="$delivery" />
                    @break
                @case('category-band')
                    <x-sf::elora.section.category-band :categories="$categories" />
                    @break
                @case('shop-categories')
                    <x-sf::elora.coral.shop-categories :tiles="$tiles" />
                    @break
                @case('badges')
                    {{-- Coral draws no badge shelves (not in Figma 1:27464): Best Seller is followed by Recommended For You. --}}
                    @break
                @case('promo-rail')
                    <x-sf::elora.section.promo-rail :cards="$rails['offers'] !== [] ? $rails['offers'] : $rails['topRated']" :more="route($rails['offers'] !== [] ? 'storefront.offers' : 'storefront.top-rated')" />
                    @break
                @case('recommended')
                    <x-sf::elora.bloom.recommended :cards="$recommendedPage ?? []" :next="$recommendedNext ?? null" :delivery="$delivery" :badges="false" />
                    @break
            @endswitch
        @endforeach
    @endif
</x-sf::layout>
