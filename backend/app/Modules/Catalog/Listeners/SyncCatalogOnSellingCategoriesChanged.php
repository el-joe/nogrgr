<?php

namespace App\Modules\Catalog\Listeners;

use App\Modules\Catalog\Jobs\SyncStoreSellingCategories;
use App\Modules\Catalog\Services\StoreCategoryQuota;
use App\Modules\Catalog\Support\StoreSellingCategories;
use App\Modules\Platform\Models\Tenant;

/**
 * Decision #222: whoever writes `tenants.selling_category_ids` (approved change request,
 * plan change, admin, seeders), the store's products follow — one queued sync per change
 * with the gained and lost top-level ids. Skipped before the store's initial sync (that sync
 * takes the categories as they are) and on an "All categories" plan (the effective list does
 * not depend on the stored one, decision #201).
 */
final class SyncCatalogOnSellingCategoriesChanged
{
    public function __construct(private readonly StoreCategoryQuota $quota) {}

    public function handle(Tenant $tenant): void
    {
        if (! $tenant->wasChanged('selling_category_ids') || $tenant->catalog_synced_at === null || $this->quota->includesAll($tenant)) {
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
