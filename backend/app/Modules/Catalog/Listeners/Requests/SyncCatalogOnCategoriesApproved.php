<?php

namespace App\Modules\Catalog\Listeners\Requests;

use App\Modules\Catalog\Enums\TenantChangeStatus;
use App\Modules\Catalog\Enums\TenantChangeType;
use App\Modules\Catalog\Events\Requests\TenantChangeReviewed;
use App\Modules\Catalog\Jobs\SyncGainedStoreCategories;

/**
 * An approved categories request brings the gained categories' products into the store.
 */
final class SyncCatalogOnCategoriesApproved
{
    public function handle(TenantChangeReviewed $event): void
    {
        $request = $event->changeRequest;

        if ($request->type === TenantChangeType::Categories && $request->status === TenantChangeStatus::Approved && $request->addedIds() !== []) {
            SyncGainedStoreCategories::dispatch((int) $request->tenant_id, $request->addedIds());
        }
    }
}
