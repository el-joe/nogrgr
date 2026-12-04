{{--
    Elora Noir wide product card (Figma "Mobile Card" in its horizontal shape: Flash middle
    column 1:27050, New In 1:27108, Trending 1:27281; phone 285 / 316 wide). Photo panel at the
    start (object-contain, no hover zoom), "N% Sold" tag, heart and the white cart button on it;
    body: name + weight, summary, optional sold bar (New In), rating, price + struck compare +
    "% Off", delivery / low-stock line. Sizes (size = new | trend | flash) scale from --k.
    Same JS hooks as every card: [data-add-to-cart], [data-favorite], [data-variant-picker].
--}}
@props(['card', 'size' => 'trend', 'delivery' => null, 'bar' => false])
@php
    /** @var \App\Modules\Storefront\DTOs\Catalog\ProductCardData $card */
    $favoriteUrl = Route::has('storefront.favorites.toggle') ? route('storefront.favorites.toggle') : null;
    $low = $card->lowStock();
    $sold = $card->flash !== null ? $card->flashProgress() : null;
    /* Sold bar (New In 1:27108): the flash sale's progress, else units sold against units left; hidden without data. */
    $barPercent = $sold ?? ($card->stockLeft !== null && $card->soldCount > 0 ? (int) round($card->soldCount / ($card->soldCount + max(0, $card->stockLeft)) * 100) : null);
