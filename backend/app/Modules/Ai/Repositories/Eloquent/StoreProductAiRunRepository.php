<?php

namespace App\Modules\Ai\Repositories\Eloquent;

use App\Modules\Ai\Enums\AiRunKind;
use App\Modules\Ai\Models\StoreProductAiRun;
use App\Modules\Ai\Repositories\Contracts\StoreProductAiRunRepositoryContract;
use App\Shared\Repositories\BaseRepository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @extends BaseRepository<StoreProductAiRun>
 */
class StoreProductAiRunRepository extends BaseRepository implements StoreProductAiRunRepositoryContract
{
    protected function model(): string
    {
        return StoreProductAiRun::class;
    }

    public function forProduct(int $storeProductId, AiRunKind $kind, int $limit = 50): Collection
    {
        return $this->query()->where('store_product_id', $storeProductId)->where('kind', $kind->value)->latest('id')->limit($limit)->get();
    }

    public function countForProduct(int $storeProductId, AiRunKind $kind): int
    {
        return $this->query()->where('store_product_id', $storeProductId)->where('kind', $kind->value)->count();
    }

    public function findForProduct(int $storeProductId, AiRunKind $kind, int $id): ?StoreProductAiRun
    {
        return $this->query()->where('store_product_id', $storeProductId)->where('kind', $kind->value)->whereKey($id)->first();
    }

    public function latestForProduct(int $storeProductId, AiRunKind $kind): ?StoreProductAiRun
    {
        return $this->query()->where('store_product_id', $storeProductId)->where('kind', $kind->value)->latest('id')->first();
    }

    public function pruneBefore(AiRunKind $kind, Carbon $before): int
    {
        return $this->query()->where('kind', $kind->value)->where('created_at', '<', $before)->delete();
    }
}
