<?php

namespace App\Modules\Catalog\Jobs;

use App\Modules\Catalog\Services\Vendor\InitialCatalogSyncService;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use App\Shared\Support\Concerns\RunsOnLongQueue;
use App\Shared\Support\LongQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * The store's first catalog (decision #205), queued on the provisioning queue of the long
 * Redis connection right after the store is provisioned. Safe to retry: the sync is
 * idempotent and keeps the first cut-off.
 */
class SyncInitialStoreCatalog implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable, RunsOnLongQueue;

    public int $tries = 3;

    public int $timeout = 900;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public int $uniqueFor = 900;

    public function __construct(public readonly int $tenantId)
    {
        $this->onLongQueue(LongQueue::PROVISIONING);
    }

    public function uniqueId(): string
    {
        return 'catalog-initial-sync:'.$this->tenantId;
    }

    public function handle(InitialCatalogSyncService $sync): void
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if (! $tenant instanceof Tenant || $tenant->status !== TenantStatus::Active) {
            return;
        }

        $result = $sync->sync($tenant);

        Log::info('catalog.initial-sync', [
            'tenant_id' => $result->tenantId,
            'imported' => $result->imported,
            'duration_ms' => $result->durationMs,
        ]);
    }
}
