<?php

namespace App\Modules\Ai\Services\PriceFinder;

/**
 * Suggested selling price of the price finder, from the vendor's own markup rules and the
 * market (USD minor units). A SUGGESTION ONLY — nothing is applied; prices are still set in
 * the price list / product form and computed by Commerce\Pricing.
 *
 *   rule price inside the market range   → keep the rule price        (basis: your_markup)
 *   rule price below the cheapest source → the market median           (basis: room_to_raise)
 *   rule price above the dearest source  → the market median, but never
 *                                          below the zero-profit floor (basis: market_median | cost_floor)
 *   no rule price (nothing to compare)   → the market median           (basis: market_median)
 */
final class PriceSuggestion
{
    public const YOUR_MARKUP = 'your_markup';

    public const ROOM_TO_RAISE = 'room_to_raise';

    public const MARKET_MEDIAN = 'market_median';

    public const COST_FLOOR = 'cost_floor';

    /**
     * @param  int|null  $rulePrice  shopper price by the vendor's markup rules (cost + profit + fixed shipping), or the own product's price
     * @param  int|null  $floor  zero-profit price (cost + fixed shipping); null = unknown
     * @return array{suggested: int|null, basis: string|null}
     */
    public static function suggest(?int $rulePrice, ?int $floor, ?int $min, ?int $median, ?int $max): array
    {
        if ($min === null || $median === null || $max === null) {
            return ['suggested' => null, 'basis' => null];
        }

        if ($rulePrice === null) {
            return ['suggested' => $median, 'basis' => self::MARKET_MEDIAN];
        }

        if ($rulePrice >= $min && $rulePrice <= $max) {
            return ['suggested' => $rulePrice, 'basis' => self::YOUR_MARKUP];
        }

        if ($rulePrice < $min) {
            return ['suggested' => $median, 'basis' => self::ROOM_TO_RAISE];
        }

        return $floor !== null && $median < $floor
            ? ['suggested' => $floor, 'basis' => self::COST_FLOOR]
            : ['suggested' => $median, 'basis' => self::MARKET_MEDIAN];
    }
}
