<?php

namespace App\Modules\Catalog\Repositories\Eloquent;

use App\Modules\Catalog\Models\ProductTrendingScore;
use App\Modules\Catalog\Repositories\Contracts\TrendingScoreRepositoryContract;
use App\Shared\Repositories\BaseRepository;

/**
 * @extends BaseRepository<ProductTrendingScore>
 */
class TrendingScoreRepository extends BaseRepository implements TrendingScoreRepositoryContract
{
    private const CHUNK = 500;

    protected function model(): string
    {
        return ProductTrendingScore::class;
    }

    public function replaceAll(array $rows): void
    {
        $now = now();
        $this->query()->delete();

        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            $this->query()->insert(array_map(static fn (array $row): array => $row + ['computed_at' => $now], $chunk));
        }
    }

    public function topForTenant(int $tenantId, int $limit): array
    {
        return array_map('intval', $this->query()
            ->where('tenant_id', $tenantId)
            ->orderByDesc('score')
            ->orderBy('store_product_id')
            ->limit($limit)
            ->pluck('store_product_id')
            ->all());
    }
}
