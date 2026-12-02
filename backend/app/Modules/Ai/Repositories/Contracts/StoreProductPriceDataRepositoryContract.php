<?php

namespace App\Modules\Ai\Repositories\Contracts;

use App\Modules\Ai\Models\StoreProductPriceData;
use App\Shared\Repositories\Contracts\RepositoryContract;
use Illuminate\Support\Collection;

/**
 * @extends RepositoryContract<StoreProductPriceData>
 */
interface StoreProductPriceDataRepositoryContract extends RepositoryContract
{
    public function forProduct(int $storeProductId, int $countryId): ?StoreProductPriceData;

    /**
     * @return Collection<int, StoreProductPriceData>
     */
    public function allForProduct(int $storeProductId): Collection;

    /**
     * The row of the product + country, created when missing.
     */
    public function firstOrNew(int $storeProductId, int $countryId): StoreProductPriceData;
}
