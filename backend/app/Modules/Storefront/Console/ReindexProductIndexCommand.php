<?php

namespace App\Modules\Storefront\Console;

use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Storefront\Repositories\Contracts\ProductIndexRepositoryContract;
use App\Modules\Storefront\Repositories\Contracts\StorefrontCatalogRepositoryContract;
use App\Modules\Storefront\Services\Catalog\ProductIndexer;
use App\Modules\Storefront\Support\ProductIndexQueue;
use Illuminate\Console\Command;
use Throwable;

/**
 * Backfills / reconciles the storefront product index (decision #223) of every active store
 * (or the given ids): drops rows of removed or hidden products, then queues every product in
 * chunks of ProductIndexer::CHUNK as one batch per store on the `index` queue. Run once on
 * deploy; --sync prices in this process, chunk by chunk (no worker needed, bounded memory).
 */
class ReindexProductIndexCommand extends Command
{
    protected $signature = 'storefront:reindex
        {--tenant=* : Only these store ids}
        {--sync : Index in this process instead of queueing}';

    protected $description = 'Backfill the storefront product index of every store in small chunks';

    public function handle(): int
    {
        $ids = array_values(array_filter(array_map('intval', (array) $this->option('tenant'))));
        $sync = (bool) $this->option('sync');

        Tenant::query()
            ->where('status', TenantStatus::Active->value)
            ->when($ids !== [], fn ($query) => $query->whereKey($ids))
            ->orderBy('id')
            ->each(function (Tenant $tenant) use ($sync): void {
                try {
                    $tenant->run(function () use ($tenant, $sync): void {
                        $tenantId = (int) $tenant->getTenantKey();
                        $started = microtime(true);
                        $pruned = app(ProductIndexRepositoryContract::class)->pruneInactive();
                        $products = 0;

                        app(StorefrontCatalogRepositoryContract::class)->eachActiveIdChunk(ProductIndexer::CHUNK, function (array $chunk) use ($tenantId, $sync, &$products): void {
                            $products += count($chunk);
                            $sync ? app(ProductIndexer::class)->reindex($chunk) : ProductIndexQueue::touch($tenantId, $chunk);
                        });

                        ProductIndexQueue::flush();
                        $this->components->info(sprintf('Store %d: %d products %s, %d stale rows removed (%.1f s, peak %d MB).', $tenantId, $products, $sync ? 'indexed' : 'queued', $pruned, microtime(true) - $started, intdiv(memory_get_peak_usage(true), 1048576)));
                    });
                } catch (Throwable $exception) {
                    report($exception);
                    $this->components->warn("Store {$tenant->id}: {$exception->getMessage()}");
                }
            });

        return self::SUCCESS;
    }
}
