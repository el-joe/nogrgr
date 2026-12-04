{{--
    Elora Breeze vertical product card (Figma "Mobile Card": Trending 1:28617 245.7 wide, Best Seller
    1:28868 309.4 wide, phone m 1:25835 / 1:25711). Photo box with the yellow "N% Sold" tag (end top),
    heart (start top) and the white cart button (end bottom); body: name + weight, summary, sold bar +
    "ordered" note, rating, price + struck compare + "% Off", delivery / low-stock line. size =
    trend | best | small; every number scales from --s (Figma px x --s). Same JS hooks as every
    card: [data-add-to-cart], [data-favorite], [data-variant-picker], [data-fly-image].
--}}
@props(['card', 'size' => 'trend', 'delivery' => null, 'eager' => false])
@php
    /** @var \App\Modules\Storefront\DTOs\Catalog\ProductCardData $card */
    $favoriteUrl = Route::has('storefront.favorites.toggle') ? route('storefront.favorites.toggle') : null;
    $low = $card->lowStock();
    $sold = $card->flash !== null ? $card->flashProgress() : null;
    $barPercent = $sold ?? ($card->stockLeft !== null && $card->soldCount > 0 ? (int) round($card->soldCount / ($card->soldCount + max(0, $card->stockLeft)) * 100) : null);
