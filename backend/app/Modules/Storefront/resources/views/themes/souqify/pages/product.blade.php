{{--
    Souqify product details (Figma 1:74583 / m 1:77427): gallery with a vertical thumbnail
    column on desktop (horizontal strip on phones; swipe, mouse drag, pinch / double-tap zoom,
    counter), orange tag, 48px title, rating, big accent price + struck price + "Save" pill,
    flash line with countdown, stock row (in stock · only N left), summary with "See more",
    free-shipping box, variation chips, the 68px "Add to cart – price" button + quantity
    stepper (fixed bottom bar on phones), delivery estimate (→ popup 137:111894), Description /
    Specifications tabs with the yellow guarantee card, "User Reviews" summary + preview (→
    modal 135:112511 / write 135:112647), "Complete the Collection" rail with arrows and
    "Recommended For You" and "Explore Products". Behaviour as the Elora product page
    (zoom, photo-ratio gallery, heart, share, popups, stock alert). Phones: own back / search /
    favourite / share bar, no tab bar, fixed add-to-cart bar. Styles: souqify-pages.css (.sqd-*).
    Data as the Ecommet product page: $page (ProductPageData), $seo.
--}}
@php
    /** @var \App\Modules\Storefront\DTOs\Catalog\ProductPageData $page */
    $images = $page->images;
    // Gallery slides: images and videos in order (#114); the video drives the floating popup.
    $gallery = $page->media !== [] ? $page->media : array_map(fn ($url) => ['type' => 'image', 'url' => $url, 'poster' => null], $images);
    $pipVideo = $page->firstVideo();
    $reviews = $page->reviews;
    $reviewsUrl = Route::has('store-api.v1.products.reviews.index') ? route('store-api.v1.products.reviews.index', ['storeProduct' => $page->view->id()]) : null;
    $favoriteUrl = Route::has('storefront.favorites.toggle') ? route('storefront.favorites.toggle') : null;
    $maxQty = $page->stock !== null ? max(1, min(10, $page->stock)) : 10;
    $selected = collect($page->variants)->firstWhere('id', $page->selectedVariantId);
    $peak = $page->deliveryDays !== [] ? max(array_column($page->deliveryDays, 'percentage')) : 0;
    $island = [
        'id' => $page->view->id(),
        'variants' => $page->variants,
        'attributes' => array_map(fn ($attribute) => ['id' => $attribute['id'], 'name' => $attribute['name']], $page->attributes),
        'selected' => $page->selectedVariantId,
        'reviews_url' => $reviewsUrl,
        // "Add to cart – total": unit × qty (1..10) per variant (0 = no variants), formatted by the store's display-currency formatter.
        'line_totals' => (function () use ($page): array {
            $context = app(\App\Modules\Storefront\Services\StorefrontContext::class);
            $units = $page->variants !== [] ? array_column($page->variants, 'price_minor', 'id') : [0 => $page->priceMinor];

            return array_map(static fn (int $unit): array => array_map(static fn (int $qty): string => $context->formatMoney($unit * $qty), range(1, 10)), $units);
        })(),
        'texts' => [
            'out_of_stock' => __st('product.out_of_stock'),
            'add_to_cart' => __st('product.add_to_cart'),
            'unavailable' => __st('product.unavailable'),
        ],
    ];
    $grams = $page->freeShippingGrams;
    $weight = $grams === null ? null : ($grams >= 1000 ? __st('cart.weight_kg', ['value' => rtrim(rtrim(number_format($grams / 1000, 2), '0'), '.')]) : __st('cart.weight_g', ['value' => $grams]));
    // A threshold of 0 g is free shipping from the first gram, not "orders of 0 g".
    $freeText = $grams === 0 ? __st('shell.free_shipping.title') : __st('souqify_pages.product.free_shipping_over', ['weight' => $weight]);
    $moreUrl = $page->category ? route('storefront.category', ['slug' => $page->category->slug]) : route('storefront.best-sellers');
    $lowStock = $page->inStock && $page->stock !== null && $page->stock <= 10;
    $specs = array_values(array_filter(array_map(fn ($attribute) => ['name' => $attribute['name'], 'values' => implode(', ', array_column($attribute['options'], 'name'))], $page->attributes), fn ($row) => $row['values'] !== ''));
    if ($page->category) {
        array_unshift($specs, ['name' => __st('souqify_pages.product.category'), 'values' => $page->category->name]);
    }
    $hasDetails = $page->description || $page->summary;
    $badges = app(\App\Modules\Storefront\Services\Catalog\StorefrontShell::class)->paymentBadges();
    $returns = Route::has('storefront.pages.show') ? route('storefront.pages.show', ['slug' => \App\Modules\Storefront\Enums\SystemStorePage::Returns->value]) : null;
    $label = static fn (int $value): string => $value >= 1000 ? __st('cart.weight_kg', ['value' => rtrim(rtrim(number_format($value / 1000, 2), '0'), '.')]) : __st('cart.weight_g', ['value' => $value]);
    $itemWeight = $page->showWeight && $page->weightGrams > 0 ? $label((int) $page->weightGrams) : null;
    $imageSearch = \App\Modules\Ai\Services\Tools\OpenAiTools::storefrontImageSearch();
    $summaryText = $page->summary ?: \Illuminate\Support\Str::limit(\App\Modules\Catalog\Support\DescriptionHtml::plain($page->description), 400);
    $tiles = array_values(array_filter([
        $weight ? ['icon' => '🚚', 'title' => __st('souqify_pages.product.tile_shipping'), 'text' => $grams === 0 ? __st('souqify_pages.product.tile_all_orders') : __st('souqify_pages.product.tile_from', ['weight' => $weight])] : null,
        ['icon' => '🛡️', 'title' => __st('souqify_pages.product.order_guarantee'), 'text' => __st('souqify_pages.product.tile_guarantee')],
        ['icon' => '🔒', 'title' => __st('souqify_pages.product.tile_payment'), 'text' => __st('souqify_pages.product.tile_checkout')],
        ['icon' => '↩️', 'title' => __st('souqify_pages.product.easy_returns'), 'text' => __st('souqify_pages.product.tile_damaged')],
    ]));
    $rails = [
        ['id' => 'related', 'cards' => $page->related, 'title' => __st('souqify_pages.product.related'), 'more' => $moreUrl],
        ['id' => 'recommended', 'cards' => $page->recommended, 'title' => __st('souqify_pages.product.recommended'), 'more' => route('storefront.top-rated')],
        ['id' => 'explore', 'cards' => $page->explore, 'title' => __st('souqify_pages.product.explore'), 'more' => route('storefront.new-in')],
    ];
