{{--
    Souqify offers hub (Figma desktop 283:23155, m 1:77354, empty 284:23764, motion 284:24041),
    one template for the six variants. Data: OffersPageData ($offers). Banner carousel (core
    hero: swipe / drag / keys, 5s autoplay with pause), then per sale: its banner and a card rail
    with the countdown strip and "view all" (the filtered offers listing).
    Styles: css/storefront/souqify-offers.css; motion: core/motion via data-* attributes.
--}}
@php
    /** @var \App\Modules\Storefront\DTOs\Catalog\OffersPageData $offers */
    $slides = count($offers->carousel);
    /* One frame for every slide (the store's median banner ratio, 1440x300 without sizes): banners stay whole, no height jumps. */
    $ratios = collect($offers->carousel)->filter(static fn (array $banner): bool => $banner['width'] > 0 && $banner['height'] > 0)->map(static fn (array $banner): float => $banner['width'] / $banner['height']);
    $frame = (int) round(($ratios->median() ?? 4.8) * 100);
    $carousel = [
        'effect' => 'slide',
        'delay' => 5000,
        'swiper' => [
            'loop' => false,
            'rewind' => true,
            'slidesPerView' => 'auto',
            'spaceBetween' => 12,
            'breakpoints' => ['1024' => ['slidesPerView' => 2, 'slidesPerGroup' => 2, 'spaceBetween' => 24]],
        ],
    ];
@endphp
<x-sf::layout :seo="$seo" page="offers" nav="offers" :mobile-title="$title">
    <div class="sqo" data-cart-scope>
        <div class="sq-hwrap sqo-wrap">
            <header class="sqo-head" data-reveal="fade-up">
                <nav aria-label="{{ __st('shell.breadcrumb') }}" class="sqo-crumbs">
                    <ol>
                        @foreach ($crumbs as $crumb)
                            <li>
                                @if (! $loop->last)
                                    <a href="{{ $crumb['url'] }}">{{ $crumb['name'] }}</a><span class="sqo-ico sqo-ico-crumb rtl:-scale-x-100" aria-hidden="true"></span>
                                @else
                                    <span aria-current="page">{{ $crumb['name'] }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </nav>
                <h1>{{ $title }}</h1>
            </header>

            @if ($offers->isEmpty())
                <section class="sqo-empty" data-reveal="fade-up">
                    <span class="sqo-empty-art" aria-hidden="true"></span>
                    <div class="sqo-empty-copy">
                        <h2>{{ __st('souqify_offers.empty_title') }}</h2>
                        <p>{{ __st('souqify_offers.empty_body') }}</p>
                    </div>
                    <a href="{{ route('storefront.category.all') }}" class="sqo-browse mo-press">{{ __st('souqify_offers.browse') }}<span class="sqo-ico sqo-ico-button rtl:-scale-x-100" aria-hidden="true"></span></a>
                </section>
            @else
                @if ($slides > 0)
                    <section class="sqo-carousel" aria-label="{{ __st('souqify_offers.banners') }}" data-reveal="fade-up">
                        <div class="swiper" data-hero='@json($carousel)'>
                            <div class="swiper-wrapper">
                                @foreach ($offers->carousel as $banner)
                                    <div class="swiper-slide">
                                        <svg class="sqo-frame" viewBox="0 0 {{ $frame }} 100" aria-hidden="true"></svg>
                                        @include('storefront::themes.souqify.partials.offers-banner', ['banner' => $banner, 'eager' => $loop->index < 2])
                                    </div>
                                @endforeach
                            </div>
                            @if ($slides > 1)
                                <div @class(['sqo-controls', 'sqo-controls-few' => $slides <= 2])>
                                    <button type="button" class="sqo-nav mo-press" data-motion-prev aria-label="{{ __st('souqify_offers.previous') }}"><span class="sqo-nav-ico sqo-nav-prev rtl:-scale-x-100" aria-hidden="true"></span></button>
                                    <div class="sqo-dots" data-motion-pagination></div>
                                    <button type="button" class="sqo-nav mo-press" data-motion-next aria-label="{{ __st('souqify_offers.next') }}"><span class="sqo-nav-ico sqo-nav-next rtl:-scale-x-100" aria-hidden="true"></span></button>
                                    <button type="button" class="sqo-pause" data-motion-pause aria-pressed="false" aria-label="{{ __st('souqify_offers.pause') }}"><span class="mo-icon-pause" aria-hidden="true"></span><span class="mo-icon-play" aria-hidden="true"></span></button>
                                </div>
                            @endif
                        </div>
                    </section>
                @endif

                @foreach ($offers->sections as $section)
                    @if ($section->banner)
                        <div @class(['sqo-promo', 'sqo-promo-feature' => $loop->first]) data-reveal="fade-up">
                            @include('storefront::themes.souqify.partials.offers-banner', ['banner' => $section->banner, 'eager' => false])
                        </div>
                    @endif
                    <section class="sqo-section" aria-labelledby="sqo-{{ $section->id }}">
                        <div class="sqo-section-head" data-reveal="fade-up">
                            <h2 id="sqo-{{ $section->id }}" dir="auto">{{ $section->title }}</h2>
                            <a href="{{ $section->url }}" class="sqo-all" aria-label="{{ __st('souqify_offers.view_all_products') }}: {{ $section->title }}">
                                <span class="max-lg:hidden">{{ __st('souqify_offers.view_all_products') }}</span><span class="lg:hidden">{{ __st('souqify_offers.view_all') }}</span>
                                <span class="sq-ico sq-ico-arrow rtl:-scale-x-100" aria-hidden="true"></span>
                            </a>
                        </div>
                        <x-sf::souqify.rail :cards="$section->cards" :offer="$section->strip" :label="$section->title" :space="16" />
                    </section>
                @endforeach
            @endif
        </div>
    </div>

    <x-sf::variant-picker theme="elora" />
</x-sf::layout>
