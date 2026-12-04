{{--
    Elora product card (Figma "Elora Variants" card 1:26741 / mobile card 1:26858).
      variant="card"  vertical: 210×183 image (badge tag top-end, heart top-start, cart button
                      bottom-end), name + weight, rating, price + struck compare + "% Off",
                      stock line.
      variant="wide"  horizontal (Trending / New In wide cards): image 192 at the start, the
                      text at the end with a sold-progress bar.
    Colours follow the variant tokens (--elo-price, --elo-weight, --elo-tag-bg). Same JS hooks
    as every card: [data-add-to-cart] (fly-to-cart), [data-favorite] (heart burst), the
    hover image cross-fade (mo-card / data-hover-image). :badges="false" drops the corner label
    (badge / rank tag) and keeps the heart, cart, prices and discount text.
--}}
@props(['card', 'variant' => 'card', 'eager' => false, 'rank' => null, 'badges' => true, 'v2' => false, 'delivery' => null])
@php
    $cardTheme = app(\App\Modules\Storefront\Services\StorefrontContext::class)->theme();
@endphp
{{-- The Essence card (Figma 1:20600) on every page of every Elora variant, home rails
     included, so the image box (100% width, object-contain) is identical everywhere
     (decision #141). Only the horizontal "wide" layout keeps its own markup. --}}
@if ($variant !== 'wide' && $cardTheme->isElora())
    <x-sf::elora.v1.card :card="$card" size="grid" :eager="$eager" :badges="$badges" {{ $attributes }} />
@else
@php
    /** @var \App\Modules\Storefront\DTOs\Catalog\ProductCardData $card */
    $wide = $variant === 'wide';
    $favoriteUrl = Route::has('storefront.favorites.toggle') ? route('storefront.favorites.toggle') : null;
    $low = $card->lowStock();
    $sold = $card->flash !== null ? $card->flashProgress() : null;
    $tag = $badges ? ($card->badge ?? ($rank ? __st('catalog.card.rank', ['rank' => $rank]) : null)) : null;
@endphp
<article {{ $attributes->class(['elo-card mo-card', 'elo-card-wide' => $wide, 'elo-card-v2' => $wide && $v2]) }} data-product="{{ $card->id }}">
    <div class="elo-card-media mo-card-media">
        @if ($card->image)
            <img src="{{ $card->image }}" @if ($cardSrcset = \App\Shared\Media\ImageVariant::cardSrcset($card->image)) srcset="{{ $cardSrcset }}" sizes="auto, (min-width: 1024px) 400px, 100vw" @endif alt="{{ $card->name }}" width="210" height="183" class="size-full object-contain bg-media" loading="{{ $eager ? 'eager' : 'lazy' }}" @if ($eager) fetchpriority="high" @endif decoding="async" data-fly-image>
            @if ($card->image2)
                <img src="{{ $card->image2 }}" @if ($cardSrcset = \App\Shared\Media\ImageVariant::cardSrcset($card->image2)) srcset="{{ $cardSrcset }}" sizes="auto, (min-width: 1024px) 400px, 100vw" @endif alt="" width="210" height="183" loading="lazy" decoding="async" aria-hidden="true" data-hover-image>
            @endif
        @else
            <span @class(['grid w-full place-items-center text-sf-muted', 'size-full' => $wide, 'aspect-square' => ! $wide]) data-fly-image><x-ui::icon name="image" :size="40" /></span>
        @endif
        @if ($wide && $v2)
            <span class="elo-card-tag elo-card-tag-v2 elo-v2-only" dir="auto">{{ __st('elora.card.trending_now') }}</span>
        @endif
        @if ($wide && $sold !== null)
            <span @class(['elo-card-sold', 'elo-v2-hide' => $v2])>{{ __st('elora.card.sold_percent', ['percent' => $sold]) }}</span>
        @elseif ($tag)
            <span @class(['elo-card-tag', 'elo-v2-hide' => $v2]) data-badge="{{ $card->badgeType }}" dir="auto" title="{{ $tag }}">{{ $tag }}</span>
        @endif
        @if ($favoriteUrl)
            <button type="button" class="elo-card-heart" data-favorite data-favorite-url="{{ $favoriteUrl }}" data-product-id="{{ $card->id }}" aria-pressed="{{ $card->favorited ? 'true' : 'false' }}" aria-label="{{ __st('elora.card.favorite', ['name' => $card->name]) }}">
                <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true"><path class="mo-heart-fill" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" d="M12.6 20.3a1.3 1.3 0 0 1-1.2 0C8.7 18.9 3 15.3 3 9.6A4.9 4.9 0 0 1 7.9 4.7c1.7 0 3.2.8 4.1 2.1a4.9 4.9 0 0 1 4.1-2.1A4.9 4.9 0 0 1 21 9.6c0 5.7-5.7 9.3-8.4 10.7Z"/></svg>
            </button>
        @endif
        <x-sf::elora.card-cart :card="$card" :class="$v2 ? 'elo-v2-hide' : ''" />
        {{-- Platform label of the product (decision #175). --}}
        @if ($card->inStock)<x-sf::product-label :label="$card->label()" />@endif
        @unless ($card->inStock)
            <span class="absolute inset-x-0 bottom-0 bg-black/70 py-1 text-center text-xs text-white">{{ __st('catalog.card.out_of_stock') }}</span>
        @endunless
    </div>
    <div class="elo-card-body">
        <div class="elo-card-group grid min-w-0 gap-1">
            <div class="elo-card-head flex min-w-0 items-center justify-between gap-2">
                <a href="{{ $card->url }}" class="elo-card-name sf-card-link" title="{{ $card->name }}">{{ $card->name }}</a>
                @if ($card->weight)<span class="elo-card-weight">{{ $card->weight }}</span>@endif
            </div>
        </div>
        @if ($v2 && filled($card->summary))
            <p class="elo-card-desc elo-v2-only">{{ $card->summary }}</p>
        @endif
        @if ($wide && $sold !== null)
            <div @class(['grid gap-1', 'elo-v2-hide' => $v2])>
                <span class="elo-card-bar" data-progress="{{ $sold }}" aria-hidden="true"><span class="w-[var(--p,0%)]"></span></span>
                @if ($card->soldCount > 0)<span class="text-xs text-elo-primary">{{ __st('elora.card.sold_count', ['count' => $card->soldCount]) }}</span>@endif
            </div>
        @endif
        <div class="elo-card-group grid gap-1">
            <div class="elo-card-rate flex items-center gap-2">
                <x-sf::stars :rating="$card->rating" :size="12" />
                <span @class(['text-xs tracking-[0.5px] text-[#adadad]', 'max-lg:sr-only' => $card->reviewCount === 0])>{{ $card->reviewCount > 0 ? number_format($card->rating, 1).' (+'.$card->reviewCount.')' : __st('elora.card.no_reviews') }}</span>
            </div>
            <p class="elo-card-pricerow flex flex-wrap items-end gap-x-2 whitespace-nowrap">
                <span class="elo-card-price"><span class="sr-only">{{ __st('catalog.card.now') }}</span>{{ $card->price }}</span>
                @if ($card->compare)<span class="elo-card-compare text-sm font-light text-[#adadad] line-through"><span class="sr-only">{{ __st('catalog.card.was') }}</span>{{ $card->compare }}</span>@endif
                @if ($card->discount)<span @class(['text-xs text-[#ff3b30]', 'elo-v2-hide' => $v2])>{{ __st('elora.card.off', ['percent' => $card->discount]) }}</span>@endif
                @if ($v2)<x-sf::elora.card-cart :card="$card" class="elo-card-cart-v2 elo-v2-only" />@endif
            </p>
        </div>
        @if ($v2 && $delivery)<p class="elo-card-delivery elo-v2-only">{{ __st('elora.card.delivered_by', ['date' => $delivery]) }}</p>@endif
        @if ($low)
            <p @class(['flex items-center gap-1.5 text-xs font-medium text-[#ff3b30]', 'elo-v2-hide' => $v2])><x-ui::icon name="cart" :size="16" />{{ __st('elora.card.only_left', ['count' => $low]) }}</p>
        @elseif ($card->starSeller)
            <p @class(['flex items-center gap-1.5 text-xs font-medium text-[#2aaf2f]', 'elo-v2-hide' => $v2])><x-ui::icon name="award" :size="16" />{{ __st('catalog.card.star_seller') }}</p>
        @endif
    </div>
</article>
@endif
