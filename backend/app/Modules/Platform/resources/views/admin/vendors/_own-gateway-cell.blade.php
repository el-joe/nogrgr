{{--
    Decision #213: does the store take storefront payments with its own gateway keys?
    "Checkout closed" while no gateway on the store's own keys passed its check.
--}}
@if ($tenant->getAttribute(\App\Modules\Platform\Models\Tenant::OWN_GATEWAY_READY))
    <x-ui::badge tone="success" dot data-own-gateway="yes">{{ __('platform::vendors.own_gateway.yes') }}</x-ui::badge>
@else
    <x-ui::badge tone="danger" dot data-own-gateway="no">{{ __('platform::vendors.own_gateway.no') }}</x-ui::badge>
@endif
