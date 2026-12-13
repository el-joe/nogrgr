<?php

namespace App\Modules\Storefront\Support;

use App\Modules\Storefront\Jobs\FanOutProductReindex;
use App\Modules\Storefront\Jobs\ReindexStoreProducts;
use App\Modules\Storefront\Services\Catalog\ProductIndexer;
use Illuminate\Support\Facades\Bus;

/**
 * Entry point for keeping the storefront product index current (decision #224). Changes are
 * collected during a request / job / command and queued once at its end (defer), as chunks of
 * ProductIndexer::CHUNK products; several chunks go as one Bus batch. Nothing is priced here.
 */
final class ProductIndexQueue
{
    /** Queue of the reindex jobs, run by Horizon supervisor-index (config/horizon.php). */
    public const QUEUE = 'index';

    /** Seconds a queued reindex waits, so a burst of saves of one product runs once. */
    private const DELAY = 3;

    /** @var array<int, array<int, true>> tenant id => store product ids waiting for the flush */
    private static array $pending = [];

    /**
     * Reindexes these store products of a store once the current request / job ends.
     *
     * @param  list<int>  $ids
     */
    public static function touch(int $tenantId, array $ids): void
    {
        foreach ($ids as $id) {
            if ((int) $id > 0) {
                self::$pending[$tenantId][(int) $id] = true;
            }
        }

        // A sync queue (tests, local without a worker) means "now": index before the caller reads.
        if (config('queue.default') === 'sync') {
            self::flush();

            return;
        }

        // Named: however many saves, the flush runs once when the request / job / command ends.
        defer(static fn () => self::flush(), 'storefront-product-index', true);
    }

    /**
     * Reindexes every product of a store (null = of every active store), in batches of chunks.
     */
    public static function store(?int $tenantId): void
    {
        FanOutProductReindex::dispatch($tenantId === null ? null : [$tenantId], true)->delay(now()->addSeconds(self::DELAY * 10));
    }

    public static function flush(): void
    {
        $pending = self::$pending;
        self::$pending = [];

        foreach ($pending as $tenantId => $ids) {
            self::dispatch($tenantId, array_keys($ids));
        }
    }

    /**
     * Queues reindex chunks now (one job, or a batch of chunk jobs).
     *
     * @param  list<int>  $ids
     */
    public static function dispatch(int $tenantId, array $ids): void
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        $jobs = array_map(static fn (array $chunk): ReindexStoreProducts => new ReindexStoreProducts($tenantId, $chunk), array_chunk($ids, ProductIndexer::CHUNK));

        if (count($jobs) === 1) {
            dispatch($jobs[0]->delay(now()->addSeconds(self::DELAY)));
        } elseif ($jobs !== []) {
            Bus::batch($jobs)->name('storefront-index:'.$tenantId)->onQueue(self::QUEUE)->allowFailures()->dispatch();
        }
    }

    /**
     * Runs $callback in the store's tenant context (queued jobs may start without it).
     */
    public static function inTenant(int $tenantId, callable $callback): mixed
    {
        if (tenancy()->initialized && (int) tenant()?->getTenantKey() === $tenantId) {
            return $callback();
        }

        $tenant = tenancy()->find($tenantId);

        return $tenant === null ? null : $tenant->run($callback);
    }
}
