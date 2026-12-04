<?php

namespace App\Modules\Commerce\Support;

use App\Modules\Commerce\Repositories\Contracts\OrderRepositoryContract;
use App\Modules\Identity\Models\VendorStaff;
use App\Shared\Navigation\Contracts\PanelBadgeCounter;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Vendor sidebar "sales.orders": own-products orders (the store ships them itself) that
 * are paid / processing and not shipped yet. Catalog orders are shipped by the platform,
 * so they are not the store's work.
 */
final class VendorOrdersBadgeCounter implements PanelBadgeCounter
{
    public const KEY = 'sales.orders';

    public function __construct(private readonly OrderRepositoryContract $orders) {}

    public function surface(): string
    {
        return 'vendor';
    }

    public function counts(?Authenticatable $user): array
    {
        return $user instanceof VendorStaff && tenancy()->initialized && $user->can('orders.view')
            ? [self::KEY => $this->orders->countAwaitingStoreFulfilment()]
            : [];
    }
}
