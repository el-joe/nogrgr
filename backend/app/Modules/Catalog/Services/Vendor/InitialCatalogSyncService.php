<?php

namespace App\Modules\Catalog\Services\Vendor;

use App\Modules\Catalog\DTOs\Vendor\InitialCatalogSyncResult;
use App\Modules\Catalog\Enums\StoreProductChange;
use App\Modules\Catalog\Events\Store\StoreProductsChanged;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRejectionRepositoryContract;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRepositoryContract;
use App\Modules\Catalog\Support\StoreSellingCategories;
use App\Modules\Platform\Models\Tenant;
use App\Shared\Services\BaseService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Initial catalog sync (client decision #205, old `TenantCatalogSyncService` onboarding
 * "initial catalog" behaviour): the central products that are published and offered to a
 * store when it opens (explicit assignments + approved categories, or every category on an
 * "All categories" plan — #181 b, #197, #201) join it directly as active selection rows,
 * exactly what Approve writes (#65, nothing copied). The moment is recorded as the store's
 * cut-off (`catalog_synced_at` + the approved categories at that moment); New products then
 * lists only what the platform offers after it.
 *
 * Scales by id chunks: one central id query and one bulk insert per chunk, one
 * `StoreProductsChanged` (= one product index bump, one pending-count reset) at the end, no
 * new-products notification. Idempotent: a re-run keeps the first cut-off and adds only the
 * missing products; rejected products are never re-added.
 */
class InitialCatalogSyncService extends BaseService
{
    public const CHUNK = 1000;

    public function __construct(
        private readonly StoreProductRepositoryContract $store,
        private readonly StoreProductRejectionRepositoryContract $rejections,
        private readonly NewProductReviewService $review,
    ) {}

    /**
     * @param  CarbonInterface|null  $cutoff  used only when the store has none yet (default now)
     */
    public function sync(Tenant $tenant, ?CarbonInterface $cutoff = null, bool $dryRun = false): InitialCatalogSyncResult
    {
        $started = hrtime(true);
        $cutoffWasSet = $tenant->catalog_synced_at === null;

        if ($cutoffWasSet) {
            $tenant->forceFill([
                'catalog_synced_at' => $cutoff ?? now(),
                'catalog_sync_category_ids' => StoreSellingCategories::approved($tenant),
            ]);

            if (! $dryRun) {
                // Saving a tenant drops its cached host resolution, which needs the domains.
                $tenant->loadMissing('domains')->save();
            }
        }

        $effectiveCutoff = $tenant->catalog_synced_at;

        [$imported, $rejectedKept] = $tenant->run(fn (): array => $dryRun ? $this->count($tenant) : $this->import($tenant, $this->store->initialSyncCentral($tenant)));

        if ($dryRun && $cutoffWasSet) {
            $tenant->forceFill(['catalog_synced_at' => null, 'catalog_sync_category_ids' => null]);
            $tenant->syncOriginal();
        }

        return new InitialCatalogSyncResult(
            tenantId: (int) $tenant->getTenantKey(),
            imported: $imported,
            rejectedKept: $rejectedKept,
            cutoff: $effectiveCutoff,
            cutoffWasSet: $cutoffWasSet,
            dryRun: $dryRun,
            durationMs: (int) round((hrtime(true) - $started) / 1_000_000),
        );
    }

    /**
     * Approved categories change (ADM-018i): the undecided products open to every store in the
     * gained top-level categories join the store directly, like the initial sync (client bug
     * report 2026-12-10, amends #205 c); rejected products stay out. Returns the number added.
     *
     * @param  list<int>  $categoryIds
     */
    public function syncGainedCategories(Tenant $tenant, array $categoryIds): int
    {
        if ($categoryIds === []) {
            return 0;
        }

        return $tenant->run(fn (): int => $this->import($tenant, $this->store->gainedCategoriesCentral((int) $tenant->getTenantKey(), $categoryIds))[0]);
    }

    /**
     * Repair (decision #222 amended 2026-12-14): the selling categories, at any level, whose
     * products never reached the store (a gained-category sync that was skipped or never ran)
     * get them now, exactly as syncGainedCategories() would. Categories the store already holds
     * any product of are left alone, so products the vendor removed or rejected stay out.
     * Idempotent: a second run finds nothing missing.
     *
     * @return array{categories: list<int>, imported: int}
     */
    public function syncMissingCategories(Tenant $tenant, bool $dryRun = false): array
    {
        return $tenant->run(function () use ($tenant, $dryRun): array {
            $tenantId = (int) $tenant->getTenantKey();
            $missing = $this->store->categoriesMissingFromStore($tenantId);

            if ($missing === []) {
                return ['categories' => [], 'imported' => 0];
            }

            // Only the missing categories themselves: a child the store already holds keeps the vendor's choices.
            $products = $this->store->gainedCategoriesCentral($tenantId, $missing, withDescendants: false);

            return ['categories' => $missing, 'imported' => $dryRun ? $products->count() : $this->import($tenant, $products)[0]];
        });
    }

    /**
     * Lost categories (decision #222): the store's central products that are no longer in any
     * selling category and not assigned to it leave the store (rows deleted like Remove, so a
     * re-add imports them again; content overrides are keyed by central id and survive). Own
     * products and explicitly assigned ones stay. Returns the number removed.
     *
     * @param  list<int>  $categoryIds
     */
    public function syncLostCategories(Tenant $tenant, array $categoryIds): int
    {
        if ($categoryIds === []) {
            return 0;
        }

        return $tenant->run(function () use ($tenant, $categoryIds): int {
            $central = $this->store->lostCategoriesCentralIds((int) $tenant->getTenantKey(), $categoryIds);

            if ($central === []) {
                return 0;
            }

            $rows = $this->store->query()->whereIn('central_product_id', $central);
            $ids = (clone $rows)->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
            $rows->delete();

            event(new StoreProductsChanged((int) $tenant->getTenantKey(), StoreProductChange::Removed, $ids, $central));
            $this->review->forgetPendingCount();

            return count($ids);
        });
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function count(Tenant $tenant): array
    {
        return [$this->store->initialSyncCentral($tenant)->count(), $this->rejections->count()];
    }

    /**
     * @param  Builder<Product>  $products
     * @return array{0: int, 1: int}
     */
    private function import(Tenant $tenant, Builder $products): array
    {
        $created = [];
        $sort = $this->store->nextSortOrder();

        $products
            ->select('products.id')
            ->chunkById(self::CHUNK, function (Collection $products) use (&$created, &$sort): void {
                $ids = $products->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

                $this->transaction(function () use ($ids, &$created, &$sort): void {
                    $new = $this->store->insertCentralSelections($ids, $sort);
                    $sort += count($ids);
                    array_push($created, ...$new);
                }, $this->store->query()->getModel()->getConnectionName());
            }, 'products.id', 'id');

        if ($created !== []) {
            event(new StoreProductsChanged((int) $tenant->getTenantKey(), StoreProductChange::Imported, $created));
        }

        // The cut-off changes what counts as pending even when nothing was missing.
        $this->review->forgetPendingCount();

        return [count($created), $this->rejections->count()];
    }
}
