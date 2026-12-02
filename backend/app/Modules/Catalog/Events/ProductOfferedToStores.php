<?php

namespace App\Modules\Catalog\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A published central product became available to stores that could not see it before
 * (admin form publish / tenant assignment, #115; bulk publish; a category added to a
 * published product, #181): `allStores` = every active store except `exceptTenantIds`,
 * else exactly `tenantIds`. `addedCategoryIds` set = only stores that sell one of those
 * categories and none of the product's other ones are newly reached. Fired after commit;
 * buffered into one digest per store ("N new products await your review", decision #181) —
 * the product is read from central, nothing is copied (#65).
 */
final class ProductOfferedToStores
{
    use Dispatchable;

    /**
     * @param  list<int>  $tenantIds
     * @param  list<int>  $exceptTenantIds
     * @param  list<int>  $addedCategoryIds
     */
    public function __construct(
        public readonly int $productId,
        public readonly array $tenantIds = [],
        public readonly bool $allStores = false,
        public readonly array $exceptTenantIds = [],
        public readonly array $addedCategoryIds = [],
    ) {}
}
