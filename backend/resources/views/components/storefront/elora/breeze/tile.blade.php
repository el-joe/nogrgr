{{--
    Elora Breeze flash tile (Figma 1:28214 / m 1:25565): white card, photo with the accent "-N%" tag
    (start top) and the round heart (end top), then name + accent price with the struck compare price.
    Photo = 100% of the tile width, contained. Hooks: [data-favorite] (heart burst), [data-fly-image].
--}}
@props(['card', 'lazy' => true])
@php
    /** @var \App\Modules\Storefront\DTOs\Catalog\ProductCardData $card */
    $favoriteUrl = Route::has('storefront.favorites.toggle') ? route('storefront.favorites.toggle') : null;
@endphp
<article {{ $attributes->class(['brz-tile mo-card']) }} data-product="{{ $card->id }}">
    <div class="brz-tile-media mo-card-media">
        <a href="{{ $card->url }}" class="brz-tile-photo" tabindex="-1" aria-hidden="true">
            @if ($card->image)
                <img src="{{ $card->image }}" @if ($cardSrcset = \App\Shared\Media\ImageVariant::cardSrcset($card->image)) srcset="{{ $cardSrcset }}" sizes="auto, (min-width: 1024px) 400px, 100vw" @endif alt="" width="272" height="362" class="brz-tile-img" loading="lazy" decoding="async" data-fly-image>
                @if ($card->image2)
                    <img src="{{ $card->image2 }}" @if ($cardSrcset = \App\Shared\Media\ImageVariant::cardSrcset($card->image2)) srcset="{{ $cardSrcset }}" sizes="auto, (min-width: 1024px) 400px, 100vw" @endif alt="" width="272" height="362" loading="lazy" decoding="async" aria-hidden="true" data-hover-image>
                @endif
            @else
                <span class="grid size-full place-items-center text-sf-muted" data-fly-image><x-ui::icon name="image" :size="40" /></span>
            @endif
        </a>
        @if ($card->discount)<span class="brz-tile-off" data-shimmer>-{{ $card->discount }}%</span>@endif
        @if ($card->inStock)<x-sf::product-label :label="$card->label()" />@endif
        @if ($favoriteUrl)
            <button type="button" class="brz-tile-heart" data-favorite data-favorite-url="{{ $favoriteUrl }}" data-product-id="{{ $card->id }}" aria-pressed="{{ $card->favorited ? 'true' : 'false' }}" aria-label="{{ __st('elora.card.favorite', ['name' => $card->name]) }}">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path class="mo-heart-fill" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M12.2631 20.2215C11.9327 20.3381 11.3886 20.3381 11.0582 20.2215C8.2402 19.2595 1.94344 15.2463 1.94344 8.44423C1.94344 5.44161 4.36303 3.01231 7.34621 3.01231C9.11474 3.01231 10.6792 3.86743 11.6607 5.18897C12.6421 3.86743 14.2163 3.01231 15.9751 3.01231C18.9583 3.01231 21.3779 5.44161 21.3779 8.44423C21.3779 15.2463 15.0811 19.2595 12.2631 20.2215Z"/></svg>
            </button>
        @endif
    </div>
    <div class="brz-tile-body">
        <a href="{{ $card->url }}" class="brz-tile-name sf-card-link" dir="auto" title="{{ $card->name }}">{{ $card->name }}</a>
        <p class="brz-tile-prices">
            <span class="brz-tile-price"><span class="sr-only">{{ __st('catalog.card.now') }}</span>{{ $card->price }}</span>
            @if ($card->compare)<span class="brz-tile-compare"><span class="sr-only">{{ __st('catalog.card.was') }}</span>{{ $card->compare }}</span>@endif
        </p>
    </div>
</article>
