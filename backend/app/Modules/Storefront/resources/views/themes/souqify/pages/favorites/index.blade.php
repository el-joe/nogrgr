{{--
    Souqify favorites (Figma 1:75718 / m 1:76864), one view for all six variants: breadcrumbs,
    "My Favorite" + "Search in Favorites…" pill (filters in place, `q` server-side too), the
    Souqify deal cards (listing-card: add to cart / variant picker) whose heart removes the
    product (storefront.favorites.toggle, card leaves), the no-match and the empty state.
    Inputs as the Ecommet view: $cards (ProductCardData), $total, $search, $seo.
--}}
<x-sf::layout :title="__st('souqify_pages.favorites.title')" :mobile-title="__st('souqify_pages.favorites.title_mobile')" nav="favorites" page="wishlist" :seo="$seo">
    <div class="sq-wrap sqa" data-sf-account>
        <x-sf::souqify.inner.account.head :title="__st('souqify_pages.favorites.title')" :current="__st('shell.favorite')">
            @if ($total > 0)
                <form method="GET" action="{{ route('storefront.favorites') }}" role="search" class="sqa-search" data-filter-search="wishlist">
                    <label for="sq-wishlist-q" class="sr-only">{{ __st('souqify_pages.favorites.search') }}</label>
                    <input id="sq-wishlist-q" type="search" name="q" value="{{ $search }}" maxlength="100" placeholder="{{ __st('souqify_pages.favorites.search') }}" autocomplete="off">
                    <button type="submit" aria-label="{{ __st('souqify_pages.favorites.search') }}"><span class="sqa-ico sqa-ico-search" aria-hidden="true"></span></button>
                </form>
            @endif
        </x-sf::souqify.inner.account.head>

        <div>
            <div class="sqa-favs" data-filter-list="wishlist" data-reveal-stagger>
                @foreach ($cards as $card)
                    <div class="sqa-fav" data-reveal="fade-up" data-filter-item data-filter-text="{{ \Illuminate\Support\Str::lower($card->name) }}" data-wishlist-card>
                        @include('storefront::themes.souqify.partials.listing-card', ['card' => $card, 'tag' => null, 'rank' => null, 'delivery' => null, 'eager' => $loop->index < 4, 'removable' => true])
                    </div>
                @endforeach
            </div>

            @if ($total > 0)
                <div class="sq-empty" data-filter-empty data-filter-term-title="{{ __st('account.wishlist.no_results', ['term' => ':term']) }}" @if ($cards !== []) hidden @endif>
                    <span class="sq-empty-icon"><x-ui::icon name="search" :size="40" /></span>
                    <p>{{ __st('account.wishlist.no_results', ['term' => $search ?? '']) }}</p>
                </div>
            @endif
            <div class="sq-empty sqa-empty" data-wishlist-empty @if ($total > 0) hidden @endif data-reveal="fade-up">
                <span class="sq-empty-icon"><x-ui::icon name="heart" :size="44" /></span>
                <h2>{{ __st('souqify_pages.favorites.empty_title') }}</h2>
                <p>{{ __st('souqify_pages.favorites.empty_body') }}</p>
                <a href="{{ route('storefront.home') }}" class="sqa-btn sqa-btn-primary mo-press">{{ __st('souqify_pages.cart.continue') }}<span class="sqa-ico sqa-ico-arrow rtl:-scale-x-100" aria-hidden="true"></span></a>
            </div>
        </div>
    </div>
    <x-sf::variant-picker theme="elora" />
</x-sf::layout>
