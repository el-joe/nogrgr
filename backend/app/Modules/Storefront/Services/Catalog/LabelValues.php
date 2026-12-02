<?php

namespace App\Modules\Storefront\Services\Catalog;

use App\Modules\Catalog\Enums\LabelPlaceholder;
use App\Modules\Shipping\Services\DeliveryEstimateService;
use App\Modules\Shipping\Services\ShippingQuoteService;

/**
 * Placeholder values of the product labels for one shopping country (decision #175): read
 * once per product-index build, never per card. A value that does not exist in the country
 * is null, and LabelRenderer then leaves the label out.
 */
class LabelValues
{
    /** @var array<int, array<string, string|null>> */
    private array $shared = [];

    /**
     * Values every product of the country shares: {delivery_date}, {free_shipping_min}.
     *
     * @return array<string, string|null>
     */
    public function shared(int $countryId): array
    {
        return $this->shared[$countryId] ??= (function () use ($countryId): array {
            $date = rescue(fn () => app(DeliveryEstimateService::class)->estimateFor($countryId)->maxDate, null, false);
            $threshold = rescue(fn (): ?int => app(ShippingQuoteService::class)->freeShippingThreshold($countryId), null, false);

            return [
                LabelPlaceholder::DeliveryDate->token() => $date?->locale(app()->getLocale())->translatedFormat('j F'),
                LabelPlaceholder::FreeShippingMin->token() => $threshold !== null && $threshold > 0 ? ProductCards::weight($threshold) : null,
            ];
        })();
    }

    /**
     * @return array<string, string|null>
     */
    public function forProduct(int $countryId, ?int $stockLeft): array
    {
        return $this->shared($countryId) + [LabelPlaceholder::Stock->token() => $stockLeft !== null && $stockLeft > 0 ? (string) $stockLeft : null];
    }
}
