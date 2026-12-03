{{--
    Souqify checkout shell (Figma 1:75299 / m 1:76569): the white left card (shipping
    information box, delivery option, billing, payment slot) and the white right card (the
    `aside` slot: summary, pay button, trust); on phones both columns flatten and the blocks
    are ordered with CSS. Same hooks, config and events as x-sf::checkout.address-step and
    the Elora shell (core/account/checkout.js + address-book.js + fold-addresses.js): radio
    cards, add / edit / delete modal, billing-same, pay reason. The delivery option card is
    the shipping info box: its parts follow `checkout:shipping` (souqify/pages/checkout.js).
--}}
@props([
    'addresses' => [],
    'countries' => [],
    'phoneCountry' => null,
    'urls' => [],
    'shipping' => ['state' => 'ok', 'label' => null, 'products' => []],
    'gatewayAvailable' => true,
    'id' => 'sf-checkout-address',
    'selectedId' => null,
])
@php
    $default = collect($addresses)->firstWhere('is_default', true) ?? ($addresses[0] ?? null);
    // The delivery address chosen by the switcher / earlier at checkout (#196), else the default.
    $selected = collect($addresses)->firstWhere('id', $selectedId)['id'] ?? $default['id'] ?? null;
    $template = ['id' => '__ID__', 'label' => '', 'full_name' => '', 'email' => '', 'phone' => '', 'one_line' => '', 'is_default' => false];
    $option = $shipping['option'] ?? null;
    $config = [
        'addresses' => $addresses,
        'countries' => $countries,
        'phoneCountry' => $phoneCountry,
        'urls' => $urls,
        'shipping' => $shipping,
        'gatewayAvailable' => (bool) $gatewayAvailable,
        'messages' => [
            'no_country' => __st('checkout.shipping.no_country'),
            'unavailable' => __st('checkout.shipping.unavailable'),
            'not_sold' => __st('checkout.shipping.not_sold', ['products' => '__PRODUCTS__']),
            'no_band' => __st('checkout.shipping.no_band'),
            'reason_address' => __st('checkout.reasons.no_address'),
            'reason_shipping' => __st('checkout.reasons.shipping'),
            'reason_gateway' => __st('checkout.reasons.no_gateway'),
        ],
    ];
