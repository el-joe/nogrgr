<?php

namespace App\Modules\Catalog\Jobs;

use App\Modules\Catalog\Services\Vendor\InitialCatalogSyncService;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * The store's selling categories changed (decision #222, queued by the Tenant `updated` hook
 * in the Catalog module): the gained categories' products join the store, the products that
 * left every selling category leave it. Safe to retry (idempotent insert / delete).
 *
 * Default queue, not the long one (2026-12-14): one store's categories are a few chunked
 * inserts (seconds even for a whole catalog), and on the long queue the sync waited behind
 * product index rebuilds / AI jobs for hours, so the vendor saw nothing arrive.
 */
class SyncStoreSellingCategories implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 55;

    /** @var list<int> */
    public array $backoff = [30, 120];

    /**
     * @param  list<int>  $categoryIds  gained category ids (any level)
     * @param  list<int>  $removedIds  lost category ids (any level)
     */
    public function __construct(public readonly int $tenantId, public readonly array $categoryIds, public readonly array $removedIds = []) {}

    public function handle(InitialCatalogSyncService $sync): void
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if (! $tenant instanceof Tenant || $tenant->status !== TenantStatus::Active) {
            return;
        }

        Log::info('catalog.selling-categories-sync', [
            'tenant_id' => $this->tenantId,
            'added' => $this->categoryIds,
            'removed' => $this->removedIds,
            'removed_products' => $sync->syncLostCategories($tenant, $this->removedIds),
            'imported' => $sync->syncGainedCategories($tenant, $this->categoryIds),
        ]);
    }
}
