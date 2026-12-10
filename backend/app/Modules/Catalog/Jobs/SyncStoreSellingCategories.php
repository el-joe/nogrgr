<?php

namespace App\Modules\Catalog\Jobs;

use App\Modules\Catalog\Services\Vendor\InitialCatalogSyncService;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use App\Shared\Support\Concerns\RunsOnLongQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * The store's selling categories changed (decision #222, queued by the Tenant `updated` hook
 * in the Catalog module): the gained categories' products join the store, the products that
 * left every selling category leave it. Safe to retry (idempotent insert / delete).
 */
class SyncStoreSellingCategories implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable, RunsOnLongQueue;

    public int $tries = 3;

    public int $timeout = 900;

    /** @var list<int> */
    public array $backoff = [30, 120];

    /**
     * @param  list<int>  $categoryIds  gained top-level category ids
     * @param  list<int>  $removedIds  lost top-level category ids
     */
    public function __construct(public readonly int $tenantId, public readonly array $categoryIds, public readonly array $removedIds = [])
    {
        $this->onLongQueue();
    }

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
