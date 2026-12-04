{{--
    Souqify product card; every photo box is square and the home photo fills it (#146).
    (Figma "Souqify Variants": Deal Card 1:80148, SideProductCard 1:74511,
    wide card 1:76304, featured deal 1:72886).
      variant="card"  vertical: tall image (badge ribbon top-start, heart top-end, cart button
                      bottom-end, red "Only N left - Hurry up" / yellow star-seller strip),
                      name + weight, stars + rating, price + struck compare + "% off" chip.
      variant="wide"  horizontal (New In / Trending rows of v2–v6): image at the start with
                      heart, "N% Sold" chip and cart; name + weight, rating, price, % Off, an
                      optional sold bar ($progress), stock / star-seller line.
      variant="side"  deal side card (v1 flash / Explore Products): -N% chip, cart, name,
                      price + compare, stars, sold bar ("Sold: N" · "N left"), "Deal Ends in"
                      countdown boxes when the product is in a live flash sale. tone orange | accent.
      variant="deal"  featured deal (centre of the v1 flash sale): big image, HOT chip, name,
                      price, rating, sold bar and countdown.
    Same JS hooks as every storefront card: [data-add-to-cart] (fly-to-cart), [data-favorite]
    (heart burst), hover image cross-fade (mo-card / data-hover-image).
--}}
@props(['card', 'variant' => 'card', 'eager' => false, 'rank' => null, 'tone' => 'orange', 'progress' => false, 'offer' => null])
@php
    /** @var \App\Modules\Storefront\DTOs\Catalog\ProductCardData $card */
    $favoriteUrl = Route::has('storefront.favorites.toggle') ? route('storefront.favorites.toggle') : null;
    $low = $card->lowStock();
    $sold = $card->flash !== null ? $card->flashProgress() : null;
    $tag = $card->badge ?? ($rank ? __st('catalog.card.rank', ['rank' => $rank]) : ($card->flash !== null ? __st('souqify.card.flash') : null));
    $chip = $card->discount === null ? null : ($card->discount >= 50 ? 'sq-chip-red' : ($card->discount >= 30 ? 'sq-chip-yellow' : 'sq-chip-orange'));
    $endsAt = $card->flash['ends_at'] ?? null;
    /* "Delivered by …" strip of the v1 Deal Card (1:80154); resolved once per page. */
    $themeVariant = app(\App\Modules\Storefront\Services\StorefrontContext::class)->theme()->variant;
    /* Souqify Fresh / Tech / Home / Kids / Style wide card (1:81755 / 1:82459 / 1:82985 / m 1:79535 / 1:84089): a summary line under the name and "Delivered by …". */
    $freshWide = $variant === 'wide' && in_array($themeVariant, [2, 3, 4, 5, 6], true);
    /* Souqify Kids flash SideProductCard (1:83332 / m 1:79463): category line over the name, no stars, countdown boxes without a label. */
    $kidsSide = $variant === 'side' && $themeVariant === 5;
    $kidsLabel = $kidsSide && $card->categoryIds !== [] ? app(\App\Modules\Storefront\Services\Catalog\CategoryCatalog::class)->primaryFor($card->categoryIds)?->name : null;
    $delivery = ($variant === 'card' && $themeVariant <= 1) || $freshWide
        ? once(static fn (): ?string => app(\App\Modules\Storefront\Services\Catalog\HomeService::class)->deliveryBy())
        : null;
    $bullets = $variant === 'deal' && $card->summary ? array_slice(array_values(array_filter(array_map('trim', preg_split('/\R+|(?<=[.!?])\s+/u', strip_tags($card->summary)) ?: []))), 0, 4) : [];
    $soldBar = $sold ?? ($card->soldCount > 0 && $card->stockLeft !== null ? (int) round($card->soldCount / max(1, $card->soldCount + $card->stockLeft) * 100) : null);
@endphp
@if ($variant === 'side' || $variant === 'deal')
    @php $deal = $variant === 'deal'; @endphp
    <article {{ $attributes->class(['sq-side mo-card', 'sq-side-deal' => $deal, 'sq-side-accent' => $tone === 'accent']) }} data-product="{{ $card->id }}">
        <div class="sq-side-media mo-card-media">
            @if ($card->image)
                <img src="{{ $card->image }}" @if ($cardSrcset = \App\Shared\Media\ImageVariant::cardSrcset($card->image)) srcset="{{ $cardSrcset }}" sizes="auto, (min-width: 1024px) 400px, 100vw" @endif alt="{{ $card->name }}" width="{{ $deal ? 328 : 176 }}" height="{{ $deal ? 328 : 176 }}" loading="{{ $eager ? 'eager' : 'lazy' }}" decoding="async" data-fly-image>
                @if ($card->image2)
                    <img src="{{ $card->image2 }}" @if ($cardSrcset = \App\Shared\Media\ImageVariant::cardSrcset($card->image2)) srcset="{{ $cardSrcset }}" sizes="auto, (min-width: 1024px) 400px, 100vw" @endif alt="" width="176" height="176" loading="lazy" decoding="async" aria-hidden="true" data-hover-image>
                @endif
            @else
                <span class="grid size-full place-items-center text-sf-muted" data-fly-image><x-ui::icon name="image" :size="36" /></span>
            @endif
            @if ($deal)
                <span class="sq-side-hot">{{ __st('souqify.card.hot') }}</span>
            @elseif ($card->discount)
                <span class="sq-side-off">-{{ $card->discount }}%</span>
            @endif
            @include('components.storefront.souqify.partials.card-cart', ['card' => $card, 'class' => $deal ? 'sq-side-cart sq-side-quick' : 'sq-side-cart'])
            {{-- Platform label of the product (decision #175). --}}
            @if ($card->inStock)<x-sf::product-label :label="$card->label()" />@endif
            @unless ($card->inStock)
                <span class="absolute inset-x-0 bottom-0 bg-black/70 py-1 text-center text-xs text-white">{{ __st('catalog.card.out_of_stock') }}</span>
            @endunless
        </div>
        <div class="sq-side-body">
            @if ($kidsLabel)<span class="sq-side-label" dir="auto">{{ $kidsLabel }}</span>@endif
            <a href="{{ $card->url }}" dir="auto" class="sq-side-name sf-card-link" title="{{ $card->name }}">{{ $card->name }}</a>
            <p class="flex flex-wrap items-baseline gap-x-1 whitespace-nowrap">
                <span class="sq-side-price"><span class="sr-only">{{ __st('catalog.card.now') }}</span>{{ $card->price }}</span>
                @if ($card->compare)<span class="text-xs tracking-[0.5px] text-[#99a1af] line-through"><span class="sr-only">{{ __st('catalog.card.was') }}</span>{{ $card->compare }}</span>@endif
            </p>
            @unless ($kidsSide)
                <div class="flex items-center gap-2">
                    <x-sf::stars :rating="$card->rating" :size="$deal ? 14 : 12" />
                    @if ($card->reviewCount > 0)<span class="text-xs text-[#6a7282]">({{ $card->reviewCount }})</span>@endif
                </div>
            @endunless
            @if ($bullets !== [])
                <ul class="sq-side-bullets">
                    @foreach ($bullets as $bullet)<li>{{ $bullet }}</li>@endforeach
                </ul>
            @endif
            @if ($soldBar !== null || $low)
                <div class="grid gap-0.5">
                    <span class="sq-bar" data-progress="{{ $soldBar ?? 0 }}" aria-hidden="true"><span class="w-[var(--p,0%)]"></span></span>
                    <span class="flex items-center justify-between gap-2 text-xs tracking-[0.5px] text-[#6a7282]">
                        <span>@if ($card->soldCount > 0){{ __st('souqify.card.sold') }} <span class="sq-side-sold">{{ $card->soldCount }}</span>@endif</span>
                        @if ($low)<span class="text-[#de1709]">{{ __st('souqify.card.left', ['count' => $low]) }}</span>@endif
                    </span>
                </div>
            @endif
            @if ($endsAt)
                <div class="flex items-center justify-between gap-2">
                    <span @class(['sq-side-ends', 'sr-only' => $kidsSide])>{{ __st('souqify.card.deal_ends') }}</span>
                    {{-- Kids (QA-SQK-008): the Figma card has no days box, so its hours carry the whole time left (the band shows days). --}}
                    <p class="sq-side-clock" dir="ltr" data-countdown="{{ $endsAt }}" @if ($kidsSide) data-countdown-total @endif data-countdown-label="{{ __st('catalog.card.ends_in') }}">
                        <span><span data-unit="hours">00</span> :</span><span><span data-unit="minutes">00</span> :</span>@if ($kidsSide)<span><span data-unit="seconds">00</span></span>@else<span data-unit="seconds">00</span>@endif
                    </p>
                </div>
            @endif
        </div>
    </article>
@else
    @php $wide = $variant === 'wide'; @endphp
    <article {{ $attributes->class(['sq-pc mo-card', 'sq-pc-wide' => $wide]) }} data-product="{{ $card->id }}">
        <div class="sq-pc-media mo-card-media">
            @if ($card->image)
                <img src="{{ $card->image }}" @if ($cardSrcset = \App\Shared\Media\ImageVariant::cardSrcset($card->image)) srcset="{{ $cardSrcset }}" sizes="auto, (min-width: 1024px) 400px, 100vw" @endif alt="{{ $card->name }}" width="{{ $wide ? 140 : 394 }}" height="{{ $wide ? 140 : 394 }}" loading="{{ $eager ? 'eager' : 'lazy' }}" @if ($eager) fetchpriority="high" @endif decoding="async" data-fly-image>
                @if ($card->image2)
                    <img src="{{ $card->image2 }}" @if ($cardSrcset = \App\Shared\Media\ImageVariant::cardSrcset($card->image2)) srcset="{{ $cardSrcset }}" sizes="auto, (min-width: 1024px) 400px, 100vw" @endif alt="" width="{{ $wide ? 140 : 394 }}" height="{{ $wide ? 140 : 394 }}" loading="lazy" decoding="async" aria-hidden="true" data-hover-image>
                @endif
            @else
                <span class="grid size-full place-items-center text-sf-muted" data-fly-image><x-ui::icon name="image" :size="40" /></span>
            @endif
            @if ($wide)
                @if ($sold !== null)
                    <span class="sq-pc-sold">{{ __st('souqify.card.sold_percent', ['percent' => $sold]) }}</span>
                @elseif ($tag)
                    <span class="sq-pc-sold">{{ $tag }}</span>
                @endif
            @elseif ($tag)
                <span class="sq-pc-tag">{{ $tag }}</span>
            @endif
            @if ($favoriteUrl)
                <button type="button" class="sq-pc-heart" data-favorite data-favorite-url="{{ $favoriteUrl }}" data-product-id="{{ $card->id }}" aria-pressed="{{ $card->favorited ? 'true' : 'false' }}" aria-label="{{ __st('souqify.card.favorite', ['name' => $card->name]) }}">
                    <svg class="sq-heart-icon" width="20" height="20" viewBox="0 0 20 20" aria-hidden="true"><path class="mo-heart-fill" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" d="M10.517 17.342c-.284.1-.75.1-1.034 0C7.067 16.517 1.667 13.075 1.667 7.242c0-2.575 2.075-4.659 4.633-4.659 1.517 0 2.858.734 3.7 1.867.842-1.133 2.192-1.867 3.7-1.867 2.558 0 4.633 2.084 4.633 4.659 0 5.833-5.4 9.275-7.816 10.1Z"/></svg>
                </button>
            @endif
            @include('components.storefront.souqify.partials.card-cart', ['card' => $card, 'class' => 'sq-pc-cart'])
            {{-- Platform label of the product (decision #175): the card's own strip slot; the wide card has none, so a chip. --}}
            @if ($wide && $card->inStock)<x-sf::product-label :label="$card->label()" />@endif
            @if (! $wide)
                @if (! $card->inStock)
                    <span class="sq-pc-strip sq-pc-strip-dark">{{ __st('catalog.card.out_of_stock') }}</span>
                @elseif ($card->label())
                    <span class="sq-pc-strip sq-pc-strip-yellow" data-product-label="{{ $card->label()['id'] }}" title="{{ $card->label()['text'] }}">@if ($card->label()['icon'])<x-ui::icon :name="$card->label()['icon']" :size="14" class="shrink-0" />@endif<span class="min-w-0 truncate" dir="auto">{{ $card->label()['text'] }}</span></span>
                @elseif ($low)
                    <span class="sq-pc-strip sq-pc-strip-red"><span class="sq-ico sq-ico-cart-x" aria-hidden="true"></span>{{ __st('souqify.card.hurry', ['count' => $low]) }}</span>
                @elseif ($delivery)
                    <span class="sq-pc-strip sq-pc-strip-yellow"><span class="sq-ico sq-ico-truck" aria-hidden="true"></span>{{ __st('elora.card.delivered_by', ['date' => $delivery]) }}</span>
                @elseif ($card->starSeller)
                    <span class="sq-pc-strip sq-pc-strip-yellow"><x-ui::icon name="award" :size="16" />{{ __st('catalog.card.star_seller') }}</span>
                @endif
            @elseif (! $card->inStock)
                <span class="absolute inset-x-0 bottom-0 bg-black/70 py-0.5 text-center text-[10px] text-white">{{ __st('catalog.card.out_of_stock') }}</span>
            @endif
        </div>
        <div class="sq-pc-body">
            <div class="flex min-w-0 items-start justify-between gap-2">
                <a href="{{ $card->url }}" dir="auto" class="sq-pc-name sf-card-link" title="{{ $card->name }}">{{ $card->name }}</a>
                @if ($card->weight)<span class="sq-pc-weight">{{ $card->weight }}</span>@endif
            </div>
            @if ($freshWide && $card->summary)
                <p class="sq-pc-summary" dir="auto">{{ \Illuminate\Support\Str::limit(trim(strip_tags($card->summary)), 80) }}</p>
            @endif
            @if ($offer && ! $wide)
                {{-- Offers hub (283:23154): the sale's countdown strip, coloured per sale. --}}
                <div @class(['sqo-strip sqo-strip-'.$offer['tone'], 'sqo-strip-long' => strtotime($offer['endsAt']) - time() >= 360000])>
                    <span class="sqo-strip-label" dir="auto">{{ $offer['label'] }}</span>
                    <span class="sqo-strip-clock" data-countdown="{{ $offer['endsAt'] }}" data-countdown-total data-countdown-label="{{ __st('catalog.card.ends_in') }}">
                        <bdi><span data-unit="hours">00</span>{{ __st('souqify_offers.h') }}</bdi><i>:</i><bdi><span data-unit="minutes">00</span>{{ __st('souqify_offers.m') }}</bdi><i>:</i><bdi><span data-unit="seconds">00</span>{{ __st('souqify_offers.s') }}</bdi>
                    </span>
                </div>
            @endif
            @if ($wide && $progress && $soldBar !== null)
                <div class="grid gap-1">
                    <span class="sq-bar sq-bar-accent" data-progress="{{ $soldBar }}" aria-hidden="true"><span class="w-[var(--p,0%)]"></span></span>
                    @if ($card->soldCount > 0)<span class="text-xs text-sf-accent">{{ __st('souqify.card.sold_count', ['count' => $card->soldCount]) }}</span>@endif
                </div>
            @endif
            <div class="flex items-center gap-2">
                <x-sf::stars :rating="$card->rating" :size="$wide ? 12 : 16" />
                <span @class(['sq-pc-rating', 'max-lg:sr-only' => $card->reviewCount === 0])>{{ $card->reviewCount > 0 ? number_format($card->rating, 1).' (+'.$card->reviewCount.')' : __st('souqify.card.no_reviews') }}</span>
            </div>
            <p class="flex flex-wrap items-center gap-x-2 gap-y-1 whitespace-nowrap">
                <span class="sq-pc-price"><span class="sr-only">{{ __st('catalog.card.now') }}</span>{{ $card->price }}</span>
                @if ($card->compare)<span class="sq-pc-compare"><span class="sr-only">{{ __st('catalog.card.was') }}</span>{{ $card->compare }}</span>@endif
                @if ($card->discount)
                    @if ($wide)
                        <span class="text-xs text-[#ff3b30]">{{ __st('souqify.card.off_title', ['percent' => $card->discount]) }}</span>
                    @else
                        <span class="sq-chip {{ $chip }}">{{ __st('souqify.card.off', ['percent' => $card->discount]) }}</span>
                    @endif
                @endif
            </p>
            @if ($wide)
                @if ($freshWide && $delivery && $card->inStock)
                    <p class="sq-pc-delivery"><span class="sq-ico sq-ico-truck" aria-hidden="true"></span>{{ __st('elora.card.delivered_by', ['date' => $delivery]) }}</p>
                @elseif ($low)
                    <p class="flex items-center gap-1.5 text-xs text-[#de1709]"><x-ui::icon name="cart" :size="14" />{{ __st('souqify.card.only_left', ['count' => $low]) }}</p>
                @elseif ($card->starSeller)
                    <p class="flex items-center gap-1.5 text-xs text-[#2aaf2f]"><x-ui::icon name="award" :size="14" />{{ __st('catalog.card.star_seller') }}</p>
                @endif
            @endif
        </div>
    </article>
@endif