@endphp
<x-sf::layout :seo="$seo" page="product">
    <script type="application/json" id="sf-product">{!! json_encode($island, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>

    <div class="sqd" data-product-page data-product="{{ $page->view->id() }}">
        {{-- Phone action row under the theme top bar (316:26699): back · favourite + share. The search lives in the top bar. --}}
        <div class="sqd-mactions lg:hidden">
            <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('storefront.home') }}" class="sqp-round mo-press" aria-label="{{ __st('shell.back') }}"><span class="sqp-ico sqp-ico-back ltr:rotate-180" aria-hidden="true"></span></a>
            <div class="flex gap-2">
                @if ($favoriteUrl)
                    <button type="button" class="sqp-round sqd-heart mo-press" data-favorite data-favorite-url="{{ $favoriteUrl }}" data-product-id="{{ $page->view->id() }}" aria-pressed="{{ $page->favorited ? 'true' : 'false' }}" aria-label="{{ __st('product.favorite') }}"><span class="sqp-ico sqp-ico-heart" aria-hidden="true"></span></button>
                @endif
                <button type="button" class="sqp-round mo-press" data-share-open aria-haspopup="dialog" aria-controls="sf-share" aria-label="{{ __st('souqify_pages.product.share') }}"><span class="sqp-ico sqp-ico-share" aria-hidden="true"></span></button>
            </div>
        </div>

        <div class="sqd-wrap">
            <nav aria-label="{{ __st('shell.breadcrumb') }}" class="mb-4 hidden lg:block">
                <ol class="sq-crumbs">
                    <li class="inline-flex items-center gap-1.5"><a href="{{ route('storefront.home') }}">{{ __st('shell.home') }}</a><x-ui::icon name="chevron-right" :size="12" class="rtl:-scale-x-100" /></li>
                    @foreach ($page->breadcrumbs as $crumb)
                        <li class="inline-flex items-center gap-1.5"><a href="{{ route('storefront.category', ['slug' => $crumb->slug]) }}">{{ $crumb->name }}</a><x-ui::icon name="chevron-right" :size="12" class="rtl:-scale-x-100" /></li>
                    @endforeach
                    <li class="max-w-[240px] truncate" aria-current="page">{{ $page->name }}</li>
                </ol>
            </nav>

            <div class="sqd-grid">
                {{-- Gallery (1:74585): thumbnail column + main image; the box follows the photo ratio --}}
                <div @class(['sqd-gallery', 'sqd-gallery-single' => count($gallery) < 2]) data-gallery @if ($pipVideo) data-video-pip="{{ json_encode(['family' => 'souqify', 'src' => $pipVideo['url'], 'poster' => $pipVideo['poster'], 'close' => __st('product.close_video'), 'open' => __st('product.open_video')], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}" @endif data-reveal="fade">
                    <div class="sqd-stage">
                        <div class="swiper sqd-main" data-gallery-main='{"autoHeight":true}'>
                            <div class="swiper-wrapper">
                                @forelse ($gallery as $index => $item)
                                    <div @if ($item['type'] === 'video') data-gallery-video-slide @endif class="swiper-slide">
                                        @if ($item['type'] === 'video')
                                            <x-sf::gallery.video :item="$item" :index="$index" :name="$page->name" />
                                        @else
                                            <div class="swiper-zoom-container">
                                                <img src="{{ $item['url'] }}" alt="{{ $page->name }}{{ $index ? ' ('.($index + 1).')' : '' }}" width="572" height="572" @if ($index === 0) fetchpriority="high" loading="eager" data-fly-image @else loading="lazy" @endif decoding="async">
                                            </div>
                                        @endif
                                    </div>
                                @empty
                                    <div class="swiper-slide grid aspect-square place-items-center text-sq-line"><x-ui::icon name="image" :size="64" data-fly-image /></div>
                                @endforelse
                            </div>
                        </div>
                        {{-- Platform label of the product on the gallery (decision #175). --}}
                        <x-sf::product-label :label="$page->labels[0] ?? null" place="gallery" :class="$weight ? 'sf-plabel-raised' : ''" />
                        @if ($gallery !== [])
                            <button type="button" class="sqd-round sqd-zoom" data-gallery-zoom aria-label="{{ __st('souqify_pages.product.zoom') }}"><x-ui::icon name="search" :size="18" /></button>
                        @endif
                        @if (count($gallery) > 1)
                            <button type="button" class="sqd-round sqd-arrow sqd-arrow-prev" data-motion-prev aria-label="{{ __st('catalog.rail.previous') }}"><x-ui::icon name="chevron-left" :size="18" class="rtl:-scale-x-100" /></button>
                            <button type="button" class="sqd-round sqd-arrow sqd-arrow-next" data-motion-next aria-label="{{ __st('catalog.rail.next') }}"><x-ui::icon name="chevron-right" :size="18" class="rtl:-scale-x-100" /></button>
                            <span class="sqd-counter" data-gallery-counter aria-hidden="true">1/{{ count($gallery) }}</span>
                        @endif
                        @if ($weight)
                            <div class="sqd-promo" aria-hidden="true">
                                <span><x-ui::icon name="box" :size="18" />{{ __st('shell.free_shipping.title') }}</span>
                                <span><x-ui::icon name="check-circle" :size="18" />{{ __st('cart.trust.guarantee.credit') }}</span>
                            </div>
                        @endif
                    </div>
                    @if (count($gallery) > 1)
                        <div class="sqd-thumbcol">
                            <div class="swiper sqd-thumbs" data-gallery-thumbs='{"slidesPerView":6,"spaceBetween":8,"breakpoints":{"1024":{"direction":"vertical","slidesPerView":"auto","spaceBetween":24}}}'>
                                <div class="swiper-wrapper">
                                    @foreach ($gallery as $index => $item)
                                        <div class="swiper-slide @if ($index === 0) is-active @endif">
                                            <span class="sqd-thumb">
                                                @if ($item['type'] === 'video')
                                                    <x-sf::gallery.video-thumb :item="$item" :width="190" :height="192" :label="true" />
                                                @else
                                                    <img src="{{ $item['url'] }}" alt="" width="95" height="96" loading="lazy" decoding="async">
                                                @endif
                                            </span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @endif
                </div>

                {{-- Product info (1:74614) --}}
                <div class="sqd-info">
                    <div class="sqd-titlebox">
                        {{-- The product's own badge (decision #173); the computed tags only when it has none. --}}
                        @if ($page->badge && $page->badgeUrl())
                            <a href="{{ $page->badgeUrl() }}" class="sqd-tag" data-badge="{{ $page->badgeType }}" dir="auto">{{ $page->badge }}</a>
                        @elseif ($page->badge)
                            <span class="sqd-tag" data-badge="{{ $page->badgeType }}" dir="auto">{{ $page->badge }}</span>
                        @elseif ($page->bestSelling)
                            <a href="{{ route('storefront.best-sellers') }}" class="sqd-tag">{{ __st('catalog.card.best_selling_tag') }}</a>
                        @elseif ($page->flash)
                            <span class="sqd-tag">{{ __st('souqify_pages.product.flash_tag') }}</span>
                        @endif
                        <h1 data-title>{{ $page->name }}</h1>
                        <div class="sqd-ratingrow">
                            <button type="button" @if ($reviewsUrl && $reviews['count'] > 0) data-sheet-open="sf-reviews" @else disabled @endif>
                                <x-sf::stars :rating="$reviews['average']" :size="12" class="!text-sq-accent" />
                                <span>{{ __st('souqify_pages.product.reviews_count', ['count' => $reviews['count']]) }}</span>
                            </button>
                            @if ($page->soldCount > 0)
                                <span class="text-sf-muted">· {{ $page->soldCount >= 1000 ? __st('product.sold_k', ['count' => rtrim(rtrim(number_format($page->soldCount / 1000, 1), '0'), '.')]) : __st('product.sold', ['count' => $page->soldCount]) }}</span>
                            @endif
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <div class="sqd-pricerow" aria-live="polite">
                            <span class="sqd-price"><span class="sr-only">{{ __st('catalog.card.now') }}</span><span data-price>{{ $page->price }}</span></span>
                            <span class="sqd-compare" data-compare @if (! $page->compare) hidden @endif><span class="sr-only">{{ __st('catalog.card.was') }}</span><span data-compare-value>{{ $page->compare }}</span></span>
                            <span class="sqd-save" data-discount @if (! $page->discount) hidden @endif>{{ __st('product.discount_off', ['percent' => $page->discount ?? 0]) }}</span>
                        </div>
                        @if ($page->flash && ($page->flash['ends_at'] ?? '') !== '')
                            <p class="sqd-flash">
                                <span><span aria-hidden="true">⚡</span> {{ __st('souqify_pages.product.flash_line') }}</span>
                                <span class="sqd-clock" dir="ltr" data-countdown="{{ $page->flash['ends_at'] }}" data-countdown-label="{{ __st('catalog.card.ends_in') }}"><span data-unit="days">00</span>:<span data-unit="hours">00</span>:<span data-unit="minutes">00</span>:<span data-unit="seconds">00</span></span>
                            </p>
                        @endif
                    </div>

                    {{-- Variant pickers right under the price (client request) --}}
                    @foreach ($page->attributes as $attribute)
                        <fieldset class="sqd-attr" data-attribute="{{ $attribute['id'] }}">
                            <legend>{{ $attribute['name'] }}: <span data-attribute-value>{{ collect($attribute['options'])->firstWhere('id', $selected['options'][$attribute['id']] ?? null)['name'] ?? '' }}</span></legend>
                            <div class="sqd-chips" role="radiogroup" aria-label="{{ $attribute['name'] }}">
                                @foreach ($attribute['options'] as $option)
                                    @php($checked = ($selected['options'][$attribute['id']] ?? null) === $option['id'])
                                    @if ($attribute['swatch'])
                                        <button type="button" role="radio" class="sqd-swatch" data-swatch="{{ $option['swatch'] }}" data-option="{{ $option['id'] }}" aria-checked="{{ $checked ? 'true' : 'false' }}" aria-label="{{ $option['name'] }}" title="{{ $option['name'] }}"></button>
                                    @else
                                        <button type="button" role="radio" class="sqd-chip" data-option="{{ $option['id'] }}" aria-checked="{{ $checked ? 'true' : 'false' }}" title="{{ $option['name'] }}"><span>{{ $option['name'] }}</span></button>
                                    @endif
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach

                    <div class="sqd-stock">
                        @if ($page->inStock)
                            <span class="sqd-cell sqd-cell-in"><i aria-hidden="true"></i>{{ __st('souqify_pages.product.in_stock') }}</span>
                        @else
                            <span class="sqd-cell sqd-cell-out"><i aria-hidden="true"></i>{{ __st('product.out_of_stock') }}</span>
                        @endif
                        @if ($lowStock)
                            <span class="sqd-cell sqd-cell-low"><span><span aria-hidden="true">🔥</span> {{ __st('souqify_pages.product.only_left', ['count' => $page->stock]) }}</span></span>
                        @endif
                        @if ($itemWeight)
                            <span class="sqd-cell sqd-cell-weight"><span class="sqp-ico sqp-ico-weight" aria-hidden="true"></span><bdi>{{ $itemWeight }}</bdi></span>
                        @endif
                    </div>

                    @if ($page->delivery)
                        <button type="button" class="sqd-est" data-sheet-open="sq-delivery">
                            <x-ui::icon name="truck" :size="20" /><span>{{ __st('souqify_pages.product.estimated', ['range' => $page->delivery['label']]) }}</span><x-ui::icon name="chevron-right" :size="16" class="rtl:-scale-x-100" />
                        </button>
                    @endif

                    @if ($summaryText !== '')
                        <div class="grid gap-2">
                            <p class="sqd-summary" data-collapsed data-clamp id="sqd-summary">{{ $summaryText }}</p>
                            <button type="button" class="sqd-more" aria-expanded="false" aria-controls="sqd-summary" data-clamp-toggle data-less="{{ __st('product.details_less') }}">
                                <span data-clamp-label>{{ __st('souqify_pages.product.see_more') }}</span><span class="sqp-ico sqp-ico-chevron-down" aria-hidden="true"></span>
                            </button>
                        </div>
                    @endif

                    @if ($weight)
                        <button type="button" class="sqd-ship" data-sheet-open="sf-free-shipping-sq" @if ($grams > 0) data-sqd-ship="{{ $grams }}" data-item="{{ (int) $page->weightGrams }}" data-kg="{{ __st('cart.weight_kg', ['value' => ':value']) }}" data-g="{{ __st('cart.weight_g', ['value' => ':value']) }}" data-more="{{ __st('souqify_pages.product.free_more') }}" data-done="{{ __st('souqify_pages.product.free_unlocked') }}" @endif>
                            <span class="sqd-ship-head">
                                <span class="sqd-ship-title"><span class="sqd-ico sqd-ico-ship" aria-hidden="true"></span><span data-ship-title>{{ $grams > 0 ? __st('souqify_pages.product.free_more', ['remaining' => $weight]) : $freeText }}</span></span>
                                @if ($grams > 0)<span class="sqd-ship-count" data-ship-count><bdi>{{ $label(0) }} / {{ $weight }}</bdi></span>@endif
                            </span>
                            <span class="sqd-ship-bar" aria-hidden="true"><span data-width="{{ $grams > 0 ? 0 : 100 }}"></span></span>
                            <span class="sqd-ship-note">
                                @if ($grams > 0 && $itemWeight)
                                    {!! str_replace([':weight', ':threshold'], ['<b>'.e($itemWeight).'</b>', '<b>'.e($weight).'</b>'], e(__st('souqify_pages.product.free_item'))) !!}
                                @else
                                    {{ __st('souqify_pages.product.free_shipping_note') }}
                                @endif
                            </span>
                        </button>
                    @endif

                    {{-- Highlight tiles (1:74674): the store's commitments; open the privacy popup --}}
                    <ul class="sqd-tiles" role="list" data-reveal-stagger>
                        @foreach ($tiles as $tile)
                            <li data-reveal="fade-up">
                                <button type="button" class="mo-press" data-sheet-open="sq-privacy">
                                    <span aria-hidden="true">{{ $tile['icon'] }}</span>
                                    <strong>{{ $tile['title'] }}</strong>
                                    <small>{{ $tile['text'] }}</small>
                                </button>
                            </li>
                        @endforeach
                    </ul>

                    {{-- Add to cart + quantity (1:74695); fixed bottom bar on phones --}}
                    <div class="sf-bar sqd-buybar">
                        <button type="button" class="sqd-buy mo-press" data-add-to-cart data-product-id="{{ $page->view->id() }}" data-variant-id="{{ $page->selectedVariantId }}" data-state="idle" @disabled(! $page->inStock)>
                            <span class="sqd-ico sqd-ico-cart" aria-hidden="true"></span>
                            <span class="min-w-0 truncate"><span data-cart-label>{{ $page->inStock ? __st('product.add_to_cart') : __st('product.out_of_stock') }}</span><span data-sq-price-mirror @unless ($page->inStock) hidden @endunless> – {{ $page->price }}</span></span>
                        </button>
                        <div class="sqd-qty" data-sq-qty-mirror data-max="{{ $maxQty }}">
                            <button type="button" data-step="-1" aria-label="{{ __st('souqify_pages.cart.decrease') }}" disabled><span class="sqp-ico sqp-ico-minus" aria-hidden="true"></span></button>
                            <label for="sq-qty" class="sr-only">{{ __st('product.qty') }}</label>
                            <input id="sq-qty" type="number" value="1" min="1" max="{{ $maxQty }}" readonly data-qty>
                            <button type="button" data-step="1" aria-label="{{ __st('souqify_pages.cart.increase') }}" @disabled($maxQty <= 1)><span class="sqp-ico sqp-ico-plus" aria-hidden="true"></span></button>
                        </div>
                    </div>
                    <p class="text-sm text-sq-green" data-added-label hidden>{{ __st('product.added') }}</p>
                    @unless ($page->inStock)
                        <p class="rounded-lg bg-sf-danger-bg px-3 py-2 text-sm text-sf-danger" role="status">{{ __st('product.out_of_stock_note') }}</p>
                        @if (Route::has('store-api.v1.products.stock-alerts.store'))
                            @include('storefront::partials.stock-alert', ['productId' => $page->view->id(), 'buttonClass' => 'sqd-buy mo-press h-10! flex-none px-5 text-sm'])
                        @endif
                    @endunless
                    <div class="sqd-actions">
                        @if ($favoriteUrl)
                            <button type="button" class="sqd-heart" data-favorite data-favorite-url="{{ $favoriteUrl }}" data-product-id="{{ $page->view->id() }}" aria-pressed="{{ $page->favorited ? 'true' : 'false' }}"><span class="sqp-ico sqp-ico-heart" aria-hidden="true"></span>{{ __st('product.favorite') }}</button>
                        @endif
                        <button type="button" data-share-open aria-haspopup="dialog" aria-controls="sf-share"><span class="sqp-ico sqp-ico-share" aria-hidden="true"></span>{{ __st('souqify_pages.product.share') }}</button>
                    </div>
                </div>
            </div>

            {{-- Description / technical specs (1:74707) --}}
            <section class="sqd-details" data-simple-tabs aria-label="{{ __st('souqify_pages.product.details') }}">
                <div class="sqd-tabs" role="tablist">
                    <button type="button" role="tab" id="sq-tab-desc" aria-controls="sq-panel-desc" aria-selected="true">{{ __st('souqify_pages.product.description') }}</button>
                    @if ($specs !== [])
                        <button type="button" role="tab" id="sq-tab-specs" aria-controls="sq-panel-specs" aria-selected="false">{{ __st('souqify_pages.product.specs') }}</button>
                    @endif
                </div>
                <div class="sqd-bentogrid">
                    <div class="sqd-bento" data-reveal="fade-up">
                        <div id="sq-panel-desc" role="tabpanel" aria-labelledby="sq-tab-desc" class="grid gap-6">
                            <h2>{{ $page->name }}</h2>
                            @if ($hasDetails)
                                <div class="grid gap-3">
                                    <div class="sqd-prose" data-collapsed data-clamp id="sqd-prose">
                                        @if ($page->description)
                                            {!! \App\Modules\Catalog\Support\DescriptionHtml::render($page->description) !!}
                                        @else
                                            <p>{{ $page->summary }}</p>
                                        @endif
                                    </div>
                                    <button type="button" class="sqd-more" aria-expanded="false" aria-controls="sqd-prose" data-clamp-toggle data-less="{{ __st('product.details_less') }}">
                                        <span data-clamp-label>{{ __st('souqify_pages.product.see_more') }}</span><span class="sqp-ico sqp-ico-chevron-down" aria-hidden="true"></span>
                                    </button>
                                </div>
                            @else
                                <p class="sqd-prose">{{ __st('souqify_pages.product.no_description') }}</p>
                            @endif
                        </div>
                        @if ($specs !== [])
                            <div id="sq-panel-specs" role="tabpanel" aria-labelledby="sq-tab-specs" class="grid gap-6" hidden>
                                <h2>{{ __st('souqify_pages.product.specs') }}</h2>
                                <dl class="sqd-specs">
                                    @foreach ($specs as $spec)
                                        <div>
                                            <dt>{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}. {{ $spec['name'] }}</dt>
                                            <dd>{{ $spec['values'] }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                            </div>
                        @endif
                    </div>
                    <aside class="sqd-guarantee" data-reveal="fade-up">
                        <div class="grid gap-4">
                            <button type="button" class="sqd-guarantee-item" data-sheet-open="{{ $weight ? 'sf-free-shipping-sq' : 'sq-privacy' }}">
                                <span class="sqd-ico sqd-ico-truck" aria-hidden="true"></span>
                                <strong>{{ __st('souqify_pages.product.free_delivery') }}</strong>
                                <small>{{ $weight ? $freeText : __st('cart.trust.guarantee.credit') }}</small>
                            </button>
                            <div class="sqd-guarantee-item">
                                <span class="sqd-ico sqd-ico-shield" aria-hidden="true"></span>
                                <strong>{{ __st('souqify_pages.product.easy_returns') }}</strong>
                                <small>
                                    {{ __st('cart.trust.guarantee.damaged') }}
                                    @if ($returns)<a href="{{ $returns }}" class="underline">{{ __st('souqify_pages.product.returns_policy') }}</a>@endif
                                </small>
                            </div>
                        </div>
                        @if ($badges)
                            <ul class="flex flex-wrap items-center justify-center gap-4" role="list" aria-label="{{ __st('souqify_pages.product.payment_methods') }}">
                                @foreach ($badges as $badge)
                                    @if (file_exists(resource_path('images/payments/'.$badge.'.avif')))
                                        <li class="sqd-pay"><img src="{{ \Illuminate\Support\Facades\Vite::asset('resources/images/payments/'.$badge.'.avif') }}" alt="{{ __st('shell.payments.'.$badge) }}" width="45" height="29" loading="lazy" decoding="async"></li>
                                    @else
                                        <li class="sq-pay-chip">{{ __st('shell.payments.'.$badge) }}</li>
                                    @endif
                                @endforeach
                            </ul>
                        @endif
                        <button type="button" class="sqd-privacy" data-sheet-open="sq-privacy">{{ __st('souqify_pages.product.privacy_secure') }}<x-ui::icon name="chevron-right" :size="14" class="rtl:-scale-x-100" /></button>
                    </aside>
                </div>
            </section>

            {{-- User reviews (1:74838) --}}
            @if ($reviews['count'] > 0)
                <section class="sqd-reviews" aria-labelledby="sq-reviews-title" data-reviews data-reviews-url="{{ $reviewsUrl }}">
                    <h2 id="sq-reviews-title" class="sqd-h2" data-reveal="fade-up">{{ __st('souqify_pages.product.user_reviews') }}</h2>
                    <div class="sqd-score">
                        <div class="sqd-scorecard" data-reveal="zoom">
                            <p>{{ number_format($reviews['average'], 1) }}</p>
                            <x-sf::stars :rating="$reviews['average']" :size="20" class="sqd-stars" />
                            <small>{{ __st('souqify_pages.product.based_on', ['count' => number_format($reviews['count'])]) }}</small>
                        </div>
                        <ul class="grid content-center gap-2" role="list" data-reveal="fade-up">
                            @foreach ([5, 4, 3, 2, 1] as $star)
                                @php($share = (int) round(($reviews['distribution'][$star] ?? 0) / $reviews['count'] * 100))
                                <li class="flex items-center gap-2 text-xs text-sf-muted"><span class="w-8">{{ $star }} ★</span><span class="sq-review-bar"><span data-width="{{ $share }}"></span></span><span class="w-8 text-end">{{ $share }}%</span></li>
                            @endforeach
                        </ul>
                    </div>
                    @if ($reviewsUrl)
                        <div class="sqd-revlist" data-reviews-preview data-preview-count="3" data-sqd-reviews data-more="{{ __st('souqify_pages.product.read_more') }}" data-less="{{ __st('product.details_less') }}" aria-live="polite">
                            @for ($i = 0; $i < 3; $i++)
                                <div class="sqd-skeleton" aria-hidden="true"><span class="eco-skeleton h-10 w-48"></span><span class="eco-skeleton h-4 w-40"></span><span class="eco-skeleton h-5"></span></div>
                            @endfor
                        </div>
                        <div class="sqd-allrow">
                            <button type="button" class="sqd-all mo-press" data-sheet-open="sf-reviews">{{ __st('souqify_pages.product.see_all_reviews') }}<x-ui::icon name="chevron-right" :size="20" class="rtl:-scale-x-100" /></button>
                        </div>
                    @endif
                </section>
            @endif

            {{-- Complete the Collection (1:74747): desktop and tablet --}}
            @if ($page->alsoViewed !== [])
                <section class="sqd-collection" aria-labelledby="sq-collection-title">
                    <div class="sqd-railhead" data-reveal="fade-up">
                        <h2 id="sq-collection-title" class="sqd-h2">{{ __st('souqify_pages.product.complete_collection') }}</h2>
                        <div class="flex items-center gap-2">
                            <button type="button" class="sq-rail-arrow" data-motion-prev aria-label="{{ __st('catalog.rail.previous') }}"><span class="sqp-ico sqp-ico-prev rtl:-scale-x-100" aria-hidden="true"></span></button>
                            <button type="button" class="sq-rail-arrow" data-motion-next aria-label="{{ __st('catalog.rail.next') }}"><span class="sqp-ico sqp-ico-next rtl:-scale-x-100" aria-hidden="true"></span></button>
                        </div>
                    </div>
                    <div class="swiper" data-rail='{"spaceBetween":24}' data-reveal="fade-up">
                        <ul class="swiper-wrapper" role="list">
                            @foreach ($page->alsoViewed as $card)
                                <li class="swiper-slide sqd-colslide">
                                    <article class="sqd-col mo-card" data-product="{{ $card->id }}">
                                        <a href="{{ $card->url }}" class="sqd-col-media mo-card-media">
                                            @if ($card->image)
                                                <img src="{{ $card->image }}" @if ($cardSrcset = \App\Shared\Media\ImageVariant::cardSrcset($card->image)) srcset="{{ $cardSrcset }}" sizes="auto, (min-width: 1024px) 400px, 100vw" @endif alt="{{ $card->name }}" width="327" height="327" loading="lazy" decoding="async">
                                            @else
                                                <span class="grid size-full place-items-center text-sf-muted"><x-ui::icon name="image" :size="40" /></span>
                                            @endif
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

            @foreach ($rails as $rail)
                @if ($rail['cards'] !== [])
                    <section class="sqd-rail" aria-labelledby="sq-{{ $rail['id'] }}-title">
                        <div @class(['sqd-railhead', 'lg:sr-only' => $rail['id'] === 'related']) data-reveal="fade-up">
                            <h2 id="sq-{{ $rail['id'] }}-title" class="sqd-h2">{{ $rail['title'] }}</h2>
                            <a href="{{ $rail['more'] }}" class="sqd-viewall"><span class="lg:hidden">{{ __st('souqify_pages.product.view_all_short') }}</span><span class="max-lg:hidden">{{ __st('souqify_pages.product.view_all') }}</span><span class="sq-ico sq-ico-arrow rtl:-scale-x-100" aria-hidden="true"></span></a>
                        </div>
                        <x-sf::souqify.rail :cards="$rail['cards']" slide="sqd-slide" :label="$rail['title']" />
                    </section>
                @endif
            @endforeach
        </div>
    </div>

    @if ($page->delivery)
        @include('storefront::themes.souqify.partials.delivery-estimate', ['page' => $page, 'peak' => $peak])
    @endif
    @include('storefront::themes.souqify.partials.privacy-popup')
    @if ($weight)
        <x-sf::modal id="sf-free-shipping-sq" :title="__st('shell.free_shipping.title')" size="sm">
            <ul class="grid gap-3 text-sm text-sq-ink" role="list">
                <li class="flex gap-2"><x-ui::icon name="check" :size="16" class="mt-0.5 shrink-0 text-sq-green" />{{ $freeText }}</li>
                <li class="flex gap-2"><x-ui::icon name="check" :size="16" class="mt-0.5 shrink-0 text-sq-green" />{{ __st('shell.free_shipping.line_2') }}</li>
                <li class="flex gap-2"><x-ui::icon name="check" :size="16" class="mt-0.5 shrink-0 text-sq-green" />{{ __st('shell.free_shipping.line_3') }}</li>
            </ul>
        </x-sf::modal>
    @endif
    @if ($reviewsUrl)
        @include('storefront::themes.souqify.partials.reviews-modal', ['page' => $page])
    @endif
    <x-sf::share-modal :page="$page" family="souqify" />
</x-sf::layout>
