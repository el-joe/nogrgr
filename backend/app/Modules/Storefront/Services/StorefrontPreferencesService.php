<?php

namespace App\Modules\Storefront\Services;

use App\Modules\Commerce\DTOs\Cart\CartContextData;
use App\Modules\Commerce\Services\Cart\CartService;
use App\Modules\Storefront\DTOs\StorefrontPreferencesData;
use App\Shared\Services\BaseService;

/**
 * Applies the locale switcher: country + currency into the storefront session and the
 * cart's pricing country (so listing prices and the cart agree). The language itself
 * goes through the `?lang=` mechanism on the redirect (PreferencesController).
 */
class StorefrontPreferencesService extends BaseService
{
    public function __construct(
        private readonly StorefrontContext $context,
        private readonly CartService $carts,
    ) {}

    public function apply(StorefrontPreferencesData $data, CartContextData $cart): void
    {
        // The panel always posts all three fields: only a value the shopper changed (or had
        // already picked) is a manual choice; the rest keeps following the country (#179).
        $currency = $data->currency !== null && ($this->context->hasManualCurrency() || $data->currency !== $this->context->currencyCode()) ? $data->currency : null;
        $countryId = $data->countryId !== null && ($this->context->hasManualCountry() || $data->countryId !== $this->context->countryId()) ? $data->countryId : null;

        $this->context->remember($countryId, $currency);

        if ($countryId !== null && $this->carts->current($cart) !== null) {
            $this->carts->switchCountry($cart, $countryId);
        }
    }
}
