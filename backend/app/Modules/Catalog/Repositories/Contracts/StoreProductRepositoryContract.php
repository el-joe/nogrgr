<?php

namespace App\Modules\Catalog\Repositories\Contracts;

use App\Modules\Catalog\Enums\OwnProductSection;
use App\Modules\Catalog\Enums\StoreProductSort;
use App\Modules\Catalog\Enums\StoreProductSource;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Platform\Models\Tenant;
use App\Shared\Repositories\Contracts\RepositoryContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\LazyCollection;

/**
 * Store catalog of the current tenant (tenant DB `store_products` + children) and the
 * central products offered to it (central DB, read only).
 *
 * @extends RepositoryContract<StoreProduct>
 */
interface StoreProductRepositoryContract extends RepositoryContract
{
    /**
     * Imported central products. Filters: search (central name / sku), status (StoreProductFilter), category_id,
     * stock (StockFilter, with low_stock_threshold), image_ids (store product ids of an image search).
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<StoreProduct>
     */
    public function centralListing(array $filters = []): Builder;

    /**
     * Own products. Filters: search, status, section (OwnProductSection), stock + low_stock_threshold.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<StoreProduct>
     */
    public function ownListing(array $filters = []): Builder;

    /**
     * @return Collection<int, StoreProduct>
     */
    public function ownSection(OwnProductSection $section, int $limit): Collection;

    public function findCentral(int $id): ?StoreProduct;

    public function findOwn(int $id): ?StoreProduct;

    public function findByCentralId(int $centralProductId): ?StoreProduct;

    /**
     * Central product ids already in the store.
     *
     * @return list<int>
     */
    public function importedCentralIds(): array;

    /**
     * Central products offered to the tenant (decision #181): published and either
     * explicitly assigned to it, or open to every store inside the store's approved
     * selling categories with their sub-categories (a store without approved categories
     * is offered only what is explicitly assigned to it, decision #197).
     *
     * @return Builder<Product>
     */
    public function offeredCentral(int $tenantId): Builder;

    /**
     * Today's chances ranking (BA §3.2): only products the platform sells above its cost
     * (cost_price < cost basis), by margin = (basis − cost_price) / basis, highest first;
     * basis = sale_price when > 0, else base_price (Product::costBasis()).
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function rankByMargin(Builder $query): Builder;

    /**
     * Dashboard store health (Figma 12:11267 hero): all store products, the active ones,
     * and own products low on stock (managed stock ≤ its min_stock, or ≤ $threshold when
     * min_stock is 0). Central stock comes from central branches and is not counted.
     *
     * @return array{total: int, active: int, low_stock: int}
     */
    public function inventoryCounts(int $threshold): array;

    /**
     * Category saturation: per central product id, how many other offered products share
     * its primary category (lowest category id it belongs to); 0 without a category.
     *
     * @param  list<int>  $productIds
     * @return array<int, int>
     */
    public function categoryPeers(int $tenantId, array $productIds): array;

    /**
     * Pending review (decision #181, computed, never stored): offered central products
     * the store neither approved (no `store_products` row) nor rejected. Filters: search,
     * category_id.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Product>
     */
    public function newCentral(int $tenantId, array $filters = []): Builder;

    /**
     * Offered central products the store neither imported nor rejected, whatever their
     * publish date (explicit imports by id, decision #205).
     *
     * @return Builder<Product>
     */
    public function undecidedCentral(int $tenantId): Builder;

    /**
     * Initial catalog sync (decision #205): undecided offered products that were already in
     * the platform catalog at the store's cut-off (`catalog_synced_at`); every undecided
     * offered product when the store has no cut-off yet. Rejected products never return.
     *
     * @return Builder<Product>
     */
    public function initialSyncCentral(Tenant $tenant): Builder;

    /**
     * Undecided products open to every store in the given categories (any level) and, unless
     * `$withDescendants` is false, every level below them: what a store gains when its
     * selling categories gain them.
     *
     * @param  list<int>  $categoryIds
     * @return Builder<Product>
     */
    public function gainedCategoriesCentral(int $tenantId, array $categoryIds, bool $withDescendants = true): Builder;

    /**
     * Selling categories (any level) that hold undecided products open to every store while
     * the store holds none of their products: a gained-category sync that never ran
     * (decision #222 repair). A category the store holds any product of is never listed, so
     * single products the vendor removed are not brought back.
     *
     * @return list<int>
     */
    public function categoriesMissingFromStore(int $tenantId): array;

