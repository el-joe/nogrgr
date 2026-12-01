{{--
    Souqify "Order Summary" card (Figma 1:75132): Subtotal, item discount, shipping estimate,
    coupon discount, big accent Total (+ the USD charge when another currency is shown), "Have a
    promo code?" field + Apply, "Proceed to Checkout", secure-checkout line, Free delivery /
    returns mini cards and the enabled payment badges. Re-rendered by `storefront.cart.fragment`.
--}}
@props(['cart'])
@use('App\Modules\Storefront\Services\Checkout\StorefrontCart')
@php
    $totals = $cart['totals'];
    $empty = $cart['lines'] === [];
    $coupon = $cart['coupon'];
    $shipping = $cart['shipping'];
    $blocked = StorefrontCart::blocked($cart);
    $usd = $empty ? null : StorefrontCart::usdCharge($totals['grand_total']);
    $badges = app(\App\Modules\Storefront\Services\Catalog\StorefrontShell::class)->paymentBadges(wallets: true);
@endphp
<div class="sqk-summary" data-cart-summary>
    <h2>{{ __st('souqify_pages.cart.order_summary') }}</h2>
    <dl class="sqk-rows">
        <div><dt>{{ __st('souqify_pages.cart.subtotal') }}</dt><dd>{{ StorefrontCart::price($totals['subtotal']) }}</dd></div>
        @if (StorefrontCart::positive($totals['flash_discount']))
            <div><dt>{{ __st('cart.item_discount') }}</dt><dd class="text-sq-green">-{{ StorefrontCart::price($totals['flash_discount']) }}</dd></div>
        @endif
        @if ($shipping['available'] && ! $empty)
            <div><dt>{{ __st('souqify_pages.cart.shipping_estimate') }}</dt><dd>{{ $shipping['free'] ? __st('checkout.free') : StorefrontCart::price($totals['shipping']) }}</dd></div>
        @elseif (! $empty && $shipping['reason'] === 'no_band')
            <div class="text-sm text-sf-danger" data-shipping-unavailable>{{ $shipping['message'] }}</div>
        @endif
        @if ($coupon && $coupon['applied'] && StorefrontCart::positive($totals['coupon_discount']))
            <div><dt>{{ __st('cart.coupon_discount', ['code' => $coupon['code']]) }}</dt><dd class="text-sq-green">-{{ StorefrontCart::price($totals['coupon_discount']) }}</dd></div>
        @endif
        <div class="sqk-total"><dt>{{ __st('cart.total') }}</dt><dd data-cart-total>{{ StorefrontCart::price($totals['grand_total']) }}</dd></div>
    </dl>
    @if ($usd)
        <p class="-mt-4 text-end text-xs text-sf-muted">{{ $usd }}</p>
    @endif
    @unless ($empty)
        <div class="grid gap-2">
            <p class="sqk-promo">{{ __st('souqify_pages.cart.promo_question') }}</p>
            <x-sf::souqify.inner.coupon :coupon="$coupon" class="sqk-coupon" />
        </div>
    @endunless
    <div class="grid gap-3">
        @if ($empty)
            <a href="{{ route('storefront.home') }}" class="sqk-go mo-press">{{ __st('souqify_pages.cart.start_shopping') }}</a>
        @else
            <a href="{{ route('storefront.checkout') }}" @class(['sqk-go mo-press', 'pointer-events-none opacity-50' => $blocked]) @if ($blocked) aria-disabled="true" tabindex="-1" @endif data-cart-checkout><span class="sqk-ico sqk-ico-checkout" aria-hidden="true"></span>{{ __st('souqify_pages.cart.proceed') }}</a>
            <p class="sqk-secure">{{ __st('souqify_pages.cart.secure_line') }} • {{ __st('souqify_pages.product.easy_returns') }}</p>
        @endif
    </div>
    <div class="grid grid-cols-2 gap-4">
        <div class="sqk-trust"><span class="sqk-ico sqk-ico-delivery rtl:-scale-x-100" aria-hidden="true"></span><strong>{{ __st('souqify_pages.product.free_delivery') }}</strong><span>{{ __st('cart.trust.guarantee.credit') }}</span></div>
        <div class="sqk-trust"><span class="sqk-ico sqk-ico-shield" aria-hidden="true"></span><strong>{{ __st('souqify_pages.product.easy_returns') }}</strong><span>{{ __st('cart.trust.guarantee.damaged') }}</span></div>
    </div>
    @if ($badges)
        <ul class="flex flex-wrap items-center justify-center gap-4" role="list" aria-label="{{ __st('souqify_pages.cart.payment_methods') }}">
            @foreach ($badges as $badge)
                <li title="{{ __st('shell.payments.'.$badge) }}">
                    @if (in_array($badge, ['visa', 'mastercard', 'applepay', 'fawry'], true))
                        <img src="{{ \Illuminate\Support\Facades\Vite::asset('resources/images/payments/'.$badge.'.avif') }}" alt="{{ __st('shell.payments.'.$badge) }}" width="40" height="27" class="h-[27px] w-auto object-contain" loading="lazy" decoding="async">
                    @else
                        <span class="sq-pay-chip">{{ __st('shell.payments.'.$badge) }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</div>
