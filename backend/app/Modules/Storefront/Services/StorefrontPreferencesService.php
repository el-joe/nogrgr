<?php

namespace App\Modules\Storefront\Services;

use App\Modules\Commerce\DTOs\Cart\CartContextData;
use App\Modules\Commerce\Services\Cart\CartService;
use App\Modules\Identity\Models\Customer;
use App\Modules\Identity\Models\CustomerAddress;
use App\Modules\Identity\Services\CustomerAddressService;
use App\Modules\Storefront\DTOs\StorefrontPreferencesData;
use App\Shared\Services\BaseService;

/**
 * Applies the locale switcher: country + currency into the storefront session and the
 * cart's pricing country (so listing prices and the cart agree). The language itself
 * goes through the `?lang=` mechanism on the redirect (PreferencesController).
 *
 * A new country is the shopper's delivery country (decision #198): a signed-in shopper's
 * default (else first) saved address in that country becomes the delivery address; without
 * one only the country is set (no address is invented).
 */
class StorefrontPreferencesService extends BaseService
{
    public function __construct(
        private readonly StorefrontContext $context,
        private readonly CartService $carts,
        private readonly CustomerAddressService $addresses,
    ) {}

    public function apply(StorefrontPreferencesData $data, CartContextData $cart): void
    {
        // The panel always posts all three fields: only a value the shopper changed (or had
        // already picked) is a manual choice; the rest keeps following the country (#179).
        $currency = $data->currency !== null && ($this->context->hasManualCurrency() || $data->currency !== $this->context->currencyCode()) ? $data->currency : null;
        $countryId = $data->countryId !== null && ($this->context->hasManualCountry() || $data->countryId !== $this->context->countryId()) ? $data->countryId : null;

        $this->context->remember($countryId, $currency);

        if ($countryId !== null) {
            $this->context->rememberDeliveryAddress($cart->customer !== null ? $this->addressIn($cart->customer, $countryId)?->id : null);
        }

        if ($countryId !== null && $this->carts->current($cart) !== null) {
            $this->carts->switchCountry($cart, $countryId);
        }
    }

    private function addressIn(Customer $customer, int $countryId): ?CustomerAddress
    {
        $addresses = $this->addresses->list($customer)->where('country_id', $countryId);

        return $addresses->firstWhere('is_default', true) ?? $addresses->first();
    }
}
