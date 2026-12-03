<?php

namespace App\Modules\Catalog\Listeners;

use App\Modules\Catalog\Jobs\SyncInitialStoreCatalog;
use App\Modules\Platform\Events\TenantProvisioned;

/**
 * A freshly provisioned store receives the catalog that exists at that moment directly
 * (decision #205); New products starts empty and only lists what is offered later.
 */
class SyncCatalogOnStoreProvisioned
{
    public function handle(TenantProvisioned $event): void
    {
        if ($event->tenant->catalog_synced_at === null) {
            SyncInitialStoreCatalog::dispatch((int) $event->tenant->getTenantKey());
        }
    }
}
