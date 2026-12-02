<?php

namespace App\Modules\Catalog\Repositories\Contracts;

use App\Modules\Catalog\Models\StoreProductRejection;
use App\Shared\Repositories\Contracts\RepositoryContract;

/**
 * New central products the current store rejected (tenant DB `store_product_rejections`,
 * decision #181).
 *
 * @extends RepositoryContract<StoreProductRejection>
 */
interface StoreProductRejectionRepositoryContract extends RepositoryContract
{
    /**
     * @return list<int> central product ids
     */
    public function centralIds(): array;

    /**
     * Rejects the central products (already rejected ones are left as they are).
     *
     * @param  list<int>  $centralIds
     * @return int rows added
     */
    public function reject(array $centralIds, ?int $staffId): int;

    /**
     * @param  list<int>  $centralIds
     * @return int rows removed
     */
    public function restore(array $centralIds): int;

    public function count(): int;
}
