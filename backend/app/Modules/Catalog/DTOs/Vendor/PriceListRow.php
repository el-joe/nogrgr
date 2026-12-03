<?php

namespace App\Modules\Catalog\DTOs\Vendor;

use App\Modules\Commerce\Pricing\CountryPriceTable;
use App\Modules\Commerce\Pricing\ProfitRule;
use App\Modules\Commerce\Pricing\UnitPrice;

/**
 * One row of the price list modal (VEN-010a, decision #206): a selling country or the
 * "Default (no country)" fallback of the product or of one variant, priced by
 * Commerce\Pricing\UnitPricing (ORDER_FORMULAS §1):
 *
 *   Cost price  = central cost basis           Sale price     = cost + profit
 *   Profit      = the store's rule (resolved)  Customer price = sale + fixed shipping
 */
final readonly class PriceListRow
{
    public function __construct(
        public string $key,
        public ?int $countryId,
        public string $countryName,
        public ?string $iso2,
        public ProfitRule $rule,
        public UnitPrice $unit,
    ) {}

    public function isDefault(): bool
    {
        return $this->key === CountryPriceTable::DEFAULT_KEY;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'country_id' => $this->countryId,
            'profit_type' => $this->rule->type->value,
            'profit_value' => $this->rule->value,
            'cost' => $this->unit->cost->format(),
            'profit' => $this->unit->profitAmount->format(),
            'sale' => $this->unit->price->format(),
            'shipping' => $this->unit->fixedShipping->format(),
            'customer' => $this->unit->displayPrice()->format(),
            'customer_minor' => $this->unit->displayPrice()->minor,
        ];
    }
}
