{{--
    Souqify checkout (Figma 1:75299 / m 1:76569; address modal 1:76266, phones 1:80503).
    One template for the six variants (variant tokens). Same inputs, logic and hooks as the
    Elora checkout (CheckoutPage::data, commerce/checkout.js): the Souqify address step with
    the payment section in its slot; the right card = summary, pay button, powered-by and
    trust cards. Phones: own header (back, search, favorites, share) and a fixed pay bar.
--}}
@use('App\Modules\Storefront\Services\Checkout\StorefrontCart')
@php
    $urls = [
        'list' => route('storefront.account.addresses.list'),
        'store' => route('storefront.account.addresses.store'),
        'update' => route('storefront.account.addresses.update', ['address' => '__ID__']),
        'destroy' => route('storefront.account.addresses.destroy', ['address' => '__ID__']),
        'cities' => route('storefront.geo.cities', ['country' => '__COUNTRY__']),
        'reverse' => route('storefront.geo.reverse'),
        'ip' => route('storefront.geo.ip'),
    ];
    $payTotal = StorefrontCart::price($cart['totals']['grand_total']);
    $payBlocked = ($addresses === []) || ($shipping['state'] ?? 'ok') !== 'ok' || $gateways === [];
    $storeName = \App\Modules\Storefront\Support\StorefrontTheme::storeName();
    $termsUrl = Route::has('storefront.pages.show') ? route('storefront.pages.show', ['slug' => \App\Modules\Storefront\Enums\SystemStorePage::Terms->value]) : null;
    $privacyUrl = Route::has('storefront.pages.show') ? route('storefront.pages.show', ['slug' => \App\Modules\Storefront\Enums\SystemStorePage::Privacy->value]) : null;
    $config = [
        'fragment' => route('storefront.checkout.fragment'),
        'place' => route('store-api.v1.checkout.place'),
        'start' => route('store-api.v1.payments.start', ['order' => '__ORDER__']),
        'pay' => route('storefront.checkout.pay', ['order' => '__ORDER__']),
        'return' => url('/checkout/payment/__GATEWAY__/__ORDER__'),
        'coupon' => route('store-api.v1.cart.coupon.apply'),
        'cart' => route('storefront.cart'),
        'currency' => app(\App\Modules\Storefront\Services\StorefrontContext::class)->currencyCode(),
        'block' => $block,
        'delivery_notice' => $deliveryNotice ?? null,
        'messages' => [
            'pay' => __st('checkout.pay_total', ['total' => '__TOTAL__']),
            'processing' => __st('checkout.processing'),
            'select_method' => __st('checkout.payment.select'),
            'card_error' => __st('checkout.card.error'),
            'unavailable_items' => __st('checkout.reasons.unavailable_items'),
            'coupon_invalid' => __st('checkout.reasons.coupon_invalid'),
            'store_order_limit' => __st('checkout.reasons.store_order_limit'),
            'empty_cart' => __st('checkout.reasons.empty_cart'),
            'gateway_blocked_title' => __st('checkout.toasts.gateway_blocked_title'),
            'gateway_blocked' => __st('checkout.toasts.gateway_blocked'),
            'failed_title' => __st('checkout.toasts.failed_title'),
            'failed' => __st('checkout.toasts.failed'),
        ],
    ];
    $selectedAddressId = $options['shipping_address_id'] ?? null;
