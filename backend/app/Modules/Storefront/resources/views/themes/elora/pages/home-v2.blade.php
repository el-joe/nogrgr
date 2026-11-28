{{--
    Elora Bloom (theme elora-2) home — Figma "Elora Variants" Theme #1: desktop 1:26559, phone
    m 1:24137. Section list and order from EloraVariants v2 / the store's page builder; the
    Bloom pixel layer (.bloom-home, css/storefront/elora-bloom.css) sits on the shared Elora
    sections, and the flash sale is the Bloom card fan (elora/bloom/flash). Every section hides
    itself when it has no data.
--}}
@php
    use App\Modules\Storefront\Support\EloraVariants;

    $store = \App\Modules\Storefront\Support\StorefrontTheme::storeName();
    $variant = 2;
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
<x-sf::layout :seo="$seo" nav="home" page="home" class="elo-home bloom-home bg-[var(--elo-page)]">
    <h1 class="sr-only">{{ $store }}</h1>

    @if ($empty)
        <section class="mx-auto grid max-w-[1440px] justify-items-center gap-4 px-4 py-24 text-center">
            <x-ui::icon name="store" :size="48" class="text-sf-muted" />
            <h2 class="text-xl font-medium">{{ __st('catalog.home.empty_title') }}</h2>
            <p class="max-w-md text-sm text-sf-muted">{{ __st('catalog.home.empty_body') }}</p>
        </section>
    @else
        @foreach ($homeSections ?? array_values(array_filter(EloraVariants::sections($variant), static fn (array $section): bool => $section['enabled'] ?? true)) as $section)
            @switch($section['type'])
                @case('hero')
                    <x-sf::elora.section.hero :banners="$section['banners'] ?? $hero" style="full" />
                    @break
                @case('features')
                    <x-sf::elora.section.features :style="$section['style']" :store="$store" />
                    @break
                @case('tabs')
                    <x-sf::elora.section.tabs :rails="$rails" />
                    @break
                @case('categories')
                    @if ($tiles !== [])
                        <x-sf::elora.bloom.categories :tiles="$tiles" />
                    @else
                        <x-sf::elora.section.categories :categories="$categories ?? []" style="tiles" />
                    @endif
                    @break
                @case('flash')
                    <x-sf::elora.bloom.flash :sale="$flash" :deals="$deals" />
                    @break
                @case('rail')
                    <x-sf::elora.section.rail :cards="$section['cards'] ?? $rails[$section['data']]" :section="$section" />
                    @break
                @case('wide')
                    <x-sf::elora.section.wide :cards="$section['cards'] ?? $rails[$section['data']]" :section="$section" />
                    @break
                @case('spotlight')
                    <x-sf::elora.section.spotlight :cards="$section['cards'] ?? $rails[$section['data']]" :section="$section" />
                    @break
                @case('category-band')
                    <x-sf::elora.section.category-band :categories="$categories" />
                    @break
                @case('shop-categories')
                    <x-sf::elora.bloom.shop-categories :tiles="$tiles" />
                    @break
                @case('badges')
                    @foreach ($badges as $shelf)
                        <x-sf::elora.section.rail :cards="$shelf['cards']" :section="['title_text' => $shelf['name'], 'heading' => 'start', 'icon' => 'tag', 'more' => null, 'badges' => false]" />
                    @endforeach
                    @break
                @case('promo-rail')
                    <x-sf::elora.section.promo-rail :cards="$rails['offers'] !== [] ? $rails['offers'] : $rails['topRated']" />
                    @break
                @case('recommended')
                    <x-sf::elora.bloom.recommended :rows="$recommended" />
                    @break
            @endswitch
        @endforeach
    @endif
</x-sf::layout>
