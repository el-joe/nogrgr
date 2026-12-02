<?php

namespace App\Modules\Commerce\Services\Orders;

use App\Modules\Catalog\Repositories\Contracts\ProductRepositoryContract;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRepositoryContract;
use App\Modules\Commerce\Enums\OrderStatus;
use App\Modules\Commerce\Repositories\Contracts\OrderRepositoryContract;
use App\Shared\Services\BaseService;

/**
 * Sold counts (decision #190): `store_products.sold_count` (the store's units) and central
 * `products.sold_count` (units across every store, on top of the imported old-system count)
 * follow the order status. An order counts as sold in every status but pending payment,
 * cancelled, refunded and returned (OrderStatus::countsAsSale(), the same rule as the
 * "units sold since" rails), so the units are added once when the order becomes paid / COD
 * processing and taken back once when it is cancelled, refunded or returned.
 *
 * Idempotent: `orders.sales_counted_at` is claimed atomically before a count changes, so a
 * repeated event, a retried job or the backfill never count an order twice. Runs in the
 * store's tenant context.
 */
class SoldCountService extends BaseService
{
    public function __construct(
        private readonly OrderRepositoryContract $orders,
        private readonly StoreProductRepositoryContract $storeProducts,
        private readonly ProductRepositoryContract $products,
    ) {}

    /**
     * Applies the order's current status; true when a count changed.
     */
    public function sync(int $orderId, OrderStatus $status): bool
    {
        $counted = $status->countsAsSale();
        $units = null;

        $changed = $this->transaction(function () use ($orderId, $counted, &$units): bool {
            if (! $this->orders->claimSalesCount($orderId, $counted)) {
                return false;
            }

            $units = $this->orders->salesUnits($orderId);
            $this->storeProducts->adjustSoldCounts($units['store'], $counted ? 1 : -1);

            return true;
        });

        // Central counts live in the central database: changed after the store's own commit.
        if ($changed && $units !== null && $units['central'] !== []) {
            $this->products->adjustSoldCounts($units['central'], $counted ? 1 : -1);
        }

        return $changed;
    }

    /**
     * Marks an order as already counted without changing any count (old-system orders: their
     * units are part of the imported sold counts).
     */
    public function markCounted(int $orderId): bool
    {
        return $this->orders->claimSalesCount($orderId, true);
    }
}
