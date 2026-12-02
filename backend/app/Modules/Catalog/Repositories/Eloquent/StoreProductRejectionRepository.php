<?php

namespace App\Modules\Catalog\Repositories\Eloquent;

use App\Modules\Catalog\Models\StoreProductRejection;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRejectionRepositoryContract;
use App\Shared\Repositories\BaseRepository;

/**
 * @extends BaseRepository<StoreProductRejection>
 */
class StoreProductRejectionRepository extends BaseRepository implements StoreProductRejectionRepositoryContract
{
    protected function model(): string
    {
        return StoreProductRejection::class;
    }

    public function centralIds(): array
    {
        return $this->query()->pluck('central_product_id')->map(static fn (mixed $id): int => (int) $id)->all();
    }

    public function reject(array $centralIds, ?int $staffId): int
    {
        if ($centralIds === []) {
            return 0;
        }

        $now = now();

        return $this->query()->insertOrIgnore(array_map(static fn (int $id): array => [
            'central_product_id' => $id,
            'rejected_by' => $staffId,
            'rejected_at' => $now,
        ], $centralIds));
    }

    public function restore(array $centralIds): int
    {
        return $centralIds === [] ? 0 : (int) $this->query()->whereIn('central_product_id', $centralIds)->delete();
    }

    public function count(): int
    {
        return $this->query()->count();
    }
}
