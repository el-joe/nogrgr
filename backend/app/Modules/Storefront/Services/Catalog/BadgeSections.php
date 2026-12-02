<?php

namespace App\Modules\Storefront\Services\Catalog;

use App\Modules\Catalog\Enums\BadgeType;
use App\Modules\Catalog\Services\TrendingRankingService;
use App\Modules\Storefront\DTOs\Catalog\IndexEntry;
use App\Modules\Storefront\Enums\ListingKind;

/**
 * Products of the home sections that belong to a badge list (decision #173). Each section
 * shows its badge list (the store's placements, then the platform's, in the shopping country);
 * an empty list falls back the way the old system did, so a section is never blank:
 *
 *   New in        badge list first, then the newest products (ProductListing pin)
 *   Recommended   badge list first, then the store's recommended order (ProductListing pin)
 *   Featured      badge list, else the newest products that are not already under New in
 *   Trending now  badge list, else the 72-hour sales-velocity ranking (precomputed centrally),
 *                 else the newest products not under New in, else the best sellers
 *   Best selling  ProductListing::bestSellingScope()
 */
class BadgeSections
{
    /** How many ranked products are read for a rail (some may not be sellable in the country). */
    private const TRENDING_POOL = 60;

    /** @var list<int>|null */
    private ?array $ranking = null;

    public function __construct(
        private readonly BadgeShelves $badges,
        private readonly ProductListing $listing,
        private readonly ProductIndex $index,
        private readonly TrendingRankingService $trending,
    ) {}

    /**
     * @return list<IndexEntry>
     */
    public function newIn(int $limit): array
    {
        return $this->listing->rail(ListingKind::NewIn, $limit);
    }

    /**
     * [] when there is no Featured list and nothing newer than the New-in rail (the theme then keeps its own data).
     *
     * @return list<IndexEntry>
     */
    public function featured(int $limit): array
    {
        $badged = $this->badges->typeEntries(BadgeType::Featured, $limit);

        return $badged !== [] ? $badged : $this->newestBeyondNewIn($limit);
    }

    /**
     * @return list<IndexEntry>
     */
    public function trending(int $limit): array
    {
        $badged = $this->badges->typeEntries(BadgeType::TrendingNow, $limit);

        if ($badged !== []) {
            return $badged;
        }

        $entries = $this->index->entries();
        $ranked = [];

        foreach ($this->ranking() as $id) {
            if (isset($entries[$id]) && count($ranked) < $limit) {
                $ranked[] = $entries[$id];
            }
        }

        if ($ranked !== []) {
            return $ranked;
        }

        $newest = $this->newestBeyondNewIn($limit);

        return $newest !== [] ? $newest : $this->listing->rail(ListingKind::BestSelling, $limit);
    }

    /**
     * Newest products that the New-in rail of the same size does not already show.
     *
     * @return list<IndexEntry>
     */
    private function newestBeyondNewIn(int $limit): array
    {
        $shown = array_map(static fn (IndexEntry $entry): int => $entry->id, $this->newIn($limit));

        return $this->listing->rail(ListingKind::NewIn, $limit, null, $shown);
    }

    /**
     * @return list<int>
     */
    private function ranking(): array
    {
        if ($this->ranking !== null) {
            return $this->ranking;
        }

        $tenantId = tenancy()->initialized ? (int) tenant()?->getTenantKey() : 0;

        return $this->ranking = $tenantId > 0 ? $this->trending->top($tenantId, self::TRENDING_POOL) : [];
    }
}
