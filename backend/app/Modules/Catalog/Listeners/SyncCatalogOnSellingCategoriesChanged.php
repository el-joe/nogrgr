<?php

namespace App\Modules\Catalog\Listeners;

use App\Modules\Catalog\Jobs\SyncStoreSellingCategories;
use App\Modules\Catalog\Services\StoreCategoryQuota;
use App\Modules\Catalog\Support\StoreSellingCategories;
use App\Modules\Platform\Models\Tenant;

/**
 * Decision #222: whoever writes `tenants.selling_category_ids` (approved change request,
 * plan change, admin, seeders), the store's products follow — one queued sync per change
 * with the gained and lost ids (any level: a sub-category picked alone brings its subtree).
 * Skipped on an "All categories" plan (the effective list does not depend on the stored one,
 * decision #201). Not skipped before the store's initial sync any more (2026-12-14): a store
 * whose initial sync never ran lost every category change; both syncs are idempotent.
 */
final class SyncCatalogOnSellingCategoriesChanged
{
    public function __construct(private readonly StoreCategoryQuota $quota) {}

    public function handle(Tenant $tenant): void
    {
        if (! $tenant->wasChanged('selling_category_ids') || $this->quota->includesAll($tenant)) {
            return;
        }

        $before = array_values(array_unique(array_map('intval', (array) ($tenant->getOriginal('selling_category_ids') ?? []))));
        $after = StoreSellingCategories::stored($tenant);
        $added = array_values(array_diff($after, $before));
        $removed = array_values(array_diff($before, $after));

        if ($added !== [] || $removed !== []) {
            SyncStoreSellingCategories::dispatch((int) $tenant->getTenantKey(), $added, $removed)->afterCommit();
        }
    }
}
