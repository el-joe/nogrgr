{{--
    Souqify cart body (Figma 1:75039 left column / m 1:76392; empty 137:112552 / m(ar) 137:112713):
    free-shipping bar (spans both columns on desktop), guest sign-in prompt, select all + "Remove
    selected" (tablet up, as Elora), the line cards; on phones the sticky "Check out" bar with the
    quick-add quantity stepper. Re-rendered by `storefront.cart.fragment` after every Store API
    mutation (commerce/cart-page.js) — same hooks as x-sf::cart.body. data-free-open (threshold not
    reached) shows the orange "Get Free Shipping" band of the rails.
--}}
@props(['cart'])
@use('App\Modules\Storefront\Services\Checkout\StorefrontCart')
@php
    $lines = $cart['lines'];
    $free = $cart['free_shipping'];
    $blocked = StorefrontCart::blocked($cart);
    $saved = StorefrontCart::positive($cart['totals']['flash_discount']) ? $cart['totals']['flash_discount'] : null;
    $favorites = Route::has('storefront.favorites') ? route('storefront.favorites') : null;
@endphp
<div class="grid gap-4 lg:gap-6" data-cart-body data-items-count="{{ $cart['items_count'] }}" @if ($lines !== [] && $free !== null && ! $free['reached']) data-free-open @endif>
    @if ($lines === [])
        <div class="sq-empty min-h-[40vh] content-center" data-reveal="fade-up">
            <span class="sq-empty-icon"><x-ui::icon name="cart" :size="44" /></span>
            <h2>{{ __st('souqify_pages.cart.empty_title') }}</h2>
            <p>{{ __st('souqify_pages.cart.empty_body') }}</p>
            <div class="mt-2 flex flex-wrap justify-center gap-3">
                <a href="{{ route('storefront.home') }}" class="sq-btn sq-btn-primary mo-press rounded-full px-6">{{ __st('souqify_pages.cart.start_shopping') }}</a>
                @if ($favorites)
                    <a href="{{ $favorites }}" class="sq-btn sq-btn-outline mo-press rounded-full px-6">{{ __st('souqify_pages.cart.view_favorites') }}</a>
                @endif
            </div>
        </div>
    @else
        <x-sf::souqify.inner.cart.progress :free="$free" :shipping="$cart['shipping']" class="sqk-ship-wide" />

        @guest('customer')
            @if (Route::has('storefront.account.login'))
                <a href="{{ route('storefront.account.login', ['redirect' => '/cart']) }}" class="flex items-center gap-3 rounded-xl bg-white px-4 py-3 text-sm text-sq-ink transition-shadow hover:shadow-md"><x-ui::icon name="user" :size="18" class="text-sq-primary" />{{ __st('souqify_pages.cart.login_prompt') }}<x-ui::icon name="chevron-right" :size="16" class="ms-auto rtl:-scale-x-100" /></a>
            @endif
        @endguest

        <div class="grid gap-3" data-cart-selection="any">
            <div class="sqk-selhead">
                <label class="inline-flex min-h-8 items-center gap-3">
                    <input type="checkbox" class="sqk-check" checked data-cart-select-all>
                    <span>{{ __st('cart.select_all') }} (<span data-cart-total-count>{{ count($lines) }}</span>)</span>
                </label>
                <button type="button" class="hidden min-h-8 items-center gap-1.5 text-xs text-sf-danger hover:underline [[data-has-selection]_&]:inline-flex" data-cart-remove-selected data-confirm-title="{{ __st('souqify_pages.cart.remove_selected_title') }}" data-confirm-text="{{ __st('souqify_pages.cart.remove_selected_body') }}" data-confirm-button="{{ __st('cart.remove_selected') }}">
                    <span class="sqk-ico sqk-ico-trash" aria-hidden="true"></span>{{ __st('cart.remove_selected') }}
                </button>
            </div>
            <ul class="grid gap-3 lg:gap-6" role="list" data-cart-lines>
                @foreach ($lines as $line)
                    <x-sf::souqify.inner.cart.line :line="$line" />
                @endforeach
            </ul>
        </div>

        @if ($blocked)
            <x-sf::alert tone="danger">{{ __st('cart.cannot_checkout') }}</x-sf::alert>
        @endif

        {{-- Phone bar (m 1:76392): "Check out" with the total + the quantity of the next quick add. --}}
        <div class="sf-bar sqk-bar lg:hidden" data-sqp-cartbar>
            @if ($saved)
                <span class="sqk-save">{{ __st('souqify_pages.cart.you_save', ['amount' => StorefrontCart::price($saved)]) }}</span>
            @endif
            <a href="{{ route('storefront.checkout') }}" @class(['sqk-bar-go mo-press', 'pointer-events-none opacity-50' => $blocked]) @if ($blocked) aria-disabled="true" tabindex="-1" @endif data-cart-checkout>{{ __st('souqify_pages.cart.check_out') }}<span class="sqk-bar-total" data-cart-total>{{ StorefrontCart::price($cart['totals']['grand_total']) }}</span></a>
            <div class="sqp-qty" role="group" aria-label="{{ __st('product.qty') }}" data-sq-qty-mirror data-max="10">
                <button type="button" data-step="-1" aria-label="{{ __st('souqify_pages.listing.qty_less') }}" disabled><span class="sqk-ico sqk-ico-minus" aria-hidden="true"></span></button>
                <input type="text" value="1" readonly data-qty aria-label="{{ __st('product.qty') }}">
                <button type="button" data-step="1" aria-label="{{ __st('souqify_pages.listing.qty_more') }}"><span class="sqk-ico sqk-ico-plus" aria-hidden="true"></span></button>
            </div>
        </div>
    @endif
</div>
