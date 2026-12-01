<?php

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Enums\CompetitionLevel;
use App\Modules\Catalog\Enums\OpportunityHeat;

/**
 * Today's chances card maths (Figma 12:12050), pure and unit-tested:
 *
 *   score        = round(0.5 × clamp(margin %, 0, 100) + 0.3 × heat points + 0.2 × competition points)
 *                  (0–100; heat Hot 100 / Warm 55 / Cool 20, competition Low 100 / Medium 55 / High 15)
 *   below market = [floor(margin × 0.85), ceil(margin × 1.15)] % (null when margin ≤ 0, capped at 99)
 *                  the "Cheaper than market by 24%–34%" chip: an estimate band around the margin
 *   profit %     = profit_amount / price × 100 of the store's default unit price (Commerce\Pricing)
 */
final class OpportunityScore
{
    public static function score(float $marginPercent, OpportunityHeat $heat, CompetitionLevel $competition): int
    {
        $margin = max(0.0, min(100.0, $marginPercent));

        return (int) round(0.5 * $margin + 0.3 * $heat->points() + 0.2 * $competition->points());
    }

    /**
     * @return array{low: int, high: int}|null
     */
    public static function belowMarket(float $marginPercent): ?array
    {
        if ($marginPercent <= 0) {
            return null;
        }

        return [
            'low' => (int) min(99, floor($marginPercent * 0.85)),
            'high' => (int) min(99, ceil($marginPercent * 1.15)),
        ];
    }

    public static function profitPercent(int $profitMinor, int $priceMinor): float
    {
        return $priceMinor > 0 ? round($profitMinor / $priceMinor * 100, 1) : 0.0;
    }
}