@endphp
<x-sf::layout :seo="$seo" :title="__st('checkout.title')" page="checkout">
    {{-- Phone bar of the frame (m 1:76842), the product page's: back, search, favorites, share. --}}
    <div class="sqp-mbar sqc-mbar lg:hidden">
        <a href="{{ route('storefront.cart') }}" class="sqp-round mo-press" aria-label="{{ __st('shell.back') }}"><span class="sqp-ico sqp-ico-back ltr:rotate-180" aria-hidden="true"></span></a>
        <form method="GET" action="{{ route('storefront.search') }}" role="search" class="sqp-search">
            <span class="sqp-ico sqp-ico-search" aria-hidden="true"></span>
            <label for="sqc-search" class="sr-only">{{ __st('shell.search_submit') }}</label>
            <input id="sqc-search" type="search" name="q" placeholder="{{ __st('shell.search') }}" enterkeyhint="search" autocomplete="off" required>
            @if (\App\Modules\Ai\Services\Tools\OpenAiTools::storefrontImageSearch())
                <button type="button" class="sqp-camera" data-image-search-open aria-label="{{ __st('search.image.open') }}"><span class="sqp-ico sqp-ico-camera" aria-hidden="true"></span></button>
            @endif
        </form>
        @if (Route::has('storefront.favorites'))
            <a href="{{ route('storefront.favorites') }}" class="sqp-round mo-press" aria-label="{{ __st('shell.nav.favorites') }}"><span class="sqp-ico sqp-ico-heart" aria-hidden="true"></span></a>
        @endif
        <button type="button" class="sqp-round mo-press" data-sq-share data-share-title="{{ $storeName }}" data-share-url="{{ route('storefront.home') }}" data-share-done="{{ __st('souqify_pages.product.link_copied') }}" aria-label="{{ __st('souqify_pages.product.share') }}"><span class="sqp-ico sqp-ico-share" aria-hidden="true"></span></button>
        {{-- Client item 13: language + notifications (the page and the bottom menu have neither). --}}
        <x-sf::top-actions />
    </div>
    <div class="sq-wrap sqc-page" data-checkout-page>
        <script type="application/json" data-checkout-page-config>@json($config)</script>
        <nav aria-label="{{ __st('shell.breadcrumb') }}" class="sqc-crumbs">
            <ol class="sq-crumbs">
                <li class="inline-flex items-center gap-1.5"><a href="{{ route('storefront.home') }}">{{ __st('shell.home') }}</a><x-ui::icon name="chevron-right" :size="12" class="rtl:-scale-x-100" /></li>
                <li class="inline-flex items-center gap-1.5"><a href="{{ route('storefront.cart') }}">{{ __st('cart.title') }}</a><x-ui::icon name="chevron-right" :size="12" class="rtl:-scale-x-100" /></li>
                <li><span aria-current="page">{{ __st('checkout.title') }}</span></li>
            </ol>
        </nav>
        <h1 class="sr-only">{{ __st('checkout.title') }}</h1>

        <form data-checkout-form novalidate>
            <x-sf::souqify.inner.checkout.address-step :addresses="$addresses" :selected-id="$selectedAddressId" :countries="$countries" :phone-country="$phoneCountry" :urls="$urls"
                :shipping="$shipping" :gateway-available="$gateways !== []">
                <x-slot:payment>
                    <div class="sqc-payment">
                        <x-sf::checkout.payment :gateways="$gateways" :charge="$cart['totals']['grand_total']" elora />
                        @if ($addresses === [])
                            <p class="text-center text-sm font-medium text-red-600" data-no-address-note>{{ __st('checkout.no_address') }}</p>
                        @endif
                    </div>
                </x-slot:payment>
                <x-slot:aside>
                    <div class="sqc-summary-region" data-checkout-summary-region>
                        <x-sf::souqify.inner.checkout.summary :cart="$cart" />
                    </div>
                    <div class="sf-bar sqc-pay">
                        <button type="submit" class="sqc-pay-btn mo-press" data-pay-button aria-describedby="sf-checkout-address-pay-reason" @disabled($payBlocked)>{{ __st('checkout.pay_total', ['total' => $payTotal]) }}</button>
                        <p id="sf-checkout-address-pay-reason" class="sqc-pay-reason" data-pay-reason hidden><x-ui::icon name="info" :size="14" /><span></span></p>
                    </div>
                    <p class="sqc-powered">
                        <span>{{ __st('elora_pages.checkout.powered_by') }}</span> <strong>{{ $storeName }}</strong>
                        <span aria-hidden="true">|</span>
                        @if ($termsUrl)<a href="{{ $termsUrl }}">{{ __st('elora_pages.checkout.terms') }}</a>@endif
                        @if ($privacyUrl)<a href="{{ $privacyUrl }}">{{ __st('elora_pages.checkout.privacy') }}</a>@endif
                    </p>
                    <x-sf::souqify.inner.checkout.trust :shipping="$shipping" />
                </x-slot:aside>
            </x-sf::souqify.inner.checkout.address-step>
        </form>

        <div id="checkout-overlay" class="fixed inset-0 z-[80] grid cursor-wait place-items-center bg-white/70 backdrop-blur-[2px]" data-checkout-overlay hidden>
            <div class="grid justify-items-center gap-3 text-sm font-medium text-sf-ink" role="status">
                <span class="size-10 animate-spin rounded-full border-[3px] border-sq-primary border-e-transparent motion-reduce:animate-none" aria-hidden="true"></span>
                {{ __st('checkout.processing') }}
            </div>
        </div>
    </div>
    @include('storefront::themes.souqify.partials.privacy-popup')
</x-sf::layout>