@endphp
<article {{ $attributes->class(['brz-card mo-card', 'brz-card-'.$size]) }} data-product="{{ $card->id }}">
    <div class="brz-card-media mo-card-media">
        @if ($card->image)
            <img src="{{ $card->image }}" @if ($cardSrcset = \App\Shared\Media\ImageVariant::cardSrcset($card->image)) srcset="{{ $cardSrcset }}" sizes="auto, (min-width: 1024px) 400px, 100vw" @endif alt="{{ $card->name }}" width="245" height="213" class="brz-card-img" loading="{{ $eager ? 'eager' : 'lazy' }}" decoding="async" data-fly-image>
            @if ($card->image2)
                <img src="{{ $card->image2 }}" @if ($cardSrcset = \App\Shared\Media\ImageVariant::cardSrcset($card->image2)) srcset="{{ $cardSrcset }}" sizes="auto, (min-width: 1024px) 400px, 100vw" @endif alt="" width="245" height="213" loading="lazy" decoding="async" aria-hidden="true" data-hover-image>
            @endif
        @else
            <span class="grid size-full place-items-center text-sf-muted" data-fly-image><x-ui::icon name="image" :size="40" /></span>
        @endif
        {{-- The tag slot: the flash "N% Sold", else the product's badge in the same tag (decision #173). --}}
        @if ($sold !== null)<span class="brz-card-sold" data-shimmer>{{ __st('elora.card.sold_percent', ['percent' => $sold]) }}</span>
        @elseif ($card->badge)<span class="brz-card-sold brz-card-badge" data-badge="{{ $card->badgeType }}" dir="auto" title="{{ $card->badge }}">{{ $card->badge }}</span>@endif
        @if ($favoriteUrl)
            <button type="button" class="brz-card-heart" data-favorite data-favorite-url="{{ $favoriteUrl }}" data-product-id="{{ $card->id }}" aria-pressed="{{ $card->favorited ? 'true' : 'false' }}" aria-label="{{ __st('elora.card.favorite', ['name' => $card->name]) }}">
                <svg viewBox="0 0 23.3213 23.3213" aria-hidden="true"><path class="mo-heart-fill" fill="none" stroke="currentColor" stroke-width="1.7491" stroke-linecap="round" stroke-linejoin="round" d="M12.2631 20.2215C11.9327 20.3381 11.3886 20.3381 11.0582 20.2215C8.2402 19.2595 1.94344 15.2463 1.94344 8.44423C1.94344 5.44161 4.36303 3.01231 7.34621 3.01231C9.11474 3.01231 10.6792 3.86743 11.6607 5.18897C12.6421 3.86743 14.2163 3.01231 15.9751 3.01231C18.9583 3.01231 21.3779 5.44161 21.3779 8.44423C21.3779 15.2463 15.0811 19.2595 12.2631 20.2215Z"/></svg>
            </button>
        @endif
        @if ($card->hasVariants && $card->inStock)
            <a href="{{ $card->url }}" class="brz-card-cart mo-press" data-variant-picker data-product-id="{{ $card->id }}" role="button" aria-haspopup="dialog" aria-label="{{ __st('catalog.card.choose_options', ['name' => $card->name]) }}"><span class="brz-ico brz-ico-cart" aria-hidden="true"></span></a>
        @elseif (! $card->inStock)
            <button type="button" class="brz-card-cart" disabled aria-disabled="true" title="{{ __st('catalog.card.out_of_stock') }}" aria-label="{{ __st('catalog.card.out_of_stock') }}: {{ $card->name }}"><span class="brz-ico brz-ico-cart" aria-hidden="true"></span></button>
        @else
            <button type="button" class="brz-card-cart mo-press" data-add-to-cart data-product-id="{{ $card->id }}" data-state="idle" aria-label="{{ __st('catalog.card.add_to_cart', ['name' => $card->name]) }}">
                <span class="mo-state mo-state-idle"><span class="brz-ico brz-ico-cart" aria-hidden="true"></span></span>
                <span class="mo-state mo-state-loading"><x-ui::icon name="refresh" :size="20" class="mo-spin" /></span>
                <span class="mo-state mo-state-done"><x-ui::icon name="check" :size="22" /></span>
            </button>
        @endif
        {{-- Platform label of the product (decision #175). --}}
        @if ($card->inStock)<x-sf::product-label :label="$card->label()" />@endif
    </div>
    <div class="brz-card-body">
        <div class="brz-card-head">
            <div class="brz-card-row">
                <a href="{{ $card->url }}" class="brz-card-name sf-card-link" dir="auto" title="{{ $card->name }}">{{ $card->name }}</a>
                @if ($card->weight)<span class="brz-card-weight" dir="ltr">{{ $card->weight }}</span>@endif
            </div>
            <p class="brz-card-summary" dir="auto">{{ $card->summary }}</p>
        </div>
        @if ($barPercent !== null)
            <div class="brz-card-progress">
                <span class="brz-card-bar" style="--p: {{ $barPercent }}%" data-progress="{{ $barPercent }}" aria-hidden="true"><span></span></span>
                @if ($card->soldCount > 0)<span class="brz-card-note">{{ __st('elora.card.sold_count', ['count' => $card->soldCount]) }}</span>@endif
            </div>
        @endif
        <div class="brz-card-meta">
            <div class="brz-card-rating">
                <x-sf::stars :rating="$card->rating" :size="12" class="brz-stars" />
                <span>{{ $card->reviewCount > 0 ? number_format($card->rating, 1).' (+'.$card->reviewCount.')' : __st('elora.card.no_reviews') }}</span>
            </div>
            <p class="brz-card-prices">
                <span class="brz-card-price"><span class="sr-only">{{ __st('catalog.card.now') }}</span>{{ $card->price }}</span>
                @if ($card->compare)<span class="brz-card-compare"><span class="sr-only">{{ __st('catalog.card.was') }}</span>{{ $card->compare }}</span>@endif
                @if ($card->discount)<span class="brz-card-off">{{ __st('elora.card.off', ['percent' => $card->discount]) }}</span>@endif
            </p>
        </div>
        <p class="brz-card-line">
            @if ($low)
                <span><span class="brz-ico brz-ico-cart-x" aria-hidden="true"></span>{{ __st('elora.card.only_left', ['count' => $low]) }}</span>
            @elseif ($card->inStock && $delivery)
                <span><span class="brz-ico brz-ico-truck" aria-hidden="true"></span>{{ __st('elora.card.delivered_by', ['date' => $delivery]) }}</span>
            @endif
        </p>
    </div>
</article>
