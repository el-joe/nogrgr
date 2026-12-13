<?php

namespace App\Modules\Storefront\Repositories\Contracts;

use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Commerce\Models\OrderItem;
use App\Shared\Repositories\Contracts\RepositoryContract;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Storefront reads of the store catalog (tenant store_products ⊕ central categories) and
 * of the order lines used for "best selling" rankings. Product content is merged by
 * Catalog\Services\Vendor\StoreCatalogReader; this repository only selects rows.
 *
 * @extends RepositoryContract<StoreProduct>
 */
interface StorefrontCatalogRepositoryContract extends RepositoryContract
{
    /**
     * Active store products in store order, with every StoreCatalogReader relation, in chunks.
     *
     * @param  callable(Collection<int, StoreProduct>): void  $callback
     */
    public function eachActiveChunk(int $size, callable $callback): void;

    public function findActive(int $id): ?StoreProduct;

    /**
     * Active store products among these ids, in store order, with every StoreCatalogReader relation.
     *
     * @param  list<int>  $ids
     * @return Collection<int, StoreProduct>
     */
    public function activeByIds(array $ids): Collection;

    /**
     * Ids of every active store product, by id, in chunks (index backfill).
     *
     * @param  callable(list<int>): void  $callback
     */
    public function eachActiveIdChunk(int $size, callable $callback): void;

    /**
     * Store product ids (active or not) of these central products.
     *
     * @param  list<int>  $centralIds
     * @return list<int>
     */
    public function idsForCentral(array $centralIds): array;

    /**
     * Query of units sold per store product since a date (`store_product_id`, `units`), to join in SQL.
     *
     * @return Builder<OrderItem>
     */
    public function unitsSoldQuery(CarbonInterface $since): Builder;

    /**
     * Units sold per store product since a date (orders that were paid, not cancelled/refunded).
     *
     * @return array<int, int> store_product_id => units
     */
    public function unitsSoldSince(CarbonInterface $since): array;

    /**
     * Active central categories (menu + listing pages), ordered for the tree.
     *
     * @return Collection<int, Category>
     */
    public function activeCategories(): Collection;
}
