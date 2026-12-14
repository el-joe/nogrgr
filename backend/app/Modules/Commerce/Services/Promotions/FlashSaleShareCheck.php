<?php

namespace App\Modules\Commerce\Services\Promotions;

use App\Modules\Catalog\DTOs\Vendor\StorePriceRow;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Services\Vendor\StoreProductPricingService;
use App\Modules\Commerce\DTOs\Promotions\FlashSaleShareCheckData;
use App\Modules\Commerce\DTOs\Promotions\FlashSaleShareWarning;
use App\Modules\Commerce\Enums\DiscountSource;
use App\Modules\Commerce\Pricing\OrderLineInput;
use App\Modules\Commerce\Pricing\OrderPricing;
use App\Shared\Money\Money;
use Closure;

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
    /** Wall-clock budget of one scan (the request also saves and answers). */
    private const SCAN_SECONDS = 8;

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

        return $this->scan(
            $this->pages->productsFor($data->products),
            $data->countryIds,
            static function (string $key, StorePriceRow $row) use ($data): array {
                $line = OrderPricing::item(new OrderLineInput($key, $row->cost, $row->profit, 1, $row->shipping, $data->percentage, DiscountSource::Vendor));

                return ['share' => $line->vendorShare(), 'discount' => $line->discount];
            },
        );
    }

    /**
     * The worst row per product whose store share turns negative. $price prices one row
     * through the order engine (a one-unit flash-sale line here, the smallest order a store
     * coupon applies to in CouponShareCheck) and returns the store share and the discount,
     * or null when the promotion does not apply to that row.
     *
     * Advice inside a save request: the scan stops after SCAN_SECONDS (a store coupon covers
     * the whole catalog, ~5 ms per product), so a very large store is warned about the
     * products checked by then.
     * shortcut: time-boxed, products past the budget are not checked; upgrade to a queued pre-check if vendors need the full list.
     *
     * @param  iterable<string, StoreProduct>  $products  keyed by ProductRef::key()
     * @param  list<int>  $countryIds  none = every selling country
     * @param  Closure(string, StorePriceRow): (array{share: Money, discount: Money}|null)  $price
     * @return list<FlashSaleShareWarning>
     */
    public function scan(iterable $products, array $countryIds, Closure $price): array
    {
        $warnings = [];
        $deadline = microtime(true) + self::SCAN_SECONDS;

        foreach ($products as $key => $product) {
            if (microtime(true) > $deadline) {
                break;
            }

            if ($product->isOwn()) {
                continue;
            }

            $worst = null;
            $countries = [];

            foreach ($this->pricing->table($product) as $row) {
                if ($countryIds !== [] && ! in_array($row->countryId, $countryIds, true)) {
                    continue;
                }

                $priced = $price((string) $key, $row);

                if ($priced === null) {
                    continue;
                }

                ['share' => $share, 'discount' => $discount] = $priced;

                if (! $share->isNegative()) {
                    continue;
                }

                $countries[$row->countryId] = true;

                if ($worst === null || $share->lessThan($worst['share'])) {
                    $worst = ['row' => $row, 'share' => $share, 'discount' => $discount];
                }
            }

            if ($worst !== null) {
                $warnings[] = new FlashSaleShareWarning(
                    key: (string) $key,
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

        usort($warnings, static fn (FlashSaleShareWarning $a, FlashSaleShareWarning $b): int => $a->share->minor <=> $b->share->minor);

        return $warnings;
    }
}
