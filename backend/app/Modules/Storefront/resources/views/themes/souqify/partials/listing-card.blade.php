{{--
    Souqify listing card: desktop "Deal Card" of Figma 1:75691 (rating + weight corners, red
    ribbon, name, price, "Add to cart" + heart) and the phone card of m 1:76327 (blue tag,
    heart and cart on the photo, red stock strip, name + weight, rating, price + % chip).
    One markup: under 1024px the action row is laid over the photo (css .sqp-actions).
    Same hooks as every storefront card: [data-add-to-cart], [data-variant-picker],
    [data-favorite]. Inputs: $card, $tag, $rank, $delivery, $eager; optional $removable (favorites
    page: the filled heart removes the product, [data-wishlist-remove]).
--}}
@php
    /** @var \App\Modules\Storefront\DTOs\Catalog\ProductCardData $card */
    $favoriteUrl = Route::has('storefront.favorites.toggle') ? route('storefront.favorites.toggle') : null;
    $low = $card->lowStock();
    $ribbon = match ($tag) {
        'best' => __st('catalog.card.rank', ['rank' => $rank]),
        'new' => __st('souqify_pages.listing.tag_new'),
        'discount' => $card->discount ? '-'.$card->discount.'%' : $card->badge,
        default => $card->badge ?? ($card->flash !== null ? __st('souqify.card.flash') : null),
    };
    $chip = $card->discount === null ? null : ($card->discount >= 50 ? 'sq-chip-red' : ($card->discount >= 30 ? 'sq-chip-yellow' : 'sq-chip-orange'));
