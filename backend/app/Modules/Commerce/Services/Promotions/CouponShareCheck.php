<?php

namespace App\Modules\Commerce\Services\Promotions;

use App\Modules\Catalog\DTOs\Vendor\StorePriceRow;
use App\Modules\Commerce\DTOs\CouponData;
use App\Modules\Commerce\DTOs\Promotions\FlashSaleShareWarning;
use App\Modules\Commerce\Enums\CouponType;
use App\Modules\Commerce\Enums\DiscountSource;
use App\Modules\Commerce\Pricing\OrderLineInput;
use App\Modules\Commerce\Pricing\OrderPricing;
use App\Shared\Money\Money;

/**
 * Tells a vendor, before saving a store coupon, which of the store's catalog products the
 * coupon would sell at a loss for the store. A store coupon is charged to the store's
 * share (ORDER_FORMULAS.md §2: vendor share − coupon), and a percentage applies to the
 * whole items_grand_total (cost + profit + fixed shipping) while the store earns only the
 * profit. Each product is priced by the order engine as the smallest order of it alone that
 * the coupon applies to (one unit, or as many as the minimum spend needs), per variant and
 * selling country: OrderPricing::item() → couponDiscount() → order(). Free-shipping coupons
 * cost the store nothing (the platform's shipping), so they are never flagged.
 */
class CouponShareCheck
{
    /**
     * Largest order quantity tried to reach a coupon's minimum spend.
     */
    private const MAX_UNITS = 1000;

    public function __construct(
        private readonly VendorPromotionPageService $pages,
        private readonly FlashSaleShareCheck $scanner,
    ) {}

    /**
     * @return list<FlashSaleShareWarning> one per losing product (its worst row), worst first
     */
    public function warnings(CouponData $data): array
    {
        if ($data->type === CouponType::FreeShipping) {
            return [];
        }

        $amount = $data->type === CouponType::Fixed ? Money::ofMinor((int) $data->amountMinor) : null;
        $maxDiscount = $data->maxDiscountMinor !== null ? Money::ofMinor($data->maxDiscountMinor) : null;
        $minSpend = Money::ofMinor($data->minSpendMinor);

        if (($data->type === CouponType::Percentage && (float) $data->percentage <= 0) || ($amount !== null && ! $amount->isPositive())) {
            return [];
        }

        return $this->scanner->scan(
            $this->pages->catalogProducts(),
            $data->countryIds,
            static function (string $key, StorePriceRow $row) use ($data, $amount, $maxDiscount, $minSpend): ?array {
                $unit = OrderPricing::item(new OrderLineInput($key, $row->cost, $row->profit, 1, $row->shipping));

                if (! $unit->grandTotal->isPositive()) {
                    return null;
                }

                $quantity = 1;

                if ($minSpend->greaterThan($unit->grandTotal)) {
                    $quantity = (int) ceil(($minSpend->minor - $unit->fixedShipping->minor) / max(1, $unit->subTotal->minor));

                    if ($quantity > self::MAX_UNITS) {
                        return null;
                    }
                }

                $line = $quantity === 1 ? $unit : OrderPricing::item(new OrderLineInput($key, $row->cost, $row->profit, max(1, $quantity), $row->shipping));
                $coupon = OrderPricing::couponDiscount($data->type, $line->grandTotal, (float) $data->percentage, $amount, $maxDiscount);
                $totals = OrderPricing::order([$line], Money::zero(), $coupon, DiscountSource::Vendor);

                return ['share' => $totals->vendorProfit, 'discount' => $coupon];
            },
        );
    }
}