    /**
     * Central ids of the store's products in the given top-level categories (with their
     * sub-categories) that the store is no longer offered: in no still-selling category and
     * not assigned to it (decision #222). Own products are never listed.
     *
     * @param  list<int>  $categoryIds
     * @return list<int>
     */
    public function lostCategoriesCentralIds(int $tenantId, array $categoryIds): array;

    /**
     * Bulk "approve": one active selection row per central product (nothing copied,
     * decision #65), sort orders from `$firstSortOrder`; ids already in the store are skipped.
     *
     * @param  list<int>  $centralIds
     * @return list<int> the new store_products ids
     */
    public function insertCentralSelections(array $centralIds, int $firstSortOrder): array;

    /**
     * Published central products the store rejected. Filters: search, category_id.
     *
     * @param  array<string, mixed>  $filters
     * @return Builder<Product>
     */
    public function rejectedCentral(array $filters = []): Builder;

    public function nextSortOrder(): int;

    /**
     * @param  list<int>  $ids  in display order
     */
    public function saveSortOrder(array $ids): void;

    /**
     * @return Collection<int, StoreProduct>
     */
    public function sortable(): Collection;

    /**
     * @param  array<int, list<string>>  $markets  country id => placements
     */
    public function syncMarkets(StoreProduct $product, array $markets): void;

    /**
     * @param  array<string, mixed>  $filters
     * @param  array<array-key, mixed>  $with  eager loads applied per chunk
     * @return LazyCollection<int, StoreProduct>
     */
    public function exportRows(array $filters, array $with = []): LazyCollection;

    /**
     * Central ids matching a name / sku search (for searches over tenant rows).
     *
     * @return list<int>
     */
    public function centralIdsMatching(string $term): array;

    /**
     * Narrow store rows to a case-insensitive name / sku search: own products on their own
     * columns, imported ones on the central product (pickers, e.g. flash-sale products).
     *
     * @param  Builder<StoreProduct>  $query
     * @return Builder<StoreProduct>
     */
    public function whereMatches(Builder $query, string $term): Builder;

    /**
     * Whether the store sells at least one product (imported central or own).
     */
    public function hasAny(): bool;

    /**
     * Light rows for category / badge placement (decision #74): id, source, central id,
     * placement columns, sort order, active.
     *
     * @return Collection<int, StoreProduct>
     */
    public function placementRows(): Collection;

    /**
     * placementRows() as plain arrays (no models; JSON lists decoded), keyed by id in store order:
     * the storefront reads every product's placement on each page.
     *
     * @return array<int, array{id: int, source: string, central_product_id: int|null, category_ids: list<int|string>|null, store_category_ids: list<int|string>|null, badge_ids: list<int|string>|null}>
     */
    public function placementData(): array;

    /**
     * Central categories of central products: central product id => category ids.
     *
     * @param  list<int>  $centralIds
     * @return array<int, list<int>>
     */
    public function centralCategoryMap(array $centralIds): array;

    /**
     * Central badges of central products (any country): central product id => badge ids.
     *
     * @param  list<int>  $centralIds
     * @return array<int, list<int>>
     */
    public function centralBadgeMap(array $centralIds): array;

    /**
     * @param  list<int>  $ids
     * @return Collection<int, StoreProduct> keyed by id
     */
    public function findManyKeyed(array $ids): Collection;

    /**
     * Orders a listing: $rankedIds (image search, best first) wins over $sort.
     *
     * @param  Builder<StoreProduct>  $query
     * @param  list<int>  $rankedIds
     * @return Builder<StoreProduct>
     */
    public function applySort(Builder $query, StoreProductSort $sort, array $rankedIds = []): Builder;

    /**
     * KPI counts of the products ($source central) / own products + inventory pages (own) (low stock = tracked,
     * above 0 and ≤ min_stock, else ≤ $threshold).
     *
     * @return array{total: int, active: int, featured: int, low_stock: int, out_of_stock: int}
     */
    public function stockCounts(int $threshold, StoreProductSource $source): array;

    /**
     * Adds (or with a negative sign removes) sold units: store product id => units; never below 0.
     *
     * @param  array<int, int>  $units
     */
    public function adjustSoldCounts(array $units, int $sign): void;
}
