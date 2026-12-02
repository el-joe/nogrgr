<?php

namespace App\Modules\Catalog\Repositories\Contracts;

use App\Modules\Catalog\Models\ProductTrendingScore;
use App\Shared\Repositories\Contracts\RepositoryContract;

/**
 * Precomputed Trending-now ranking (`product_trending_scores`, central).
 *
 * @extends RepositoryContract<ProductTrendingScore>
 */
interface TrendingScoreRepositoryContract extends RepositoryContract
{
    /**
     * Replaces the whole ranking.
     *
     * @param  list<array{tenant_id: int, store_product_id: int, score: int}>  $rows
     */
    public function replaceAll(array $rows): void;

    /**
     * Store product ids of one store, best score first.
     *
     * @return list<int>
     */
    public function topForTenant(int $tenantId, int $limit): array;
}
