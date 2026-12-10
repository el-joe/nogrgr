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
 * An approved categories change request (ADM-018i): the products of the gained categories
 * join the store's catalog, so its storefront shows them. Safe to retry (idempotent insert).
 */
class SyncGainedStoreCategories implements ShouldQueue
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
     */
    public function __construct(public readonly int $tenantId, public readonly array $categoryIds)
    {
        $this->onLongQueue();
    }

    public function handle(InitialCatalogSyncService $sync): void
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if (! $tenant instanceof Tenant || $tenant->status !== TenantStatus::Active) {
            return;
        }

        Log::info('catalog.categories-gained-sync', [
            'tenant_id' => $this->tenantId,
            'categories' => $this->categoryIds,
            'imported' => $sync->syncGainedCategories($tenant, $this->categoryIds),
        ]);
    }
}