@endphp
<article class="sqp-card mo-card" data-product="{{ $card->id }}">
    <div class="sqp-media mo-card-media">
        <a href="{{ $card->url }}" class="sqp-media-link" tabindex="-1" aria-hidden="true">
            @if ($card->image)
                <img src="{{ $card->image }}" @if ($cardSrcset = \App\Shared\Media\ImageVariant::cardSrcset($card->image)) srcset="{{ $cardSrcset }}" sizes="auto, (min-width: 1024px) 400px, 100vw" @endif alt="" width="267" height="315" loading="{{ $eager ? 'eager' : 'lazy' }}" @if ($eager) fetchpriority="high" @endif decoding="async" data-fly-image>
                @if ($card->image2)
                    <img src="{{ $card->image2 }}" @if ($cardSrcset = \App\Shared\Media\ImageVariant::cardSrcset($card->image2)) srcset="{{ $cardSrcset }}" sizes="auto, (min-width: 1024px) 400px, 100vw" @endif alt="" width="267" height="315" loading="lazy" decoding="async" data-hover-image>
                @endif
            @else
                <span class="grid size-full place-items-center text-sf-muted" data-fly-image><x-ui::icon name="image" :size="40" /></span>
            @endif
        </a>
        @if ($card->reviewCount > 0)
            <span class="sqp-score" aria-hidden="true"><span class="sqp-ico sqp-ico-badge-star"></span>{{ number_format($card->rating, 1) }}</span>
        @endif
        @if ($card->weight)
            <span class="sqp-weight" dir="ltr"><span class="sqp-ico sqp-ico-weight" aria-hidden="true"></span>{{ $card->weight }}</span>
        @endif
        @if ($ribbon)
            <span class="sqp-ribbon" dir="auto" title="{{ $ribbon }}">{{ $ribbon }}</span>
        @endif
        @if (! $card->inStock)
            <span class="sqp-strip sqp-strip-dark">{{ __st('catalog.card.out_of_stock') }}</span>
        @elseif ($card->label())
            {{-- Platform label of the product (decision #175) in the card's own strip slot. --}}
            <span class="sqp-strip sqp-strip-yellow" data-product-label="{{ $card->label()['id'] }}" title="{{ $card->label()['text'] }}">@if ($card->label()['icon'])<x-ui::icon :name="$card->label()['icon']" :size="14" class="shrink-0" />@endif<span class="min-w-0 truncate" dir="auto">{{ $card->label()['text'] }}</span></span>
        @elseif ($low)
            <span class="sqp-strip sqp-strip-red"><span class="sqp-ico sqp-ico-cart-low" aria-hidden="true"></span>{{ __st('souqify.card.hurry', ['count' => $low]) }}</span>
        @elseif ($delivery)
            <span class="sqp-strip sqp-strip-yellow">{{ __st('elora.card.delivered_by', ['date' => $delivery]) }}</span>
        @endif
    </div>
    <div class="sqp-body">
        <div class="sqp-head">
            <a href="{{ $card->url }}" class="sqp-name sf-card-link" title="{{ $card->name }}" dir="auto">{{ $card->name }}</a>
            @if ($card->weight)<span class="sqp-name-weight" dir="ltr">{{ $card->weight }}</span>@endif
        </div>
        <div class="sqp-rating">
            <x-sf::stars :rating="$card->rating" :size="12" />
            <span @class(['sr-only' => $card->reviewCount === 0])>{{ $card->reviewCount > 0 ? number_format($card->rating, 1).' (+'.$card->reviewCount.')' : __st('souqify.card.no_reviews') }}</span>
        </div>
        <p @class(['sqp-prices', 'sqp-prices-long' => mb_strlen($card->price) > 8])>
            <span class="sqp-price"><span class="sr-only">{{ __st('catalog.card.now') }}</span>{{ $card->price }}</span>
            @if ($card->compare)<span class="sqp-compare"><span class="sr-only">{{ __st('catalog.card.was') }}</span>{{ $card->compare }}</span>@endif
            @if ($card->discount)<span class="sqp-off {{ $chip }}">{{ __st('souqify.card.off', ['percent' => $card->discount]) }}</span>@endif
        </p>
    </div>
    <div class="sqp-actions">
        @if (! $card->inStock)
            <button type="button" class="sqp-cart" disabled aria-label="{{ __st('catalog.card.out_of_stock') }}: {{ $card->name }}"><span class="sqp-ico sqp-ico-cart" aria-hidden="true"></span><span class="sqp-cart-text">{{ __st('catalog.card.out_of_stock') }}</span></button>
        @elseif ($card->hasVariants)
            {{-- Options are picked in the shared variant picker; the link is the no-JS fallback. --}}
            <a href="{{ $card->url }}" class="sqp-cart mo-press" data-variant-picker data-product-id="{{ $card->id }}" role="button" aria-haspopup="dialog" aria-label="{{ __st('catalog.card.choose_options', ['name' => $card->name]) }}"><span class="sqp-ico sqp-ico-cart" aria-hidden="true"></span><span class="sqp-cart-text">{{ __st('product.add_to_cart') }}</span></a>
        @else
            <button type="button" class="sqp-cart mo-press" data-add-to-cart data-product-id="{{ $card->id }}" data-state="idle" aria-label="{{ __st('catalog.card.add_to_cart', ['name' => $card->name]) }}">
                <span class="mo-state mo-state-idle"><span class="sqp-ico sqp-ico-cart" aria-hidden="true"></span><span class="sqp-cart-text">{{ __st('product.add_to_cart') }}</span></span>
                <span class="mo-state mo-state-loading"><x-ui::icon name="refresh" :size="20" class="mo-spin" /></span>
                <span class="mo-state mo-state-done"><x-ui::icon name="check" :size="22" /></span>
            </button>
        @endif
        @if ($favoriteUrl)
            @if ($removable ?? false)
                <button type="button" class="sqp-heart" data-wishlist-remove="{{ $card->id }}" aria-pressed="true" aria-label="{{ __st('account.wishlist.remove', ['name' => $card->name]) }}">
            @else
                <button type="button" class="sqp-heart" data-favorite data-favorite-url="{{ $favoriteUrl }}" data-product-id="{{ $card->id }}" aria-pressed="{{ $card->favorited ? 'true' : 'false' }}" aria-label="{{ __st('souqify.card.favorite', ['name' => $card->name]) }}">
            @endif
                <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path class="mo-heart-fill" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" d="M12.62 20.81C12.28 20.93 11.72 20.93 11.38 20.81C8.48 19.82 2 15.69 2 8.69C2 5.6 4.49 3.1 7.56 3.1C9.38 3.1 10.99 3.98 12 5.34C13.01 3.98 14.63 3.1 16.44 3.1C19.51 3.1 22 5.6 22 8.69C22 15.69 15.52 19.82 12.62 20.81Z"/></svg>
            </button>
        @endif
    </div>
</article>
