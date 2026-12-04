{{--
    Souqify cart rails (Figma 1:75288 band, 1:75190 "Complete the Collection", 1:75242
    "Recommended For You", 1:75257 "Hot Deals", 1:75273 "Explore Products"; m 1:76392). Data:
    HomeService::cartRails() (products already in the cart are skipped). Re-rendered by
    `storefront.cart.fragment` when the products in the cart change. The orange band shows only
    while the cart body says the free-shipping threshold is not reached (data-free-open, css).
    Every rail: touch swipe + mouse drag (core/motion via [data-rail]).
--}}
@props(['rails' => []])
@use('App\Modules\Storefront\Services\Catalog\HomeService')
@php
    $favoriteUrl = Route::has('storefront.favorites.toggle') ? route('storefront.favorites.toggle') : null;
    $band = $rails['similar'] ?? [];
    $collection = $rails['viewed'] ?? [];
    $off = (int) collect($band)->max('discount');
    $delivery = $band !== [] ? app(HomeService::class)->deliveryBy() : null;
    $rows = [
        ['id' => 'recommended', 'cards' => $rails['recommended'] ?? [], 'title' => __st('souqify_pages.product.recommended'), 'more' => route('storefront.new-in'), 'minor' => false],
        ['id' => 'hot', 'cards' => $rails['hot'] ?? [], 'title' => __st('souqify_pages.cart.hot_deals'), 'more' => route('storefront.offers'), 'minor' => true],
        ['id' => 'explore', 'cards' => $rails['explore'] ?? [], 'title' => __st('souqify_pages.product.explore'), 'more' => route('storefront.best-sellers'), 'minor' => true],
    ];
@endphp
@if ($band !== [])
    <section class="sqk-band" aria-labelledby="sqk-band-title">
        <div class="sq-wrap">
            <h2 id="sqk-band-title" data-reveal="fade-up">{!! __st('souqify_pages.cart.band_title', ['highlight' => '<span>'.e(__st('souqify_pages.cart.band_highlight')).'</span>']) !!}</h2>
            @if ($off > 0)
                <p class="sqk-band-off" aria-hidden="true"><bdi dir="ltr">{{ $off }}%</bdi></p>
            @endif
            <div class="swiper sqk-band-rail" data-rail='{"spaceBetween":12,"breakpoints":{"1024":{"spaceBetween":24}}}' data-reveal="fade-up">
                <ul class="swiper-wrapper" role="list">
                    @foreach ($band as $index => $card)
                        <li class="swiper-slide sqk-band-slide">
                            @include('storefront::themes.souqify.partials.listing-card', ['card' => $card, 'tag' => null, 'rank' => $index + 1, 'delivery' => $delivery, 'eager' => false])
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </section>
@endif
@if ($collection !== [] || collect($rows)->pluck('cards')->flatten()->isNotEmpty())
    <div class="sq-wrap sqk-rails">
        @if ($collection !== [])
            <section aria-labelledby="sqk-collection-title">
                <div class="sqk-railhead" data-reveal="fade-up">
                    <h2 id="sqk-collection-title">{{ __st('souqify_pages.product.complete_collection') }}</h2>
                    <div class="flex items-center gap-2">
                        <button type="button" class="sq-rail-arrow" data-motion-prev aria-label="{{ __st('catalog.rail.previous') }}"><span class="sqp-ico sqp-ico-prev rtl:-scale-x-100" aria-hidden="true"></span></button>
                        <button type="button" class="sq-rail-arrow" data-motion-next aria-label="{{ __st('catalog.rail.next') }}"><span class="sqp-ico sqp-ico-next rtl:-scale-x-100" aria-hidden="true"></span></button>
                    </div>
                </div>
                <div class="swiper" data-rail='{"spaceBetween":12,"breakpoints":{"1024":{"spaceBetween":24}}}' data-reveal="fade-up">
                    <ul class="swiper-wrapper" role="list">
                        @foreach ($collection as $card)
                            <li class="swiper-slide sqk-colslide">
                                <article class="sqd-col mo-card" data-product="{{ $card->id }}">
                                    <a href="{{ $card->url }}" class="sqd-col-media mo-card-media relative">
                                        @if ($card->image)
                                            <img src="{{ $card->image }}" @if ($cardSrcset = \App\Shared\Media\ImageVariant::cardSrcset($card->image)) srcset="{{ $cardSrcset }}" sizes="auto, (min-width: 1024px) 400px, 100vw" @endif alt="{{ $card->name }}" width="327" height="327" loading="lazy" decoding="async">
                                        @else
                                            <span class="grid size-full place-items-center text-sf-muted"><x-ui::icon name="image" :size="40" /></span>
                                        @endif
                                        @if ($card->inStock)<x-sf::product-label :label="$card->label()" />@endif
                                    </a>
                                    @if ($favoriteUrl)
                                        <button type="button" class="sqd-col-heart sqd-heart" data-favorite data-favorite-url="{{ $favoriteUrl }}" data-product-id="{{ $card->id }}" aria-pressed="{{ $card->favorited ? 'true' : 'false' }}" aria-label="{{ __st('souqify.card.favorite', ['name' => $card->name]) }}"><span class="sqp-ico sqp-ico-heart" aria-hidden="true"></span></button>
                                    @endif
                                    <a href="{{ $card->url }}" dir="auto" class="sqd-col-name sf-card-link">{{ $card->name }}</a>
                                    <p class="sqd-col-price">{{ $card->price }}</p>
                                </article>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </section>
        @endif
        @foreach ($rows as $row)
            @if ($row['cards'] !== [])
                <section aria-labelledby="sqk-{{ $row['id'] }}-title">
                    <div class="sqk-railhead" data-reveal="fade-up">
                        <h2 id="sqk-{{ $row['id'] }}-title" @class(['sqk-minor' => $row['minor']])>{{ $row['title'] }}</h2>
                        <a href="{{ $row['more'] }}" @class(['sqd-viewall', 'max-lg:!hidden' => $row['minor']])><span class="lg:hidden">{{ __st('souqify_pages.product.view_all_short') }}</span><span class="max-lg:hidden">{{ __st('souqify_pages.product.view_all') }}</span><span class="sq-ico sq-ico-arrow rtl:-scale-x-100" aria-hidden="true"></span></a>
                    </div>
                    <x-sf::souqify.rail :cards="$row['cards']" slide="sqk-slide" :label="$row['title']" />
                </section>
            @endif
        @endforeach
    </div>
@endif
