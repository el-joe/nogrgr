{{--
    Souqify cart line (Figma 1:75060 desktop / m 1:76392): white card with select box (tablet up,
    the Elora cart selection), square photo (100% x 100%, #144), name, variant, weight, − n +
    stepper (minus disabled at 1), accent price with the struck subtotal and "Remove" (icon only
    on phones). Swipe toward the inline-start edge removes it on touch with an undo toast
    (core/motion/swipe-remove.js); "Remove" does the same for mouse / keyboard. Same hooks as
    x-sf::cart.line (commerce/lines.js). $line = Store API line.
--}}
@props(['line'])
@use('App\Modules\Storefront\Services\Checkout\StorefrontCart')
@use('App\Modules\Storefront\Services\Catalog\ProductCards')
@php
    $url = route('storefront.product', ['product' => $line['store_product_id']]);
    $discounted = StorefrontCart::positive($line['discount']);
    $issue = $line['issue'] !== null;
    $qty = (int) $line['quantity'];
    $weight = ($line['weight_grams'] ?? 0) > 0 ? ProductCards::weight((int) $line['weight_grams']) : null;
    $removeLabel = __st('cart.remove_item', ['name' => $line['name']]);
@endphp
<li class="relative overflow-hidden rounded-xl" data-swipe-remove data-remove-label="{{ $line['name'] }}" data-cart-line="{{ $line['id'] }}" data-product-id="{{ $line['store_product_id'] }}" data-variant-id="{{ $line['variant_id'] }}" data-quantity="{{ $qty }}">
    <div class="mo-swipe-bg" aria-hidden="true"><span class="sqk-ico sqk-ico-trash"></span></div>
    <div class="sqk-line" data-swipe-content>
        <input type="checkbox" class="sqk-check max-md:!hidden" checked data-cart-select aria-label="{{ __st('cart.select_item', ['name' => $line['name']]) }}">
        <a href="{{ $url }}" class="sqk-photo" tabindex="-1">
            @if ($line['image_url'])
                <img src="{{ $line['image_url'] }}" alt="" width="160" height="160" loading="lazy" decoding="async">
            @else
                <x-ui::icon name="image" :size="28" class="text-sq-line" />
            @endif
            @if ($line['flash_sale'])
                <span class="sqk-flash">{{ __st('cart.off', ['percent' => $line['flash_sale']['percentage']]) }}</span>
            @endif
        </a>
        <div class="sqk-main">
            <div class="sqk-top">
                <div class="sqk-info">
                    <a href="{{ $url }}" class="sqk-name" dir="auto" title="{{ $line['name'] }}">{{ $line['name'] }}</a>
                    @if ($line['variant'])
                        <p class="sqk-variant" dir="auto">{{ $line['variant'] }}</p>
                    @endif
                </div>
                @unless ($issue)
                    <p class="sqk-prices">
                        <span class="sqk-price">{{ StorefrontCart::price($line['total']) }}</span>
                        @if ($discounted)
                            <del>{{ StorefrontCart::price($line['subtotal']) }}</del>
                        @endif
                    </p>
                @endunless
            </div>
            @if ($weight)
                <p class="sqk-weight" dir="ltr">{{ $weight }}</p>
            @endif
            @if ($issue)
                <p class="flex items-center gap-1.5 text-xs text-sf-danger" role="status"><x-ui::icon name="info" :size="14" class="shrink-0" />{{ $line['message'] }}</p>
            @endif
            <div class="sqk-bottom">
                <div class="sqk-stepper" data-sq-stepper>
                    <button type="button" data-sq-step="-1" aria-label="{{ __st('souqify_pages.cart.decrease') }}" @disabled($qty <= 1)><span class="sqk-ico sqk-ico-minus" aria-hidden="true"></span></button>
                    <label class="sr-only" for="sq-qty-{{ $line['id'] }}">{{ __st('cart.quantity_for', ['name' => $line['name']]) }}</label>
                    <input id="sq-qty-{{ $line['id'] }}" type="number" inputmode="numeric" min="1" max="99" value="{{ $qty }}" readonly data-cart-qty>
                    <button type="button" data-sq-step="1" aria-label="{{ __st('souqify_pages.cart.increase') }}" @disabled($qty >= 99)><span class="sqk-ico sqk-ico-plus" aria-hidden="true"></span></button>
                </div>
                <button type="button" class="sqk-remove mo-press" data-swipe-remove-button aria-label="{{ $removeLabel }}"><span class="sqk-ico sqk-ico-trash" aria-hidden="true"></span><span class="max-lg:hidden">{{ __st('souqify_pages.cart.remove') }}</span></button>
            </div>
        </div>
    </div>
</li>
