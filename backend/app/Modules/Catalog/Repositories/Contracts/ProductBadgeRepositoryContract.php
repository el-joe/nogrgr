<?php

namespace App\Modules\Catalog\Repositories\Contracts;

use App\Modules\Catalog\Enums\BadgeType;
use App\Modules\Catalog\Models\ProductBadge;
use App\Modules\Catalog\Models\ProductBadgeAssignment;
use App\Shared\Repositories\Contracts\RepositoryContract;
use Illuminate\Database\Eloquent\Collection;

/**
 * Badge lists use country_id 0 (every country) from the admin hub; lists migrated from the old
 * system may also hold rows for one country, which replace the default list there.
 *
 * @extends RepositoryContract<ProductBadge>
 */
/**
 * Lists are kept per country: `$countryId` 0 (default) = the "All countries" list, any
 * other id = that country's own list (decision #173).
 */
interface ProductBadgeRepositoryContract extends RepositoryContract
{
    public function findByType(BadgeType $type): ?ProductBadge;

    /**
     * @return Collection<int, ProductBadge>
     */
    public function allOrdered(): Collection;

    /**
     * Assignments of the badge in order, with product (media + categories).
     *
     * @return Collection<int, ProductBadgeAssignment>
     */
    public function assignments(ProductBadge $badge, int $countryId = ProductBadgeAssignment::ALL_COUNTRIES): Collection;

    /**
     * @return list<int>
     */
    public function assignedProductIds(ProductBadge $badge, int $countryId = ProductBadgeAssignment::ALL_COUNTRIES): array;

    /**
     * product id => sort_order of the badge's list (what the storefront index stores).
     *
     * @return array<int, int>
     */
    public function positions(ProductBadge $badge, int $countryId = ProductBadgeAssignment::ALL_COUNTRIES): array;

    /**
     * badge id => assigned products count.
     *
     * @return array<int, int>
     */
    public function counts(int $countryId = ProductBadgeAssignment::ALL_COUNTRIES): array;

    /**
     * Appends products (already assigned ones are skipped) after the current last position.
     *
     * @param  list<int>  $productIds
     * @return int number of products added
     */
    public function append(ProductBadge $badge, array $productIds, int $countryId = ProductBadgeAssignment::ALL_COUNTRIES): int;

    public function remove(ProductBadge $badge, int $productId, int $countryId = ProductBadgeAssignment::ALL_COUNTRIES): bool;

    /**
     * @param  list<int>  $productIds
     */
    public function saveOrder(ProductBadge $badge, array $productIds, int $countryId = ProductBadgeAssignment::ALL_COUNTRIES): void;

    /**
     * Replaces the whole list with the given products, in order.
     *
     * @param  list<int>  $productIds
     */
    public function replace(ProductBadge $badge, array $productIds): void;

    /**
     * Badges that have their own product list for the country.
     *
     * @return list<int>
     */
    public function badgeIdsWithCountryList(int $countryId): array;

    /**
     * Countries (ids, never 0) that have their own list of this badge.
     *
     * @return list<int>
     */
    public function countryIdsWithList(ProductBadge $badge): array;
}