@endphp
<article {{ $attributes->class(['noir-wc mo-card', 'noir-wc-'.$size]) }} data-product="{{ $card->id }}">
    <div class="noir-wc-media mo-card-media">
        @if ($card->image)
            <img src="{{ $card->image }}" @if ($cardSrcset = \App\Shared\Media\ImageVariant::cardSrcset($card->image)) srcset="{{ $cardSrcset }}" sizes="auto, (min-width: 1024px) 400px, 100vw" @endif alt="{{ $card->name }}" width="216" height="229" class="noir-wc-img" loading="lazy" decoding="async" data-fly-image>
            @if ($card->image2)
                <img src="{{ $card->image2 }}" @if ($cardSrcset = \App\Shared\Media\ImageVariant::cardSrcset($card->image2)) srcset="{{ $cardSrcset }}" sizes="auto, (min-width: 1024px) 400px, 100vw" @endif alt="" width="216" height="229" loading="lazy" decoding="async" aria-hidden="true" data-hover-image>
            @endif
        @else
            <span class="grid size-full place-items-center text-sf-muted" data-fly-image><x-ui::icon name="image" :size="40" /></span>
        @endif
        {{-- The tag slot: the flash "N% Sold", else the product's badge in the same tag (decision #173). --}}
        @if ($sold !== null)<span class="noir-wc-sold" data-shimmer>{{ __st('elora.card.sold_percent', ['percent' => $sold]) }}</span>
        @elseif ($card->badge)<span class="noir-wc-sold noir-wc-badge" data-badge="{{ $card->badgeType }}" dir="auto" title="{{ $card->badge }}">{{ $card->badge }}</span>@endif
        @if ($favoriteUrl)
            <button type="button" class="noir-wc-heart" data-favorite data-favorite-url="{{ $favoriteUrl }}" data-product-id="{{ $card->id }}" aria-pressed="{{ $card->favorited ? 'true' : 'false' }}" aria-label="{{ __st('elora.card.favorite', ['name' => $card->name]) }}">
                <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><path class="mo-heart-fill" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" d="M12.6 20.3a1.3 1.3 0 0 1-1.2 0C8.7 18.9 3 15.3 3 9.6A4.9 4.9 0 0 1 7.9 4.7c1.7 0 3.2.8 4.1 2.1a4.9 4.9 0 0 1 4.1-2.1A4.9 4.9 0 0 1 21 9.6c0 5.7-5.7 9.3-8.4 10.7Z"/></svg>
            </button>
        @endif
        @if ($card->hasVariants && $card->inStock)
            <a href="{{ $card->url }}" class="noir-wc-cart mo-press" data-variant-picker data-product-id="{{ $card->id }}" role="button" aria-haspopup="dialog" aria-label="{{ __st('catalog.card.choose_options', ['name' => $card->name]) }}"><span class="nz-ico nz-ico-card-cart" aria-hidden="true"></span></a>
        @elseif (! $card->inStock)
            <button type="button" class="noir-wc-cart" disabled aria-disabled="true" title="{{ __st('catalog.card.out_of_stock') }}" aria-label="{{ __st('catalog.card.out_of_stock') }}: {{ $card->name }}"><span class="nz-ico nz-ico-card-cart" aria-hidden="true"></span></button>
        @else
            <button type="button" class="noir-wc-cart mo-press" data-add-to-cart data-product-id="{{ $card->id }}" data-state="idle" aria-label="{{ __st('catalog.card.add_to_cart', ['name' => $card->name]) }}">
                <span class="mo-state mo-state-idle"><span class="nz-ico nz-ico-card-cart" aria-hidden="true"></span></span>
                <span class="mo-state mo-state-loading"><x-ui::icon name="refresh" :size="20" class="mo-spin" /></span>
                <span class="mo-state mo-state-done"><x-ui::icon name="check" :size="22" /></span>
            </button>
        @endif
        {{-- Platform label of the product (decision #175). --}}
        @if ($card->inStock)<x-sf::product-label :label="$card->label()" />@endif
    </div>
    <div class="noir-wc-body">
        <div class="noir-wc-head">
            <div class="noir-wc-row">
                <a href="{{ $card->url }}" class="noir-wc-name sf-card-link" dir="auto" title="{{ $card->name }}">{{ $card->name }}</a>
                @if ($card->weight)<span class="noir-wc-weight" dir="ltr">{{ $card->weight }}</span>@endif
            </div>
            @if ($card->summary)<p class="noir-wc-summary" dir="auto">{{ $card->summary }}</p>@endif
        </div>
        @if ($bar && $barPercent !== null)
            <div class="noir-wc-progress">
                <span class="noir-wc-bar" data-progress="{{ $barPercent }}" style="--p: {{ $barPercent }}%" aria-hidden="true"><span></span></span>
                @if ($card->soldCount > 0)<span class="noir-wc-bar-note">{{ __st('elora.card.sold_count', ['count' => $card->soldCount]) }}</span>@endif
            </div>
        @endif
        <div class="noir-wc-meta">
            <div class="noir-wc-rating">
                <x-sf::stars :rating="$card->rating" :size="12" class="v1-stars" />
                <span>{{ $card->reviewCount > 0 ? number_format($card->rating, 1).' (+'.$card->reviewCount.')' : __st('elora.card.no_reviews') }}</span>
            </div>
            <p class="noir-wc-prices">
                <span class="noir-wc-price"><span class="sr-only">{{ __st('catalog.card.now') }}</span>{{ $card->price }}</span>
                @if ($card->compare)<span class="noir-wc-compare"><span class="sr-only">{{ __st('catalog.card.was') }}</span>{{ $card->compare }}</span>@endif
                @if ($card->discount)<span class="noir-wc-off">{{ __st('elora.card.off', ['percent' => $card->discount]) }}</span>@endif
            </p>
        </div>
        <p class="noir-wc-line">
            @if ($low)
                <span class="noir-wc-low"><span class="nz-ico nz-ico-cart-x" aria-hidden="true"></span>{{ __st('elora.card.only_left', ['count' => $low]) }}</span>
            @elseif ($card->inStock && $delivery)
                <span class="noir-wc-delivery"><span class="nz-ico nz-ico-truck" aria-hidden="true"></span>{{ __st('elora.card.delivered_by', ['date' => $delivery]) }}</span>
            @endif
        </p>
    </div>
</article>
