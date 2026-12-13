<?php

namespace App\Modules\Storefront\Repositories\Contracts;

use Illuminate\Database\Query\Builder;

/**
 * Rows of the persistent storefront product index of the current store (decision #224).
 */
interface ProductIndexRepositoryContract
{
    /**
     * Replaces every row of these store products (all countries) with $rows in one transaction.
     *
     * @param  list<int>  $storeProductIds
     * @param  list<array<string, mixed>>  $rows
     */
    public function replace(array $storeProductIds, array $rows): void;

    /**
     * Rows sold in a country and visible to a visitor of $visibilityCountryId, as derived table `i`
     * with the price fields in effect at $now (`eff_price`, `eff_regular`, `eff_compare`,
     * `eff_discount`, `flash_live`); null when the store has no index table yet.
     */
    public function listing(int $countryId, int $visibilityCountryId, string $now): ?Builder;

    /**
     * Distinct category ids of the rows a visitor of $visibilityCountryId sees in the country.
     *
     * @return list<int>
     */
    public function categoryIds(int $countryId, int $visibilityCountryId): array;

    /**
     * @return list<int> store products whose flash boundary is due
     */
    public function dueFlashIds(string $now): array;

    /**
     * @return list<int>
     */
    public function idsWithFlashKey(string $key): array;

    /**
     * @return list<int>
     */
    public function idsWithAttribute(int $attributeId): array;

    /**
     * Deletes the rows of store products that are gone or inactive; returns the number deleted.
     */
    public function pruneInactive(): int;
}
