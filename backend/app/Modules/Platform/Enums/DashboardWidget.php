<?php

namespace App\Modules\Platform\Enums;

use App\Shared\Enums\Concerns\HasEnumHelpers;

/**
 * Vendor dashboard widgets that load on their own (B3: skeleton → data | error state)
 * through `vendor.dashboard.widget`, with the permission each one needs.
 */
enum DashboardWidget: string
{
    use HasEnumHelpers;

    case Health = 'health';
    case Performance = 'performance';
    case Owed = 'owed';
    case Opportunities = 'opportunities';
    case NewIn = 'new_in';
    case Storefront = 'storefront';
    case Requests = 'requests';

    /**
     * Permission the member needs (null = dashboard.view of the route is enough).
     */
    public function permission(): ?string
    {
        return match ($this) {
            self::Health => null,
            self::Performance => 'analytics.view',
            self::Owed => 'finance.purchases.view',
            self::Opportunities, self::NewIn => 'catalog.products.view',
            self::Storefront => 'store.themes.view',
            self::Requests => 'requests.products.view',
        };
    }
}
