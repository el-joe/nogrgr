<?php

namespace App\Modules\Catalog\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Today's chances "Product status" tile: Hot (≥ 5 orders in the last 30 days), Warm
 * (1–4), Cool (none). Points feed the opportunity score.
 */
enum OpportunityHeat: string
{
    use HasEnumHelpers;

    case Hot = 'hot';
    case Warm = 'warm';
    case Cool = 'cool';

    public const HOT_ORDERS = 5;

    public static function of(int $recentOrders): self
    {
        return match (true) {
            $recentOrders >= self::HOT_ORDERS => self::Hot,
            $recentOrders >= 1 => self::Warm,
            default => self::Cool,
        };
    }

    public function points(): int
    {
        return match ($this) {
            self::Hot => 100,
            self::Warm => 55,
            self::Cool => 20,
        };
    }
}