@endphp
<div id="{{ $id }}" class="sqc" data-checkout-address data-address-book data-mode="select" data-modal="{{ $id }}-modal" data-fold-step {{ $attributes }}>
    <script type="application/json" data-checkout-config>@json($config)</script>
    <input type="hidden" name="shipping_address_id" value="{{ $selected }}" data-shipping-id>
    <input type="hidden" name="billing_address_id" value="{{ $selected }}" data-billing-id>
    <input type="hidden" name="billing_same_as_shipping" value="1" data-billing-same-value>

    <div class="sqc-main" data-reveal="fade-up">
        <section class="sqc-ship" aria-labelledby="{{ $id }}-shipping-title" data-address-group="shipping" data-fold-addresses data-collapsed>
            <div class="sqc-head">
                <h2 id="{{ $id }}-shipping-title">{{ __st('elora_pages.checkout.shipping_info') }}</h2>
                <button type="button" class="sqc-change" data-fold-toggle aria-expanded="false" @if (count($addresses) === 0) hidden @endif>
                    <span>{{ __st('elora_pages.checkout.change_address') }}</span><x-ui::icon name="elo-chevron-right" :size="24" />
                </button>
            </div>
            <div class="sqc-list" data-address-list role="radiogroup" aria-labelledby="{{ $id }}-shipping-title">
                @foreach ($addresses as $address)
                    <x-sf::address.card :address="$address" mode="select" edit-icon="elo-edit" :edit-size="24" :deletable="true" delete-icon="elo-trash" :show-email="true" group="{{ $id }}-shipping" :selected="$address['id'] === $selected" />
                @endforeach
            </div>
            <div class="sqc-empty" data-address-empty @if (count($addresses) > 0) hidden @endif>
                <x-ui::icon name="map" :size="28" />
                <p>{{ __('identity::addresses.empty') }}</p>
                <button type="button" class="sf-add-dashed px-6" data-address-add data-address-purpose="shipping"><x-ui::icon name="elo-plus" :size="16" />{{ __st('account.add_address') }}</button>
            </div>
            <button type="button" class="sf-add-dashed sqc-add" data-address-add data-address-purpose="shipping" @if (count($addresses) === 0) hidden @endif data-add-when-filled><x-ui::icon name="elo-plus" :size="16" />{{ __st('account.add_address') }}</button>
            <template data-address-template><x-sf::address.card :address="$template" mode="select" edit-icon="elo-edit" :edit-size="24" :deletable="true" delete-icon="elo-trash" :show-email="true" group="{{ $id }}-shipping" /></template>
        </section>

        <section class="sqc-delivery" aria-labelledby="{{ $id }}-delivery-title">
            <h2 id="{{ $id }}-delivery-title">{{ __st('souqify_pages.checkout.delivery_options') }}</h2>
            <div data-shipping-info aria-live="polite">
                <div class="sqc-option" data-shipping-ok @if (($shipping['state'] ?? 'ok') !== 'ok' || empty($shipping['label'])) hidden @endif>
                    <x-ui::icon name="elo-radio-fill" :size="24" class="sqc-option-radio" />
                    <p class="sqc-option-body">
                        <strong class="sqc-option-price" data-sqc-option-price>{{ $option['price'] ?? '' }}</strong>
                        <span class="sqc-option-name" dir="auto" data-sqc-option-name>{{ $option['name'] ?? __st('checkout.shipping_label') }}</span>
                        <small dir="auto" data-sqc-option-note>{{ $option['note'] ?? '' }}</small>
                    </p>
                    <span class="sr-only" data-shipping-label>{{ $shipping['label'] ?? '' }}</span>
                </div>
                <x-sf::alert tone="danger" data-shipping-error :hidden="($shipping['state'] ?? 'ok') === 'ok'"><span data-shipping-error-text></span></x-sf::alert>
            </div>
        </section>

        {{ $payment ?? '' }}

        <div class="sqc-billing">
            <label><input type="checkbox" class="sf-check" checked data-billing-same>{{ __('identity::addresses.billing_same') }}</label>
            <section class="grid gap-3" aria-labelledby="{{ $id }}-billing-title" data-address-group="billing" hidden>
                <h2 id="{{ $id }}-billing-title">{{ __st('checkout.billing_address') }}</h2>
                <div class="sqc-list" data-address-list role="radiogroup" aria-labelledby="{{ $id }}-billing-title">
                    @foreach ($addresses as $address)
                        <x-sf::address.card :address="$address" mode="select" edit-icon="elo-edit" :edit-size="24" :deletable="true" delete-icon="elo-trash" :show-email="true" group="{{ $id }}-billing" :selected="$address['id'] === $selected" />
                    @endforeach
                </div>
                <button type="button" class="sf-add-dashed" data-address-add data-address-purpose="billing"><x-ui::icon name="elo-plus" :size="16" />{{ __st('account.add_address') }}</button>
                <template data-address-template><x-sf::address.card :address="$template" mode="select" edit-icon="elo-edit" :edit-size="24" :deletable="true" delete-icon="elo-trash" :show-email="true" group="{{ $id }}-billing" /></template>
            </section>
        </div>
    </div>

    <div class="sqc-side" data-reveal="fade-up">{{ $aside ?? '' }}</div>

    {{-- A <template>: the address <form> may not nest inside the checkout <form>; the script mounts it on <body>. --}}
    <template data-address-modal-template><x-sf::address.modal :id="$id.'-modal'" :countries="$countries" :phone-country="$phoneCountry" :urls="$urls"
        :select2="true" :phone-helper="__st('souqify_pages.checkout.phone_hint')" /></template>
</div>
