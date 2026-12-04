<?php

namespace App\Modules\AfterSales\Support;

use App\Modules\AfterSales\Repositories\Contracts\RefundRepositoryContract;
use App\Modules\AfterSales\Repositories\Contracts\ReturnRequestRepositoryContract;
use App\Modules\Identity\Models\VendorStaff;
use App\Shared\Navigation\Contracts\PanelBadgeCounter;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Vendor sidebar (central tables, filtered by the store):
 *   "sales.returns" return requests waiting for the store's review (pending);
 *   "sales.refunds" pending / failed refunds of money the store collected itself
 *                   (AfterSalesAccess: the store acts only on those).
 */
final class VendorReturnsBadgeCounter implements PanelBadgeCounter
{
    public function __construct(
        private readonly ReturnRequestRepositoryContract $returns,
        private readonly RefundRepositoryContract $refunds,
    ) {}

    public function surface(): string
    {
        return 'vendor';
    }

    public function counts(?Authenticatable $user): array
    {
        $tenantId = tenancy()->initialized ? tenant()?->getTenantKey() : null;

        if (! $user instanceof VendorStaff || $tenantId === null) {
            return [];
        }

        $counts = [];

        if ($user->can('returns.view')) {
            $counts['sales.returns'] = $this->returns->countPendingForTenant((int) $tenantId);
        }

        if ($user->can('refunds.view')) {
            $counts['sales.refunds'] = $this->refunds->countNeedingAction((int) $tenantId);
        }

        return $counts;
    }
}
