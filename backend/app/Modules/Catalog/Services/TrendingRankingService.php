<?php

namespace App\Modules\Catalog\Services;

use App\Modules\Catalog\Models\ProductTrendingScore;
use App\Modules\Catalog\Repositories\Contracts\TrendingScoreRepositoryContract;
use App\Modules\Reporting\Repositories\Contracts\ProductActivityRepositoryContract;
use App\Shared\Services\BaseService;
use Carbon\CarbonImmutable;

/**
 * Trending-now by sales velocity (decision #173, the old system's rule): units sold in the
 * last 72 hours, each sale weighted by its age so a fresh burst outranks an older trickle.
 *
 *   score(product) = Σ units(day) / (1 + hours since that day)
 *
 * The ranking is precomputed for every store by the daily badge job from Reporting's
 * product_daily_facts (paid orders, one row per store product per day), so a storefront
 * page reads a few ids by index and never aggregates orders.
 */
class TrendingRankingService extends BaseService
{
    public const WINDOW_HOURS = 72;

    /** Stored scores keep three decimals. */
    private const SCALE = 1000;

    public function __construct(
        private readonly TrendingScoreRepositoryContract $scores,
        private readonly ProductActivityRepositoryContract $activity,
    ) {}

    /**
     * @return int ranked store products
     */
    public function refresh(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $since = $now->subHours(self::WINDOW_HOURS)->startOfDay();
        $totals = [];

        foreach ($this->activity->unitsByDaySince($since->toDateString()) as $row) {
            $hours = max(0, (int) floor(CarbonImmutable::parse($row['day'])->startOfDay()->diffInHours($now->startOfDay())));
            $key = $row['tenant_id'].':'.$row['store_product_id'];
            $totals[$key] = ($totals[$key] ?? 0.0) + self::weigh($row['units'], $hours);
        }

        $rows = [];

        foreach ($totals as $key => $score) {
            [$tenantId, $productId] = array_map('intval', explode(':', $key));
            $rows[] = ['tenant_id' => $tenantId, 'store_product_id' => $productId, 'score' => max(1, (int) round($score * self::SCALE))];
        }

        $this->transaction(fn () => $this->scores->replaceAll($rows), (new ProductTrendingScore)->getConnectionName());

        return count($rows);
    }

    /**
     * Store product ids of a store, hottest first.
     *
     * @return list<int>
     */
    public function top(int $tenantId, int $limit): array
    {
        return $this->scores->topForTenant($tenantId, $limit);
    }

    public static function weigh(int $units, int $hoursAgo): float
    {
        return $units / (1 + max(0, $hoursAgo));
    }
}
