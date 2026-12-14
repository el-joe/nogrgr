<?php

namespace App\Modules\Storefront\Services\Catalog;

use App\Modules\Catalog\Enums\BadgeType;
use App\Modules\Catalog\Services\TrendingRankingService;
use App\Modules\Storefront\DTOs\Catalog\IndexEntry;
use App\Modules\Storefront\Enums\ListingKind;

/**
 * Products of the home sections that belong to a badge list (decision #173, #226). A non-empty
 * badge list (the store's placements, then the platform's non-hidden ones, in the shopping country)
 * is the whole section and its listing page, never padded; only an empty list falls back the way
 * the old system did, so a section is never blank:
 *
 *   New in        badge list, else the newest products
 *   Recommended   badge list, else the store's recommended order (ProductListing pin)
 *   Featured      badge list, else the newest products that are not already under New in
 *   Trending now  badge list, else the 72-hour sales-velocity ranking (precomputed centrally),
 *                 else the newest products not under New in, else the best sellers
 *   Best selling  badge list, else products with sales, else in stock (ProductListing::bestSellingScope())
 */
class BadgeSections
{
    /** How many ranked products are read for a rail (some may not be sellable in the country). */
    private const TRENDING_POOL = 60;

    /** Most products a Trending / Featured listing page shows when it falls back to the automatic list. */
    private const LISTING_MAX = 120;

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
        // A curated New-in list is the whole section (a vendor who replaced it expects only those products).
        $badged = $this->badges->typeEntries(BadgeType::NewIn, $limit);

        return $badged !== [] ? $badged : $this->listing->rail(ListingKind::NewIn, $limit);
    }

    /**
     * [] when there is no Featured list and nothing newer than the New-in rail (the theme then keeps its own data).
     *
     * @return list<IndexEntry>
     */
    public function featured(int $limit, ?int $shown = null): array
    {
        $badged = $this->badges->typeEntries(BadgeType::Featured, $limit);

        return $badged !== [] ? $badged : $this->newestBeyondNewIn($limit, $shown);
    }

    /**
     * @return list<IndexEntry>
     */
    public function trending(int $limit, ?int $shown = null): array
    {
        $badged = $this->badges->typeEntries(BadgeType::TrendingNow, $limit);

        if ($badged !== []) {
            return $badged;
        }

        $ranked = array_slice(array_values($this->index->entriesFor($this->ranking())), 0, max(0, $limit));

        if ($ranked !== []) {
            return $ranked;
        }

        $newest = $this->newestBeyondNewIn($limit, $shown);

        return $newest !== [] ? $newest : $this->listing->rail(ListingKind::BestSelling, $limit);
    }

    /**
     * Store product ids of the Trending / Featured listing page, in rail order: the whole badge list,
     * else the rail's automatic products (the first HomeService::RAIL are exactly the home rail).
     *
     * @return list<int>
     */
    public function listingIds(BadgeType $type): array
    {
        $badged = $this->badges->typeIds($type);

        if ($badged !== []) {
            return $badged;
        }

        $entries = $type === BadgeType::Featured ? $this->featured(self::LISTING_MAX, HomeService::RAIL) : $this->trending(self::LISTING_MAX, HomeService::RAIL);

        return array_map(static fn (IndexEntry $entry): int => $entry->id, $entries);
    }

    /**
     * Newest products that the New-in rail does not already show ($shown = that rail's size, default $limit).
     *
     * @return list<IndexEntry>
     */
    private function newestBeyondNewIn(int $limit, ?int $shown = null): array
    {
        $shown = array_map(static fn (IndexEntry $entry): int => $entry->id, $this->newIn($shown ?? $limit));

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
