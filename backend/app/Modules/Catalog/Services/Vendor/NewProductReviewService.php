<?php

namespace App\Modules\Catalog\Services\Vendor;

use App\Modules\Catalog\DTOs\Vendor\ProductReviewData;
use App\Modules\Catalog\Enums\NewProductTab;
use App\Modules\Catalog\Exceptions\StoreCatalogException;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRejectionRepositoryContract;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRepositoryContract;
use App\Modules\Catalog\Support\StoreSellingCategories;
use App\Modules\Platform\Models\Tenant;
use App\Shared\Services\BaseService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Vendor review of new central products (decision #181). A product the platform publishes
 * in a category the store sells (or assigns to the store) is not in the store until the
 * vendor decides:
 *  - pending = computed (offered, no `store_products` row, no rejection) — nothing is
 *    written to the store database while a product only waits;
 *  - approve = the existing import (one `store_products` selection row, decision #65);
 *  - reject = one `store_product_rejections` row; restore deletes it (pending again).
 * The pending count shown in the sidebar is cached per store and dropped on every decision
 * and when the platform offers new products.
 */
class NewProductReviewService extends BaseService
{
    public const COUNT_CACHE_KEY = 'catalog:new-products:pending-count';

    private const COUNT_TTL_SECONDS = 600;

    public function __construct(
        private readonly StoreProductRepositoryContract $store,
        private readonly StoreProductRejectionRepositoryContract $rejections,
        private readonly StoreCatalogService $catalog,
        private readonly StoreSellingCategories $sellingCategories,
    ) {}

    /**
     * @param  array<string, mixed>  $filters  search, category_id
     * @return Builder<Product>
     */
    public function listing(NewProductTab $tab, array $filters = []): Builder
    {
        return match ($tab) {
            NewProductTab::Pending => $this->store->newCentral(StoreCatalogService::tenantId(), $filters),
            NewProductTab::Rejected => $this->store->rejectedCentral($filters),
        };
    }

    /**
     * Products waiting for the store's decision. `$fresh` recounts and refreshes the cache
     * (the review page); otherwise the cached number is used (sidebar badge on every page).
     */
    public function pendingCount(bool $fresh = false): int
    {
        if ($fresh) {
            $count = $this->store->newCentral(StoreCatalogService::tenantId())->count();
            Cache::put(self::COUNT_CACHE_KEY, $count, self::COUNT_TTL_SECONDS);

            return $count;
        }

        return (int) Cache::remember(self::COUNT_CACHE_KEY, self::COUNT_TTL_SECONDS, fn (): int => $this->store->newCentral(StoreCatalogService::tenantId())->count());
    }

    public function rejectedCount(): int
    {
        return $this->store->rejectedCentral()->count();
    }

    public function forgetPendingCount(): void
    {
        Cache::forget(self::COUNT_CACHE_KEY);
    }

    /**
     * Approves pending products: they join the store through the import path.
     *
     * @param  list<int>|null  $centralIds  null = every pending product
     * @return int products added to the store
     */
    public function approve(?array $centralIds): int
    {
        $count = $this->catalog->import($centralIds);
        $this->forgetPendingCount();

        return $count;
    }

    /**
     * Rejects pending products. Ids that are not pending for this store (not offered,
     * already in the store, already rejected) are ignored; nothing pending = refused.
     *
     * @return int products rejected
     */
    public function reject(ProductReviewData $data): int
    {
        $pending = $this->store->newCentral(StoreCatalogService::tenantId())
            ->whereIn('products.id', $data->centralIds)
            ->pluck('products.id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        if ($pending === []) {
            throw StoreCatalogException::notPending();
        }

        $count = $this->rejections->reject($pending, $data->staffId);
        $this->forgetPendingCount();

        return $count;
    }

    /**
     * Puts rejected products back under Pending.
     *
     * @return int products restored
     */
    public function restore(ProductReviewData $data): int
    {
        $count = $this->rejections->restore($data->centralIds);

        if ($count === 0) {
            throw StoreCatalogException::notRejected();
        }

        $this->forgetPendingCount();

        return $count;
    }

    public function isRejected(int $centralProductId): bool
    {
        return $this->rejections->query()->where('central_product_id', $centralProductId)->exists();
    }

    /**
     * A product of either tab for the preview modal: pending / offered, or rejected.
     */
    public function previewable(int $centralProductId): Product
    {
        /** @var Product|null $rejected */
        $rejected = $this->store->rejectedCentral()->whereKey($centralProductId)->first();

        return $rejected ?? $this->catalog->offeredOrFail($centralProductId);
    }

    /**
     * Category filter options id => path: the store's approved categories with their
     * sub-categories (every category for a store without approved categories).
     *
     * @return array<int, string>
     */
    public function categoryOptions(): array
    {
        $options = $this->catalog->categoryOptions();
        $tenant = tenant();
        $allowed = $this->sellingCategories->expandedFor($tenant instanceof Tenant ? $tenant : null);

        return $allowed === [] ? $options : array_intersect_key($options, array_flip($allowed));
    }
}
