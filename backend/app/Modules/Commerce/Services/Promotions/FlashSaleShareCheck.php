<?php

namespace App\Modules\Commerce\Services\Promotions;

use App\Modules\Catalog\Services\Vendor\StoreProductPricingService;
use App\Modules\Commerce\DTOs\Promotions\FlashSaleShareCheckData;
use App\Modules\Commerce\DTOs\Promotions\FlashSaleShareWarning;
use App\Modules\Commerce\Enums\DiscountSource;
use App\Modules\Commerce\Pricing\OrderLineInput;
use App\Modules\Commerce\Pricing\OrderPricing;

/**
 * Tells a vendor, before saving a flash sale, which picked products the discount would
 * sell at a loss for the store. A store sale is charged to the store's share
 * (ORDER_FORMULAS.md §2): vendor share = profit_amount × qty − (sub_total + fixed
 * shipping) × percent, and the percent also applies to the cost and the fixed shipping
 * the store does not earn, so a percent above the store's margin turns the share negative.
 *
 * One unit is the worst case (fixed shipping is per line, not × qty), so each product is
 * priced as a one-unit line by the order engine, per variant and selling country. Advice
 * only: saving and order pricing are unchanged. Own products are skipped: their whole
 * price is the store's profit, so a sale below 100 % cannot turn it negative.
 */
class FlashSaleShareCheck
{
    public function __construct(
        private readonly VendorPromotionPageService $pages,
        private readonly StoreProductPricingService $pricing,
    ) {}

    /**
     * @return list<FlashSaleShareWarning> one per losing product (its worst row)
     */
    public function warnings(FlashSaleShareCheckData $data): array
    {
        if ($data->percentage <= 0 || $data->products === []) {
            return [];
        }

        $warnings = [];

        foreach ($this->pages->productsFor($data->products) as $key => $product) {
            if ($product->isOwn()) {
                continue;
            }

            $worst = null;
            $countries = [];

            foreach ($this->pricing->table($product) as $row) {
                if ($data->countryIds !== [] && ! in_array($row->countryId, $data->countryIds, true)) {
                    continue;
                }

                $line = OrderPricing::item(new OrderLineInput($key, $row->cost, $row->profit, 1, $row->shipping, $data->percentage, DiscountSource::Vendor));
                $share = $line->vendorShare();

                if (! $share->isNegative()) {
                    continue;
                }

                $countries[$row->countryId] = true;

                if ($worst === null || $share->lessThan($worst['share'])) {
                    $worst = ['row' => $row, 'share' => $share, 'discount' => $line->discount];
                }
            }

            if ($worst !== null) {
                $warnings[] = new FlashSaleShareWarning(
                    key: $key,
                    product: $this->pages->label($product),
                    variant: $worst['row']->variantLabel,
                    country: $worst['row']->countryName,
                    profit: $worst['row']->profit,
                    discount: $worst['discount'],
                    share: $worst['share'],
                    countries: count($countries),
                );
            }
        }

        return $warnings;
    }
}
