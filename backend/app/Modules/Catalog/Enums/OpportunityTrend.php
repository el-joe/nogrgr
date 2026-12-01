<?php

namespace App\Modules\Catalog\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Today's chances sales trend: the store's orders of a product in the last 30 days vs the
 * 30 days before (more = rising, fewer = falling, same = stable).
 */
enum OpportunityTrend: string
{
    use HasEnumHelpers;

    case Rising = 'rising';
    case Stable = 'stable';
    case Falling = 'falling';

    public static function of(int $recentOrders, int $priorOrders): self
    {
        return match (true) {
            $recentOrders > $priorOrders => self::Rising,
            $recentOrders < $priorOrders => self::Falling,
            default => self::Stable,
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Rising => 'brand',
            self::Stable => 'info',
            self::Falling => 'danger',
        };
    }
}
