<?php

namespace App\Modules\Commerce\Support;

/**
 * Whether shoppers see a product's weight (cards, product page, cart and checkout lines,
 * Store API): Admin › Settings › Platform › Commerce › "Show product weight" (decision #180).
 * One switch read where the view data is built. The free-shipping-by-weight meters and
 * thresholds are a shipping rule and never depend on it.
 */
final class ProductWeight
{
    public static function shown(): bool
    {
        return filter_var(config('commerce.show_product_weight', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true;
    }
}
