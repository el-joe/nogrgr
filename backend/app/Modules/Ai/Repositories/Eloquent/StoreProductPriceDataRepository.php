<?php

namespace App\Modules\Ai\Repositories\Eloquent;

use App\Modules\Ai\Models\StoreProductPriceData;
use App\Modules\Ai\Repositories\Contracts\StoreProductPriceDataRepositoryContract;
use App\Shared\Repositories\BaseRepository;
use Illuminate\Support\Collection;

/**
 * @extends BaseRepository<StoreProductPriceData>
 */
class StoreProductPriceDataRepository extends BaseRepository implements StoreProductPriceDataRepositoryContract
{
    protected function model(): string
    {
        return StoreProductPriceData::class;
    }

    public function forProduct(int $storeProductId, int $countryId): ?StoreProductPriceData
    {
        return $this->query()->where('store_product_id', $storeProductId)->where('country_id', $countryId)->first();
    }

    public function allForProduct(int $storeProductId): Collection
    {
        return $this->query()->where('store_product_id', $storeProductId)->get();
    }

    public function firstOrNew(int $storeProductId, int $countryId): StoreProductPriceData
    {
        return $this->query()->firstOrNew(['store_product_id' => $storeProductId, 'country_id' => $countryId]);
    }
}
