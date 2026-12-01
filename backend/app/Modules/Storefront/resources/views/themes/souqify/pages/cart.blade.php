{{--
    Souqify cart (Figma 1:75039 / m 1:76392; empty 137:112552 / m(ar) 137:112713): free-shipping
    bar across both columns, line cards + "Order Summary" card (tablet up, as the Elora cart),
    then the rails (inner/cart/rails). Same logic and actions as the Elora cart.
    Inputs: $cart (Store API cart payload), $rails (HomeService::cartRails), $seo. Body, summary
    and rails are swapped in by commerce/cart-page.js after each Store API mutation.
--}}
<x-sf::layout :seo="$seo" :title="__st('cart.title')" :mobile-title="__st('souqify_pages.cart.my_cart')" nav="cart" page="cart">
    {{-- data-cart-scope: rail "add to cart" uses the quantity of the phone bar. --}}
    <div class="sqk" data-cart-scope>
        <div class="sq-wrap sqk-wrap" data-cart-page data-fragment-url="{{ route('storefront.cart.fragment') }}">
            <nav aria-label="{{ __st('shell.breadcrumb') }}" class="mb-5 hidden lg:block">
                <ol class="sq-crumbs">
                    <li class="inline-flex items-center gap-1.5"><a href="{{ route('storefront.home') }}">{{ __st('cart.home') }}</a><x-ui::icon name="chevron-right" :size="12" class="rtl:-scale-x-100" /></li>
                    <li><span aria-current="page">{{ __st('souqify_pages.cart.my_cart') }}</span></li>
                </ol>
            </nav>
            <h1 class="sr-only">{{ __st('souqify_pages.cart.my_cart') }}</h1>

            <div class="sqk-grid">
                <div class="min-w-0" data-cart-region aria-live="polite" aria-busy="false">
                    <x-sf::souqify.inner.cart.body :cart="$cart" />
                </div>

                <aside class="sqk-aside" aria-label="{{ __st('cart.summary') }}" data-cart-summary-region>
                    <x-sf::souqify.inner.cart.summary :cart="$cart" />
                </aside>
            </div>
        </div>

        {{-- Re-rendered by `storefront.cart.fragment` when the products in the cart change. --}}
        <div class="sqk-below" data-cart-rails data-rails-key="{{ collect($cart['lines'])->pluck('store_product_id')->unique()->sort()->implode(',') }}">
            <x-sf::souqify.inner.cart.rails :rails="$rails" />
        </div>
    </div>
    {{-- The shared option picker for cards of products with variants. --}}
    <x-sf::variant-picker theme="elora" />
</x-sf::layout>
