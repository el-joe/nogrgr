<?php

namespace App\Shared\Support;

use Illuminate\Bus\PendingBatch;

/**
 * Jobs that may run longer than a minute (AI runs, the video ad, imports, provisioning,
 * cache tools, shipping recompute) go to their own Redis connection `redis-long`, whose
 * `retry_after` (REDIS_LONG_QUEUE_RETRY_AFTER, 1900 s) is above the longest job timeout
 * (1800 s) — on the normal `redis` connection (retry_after 90 s) Redis would hand a
 * still-running job to a second worker. Horizon runs it with `supervisor-long`
 * (config/horizon.php), so the short queues are never blocked by them.
 *
 * Off Redis (tests: sync, a database queue in dev) the connection is left as configured
 * and only the queue name is set.
 */
final class LongQueue
{
    public const CONNECTION = 'redis-long';

    public const QUEUE = 'long';

    public const PROVISIONING = 'provisioning';

    /**
     * The long connection when the app queues on Redis, null otherwise (keep the default).
     */
    public static function connection(): ?string
    {
        return config('queue.default') === 'redis' && config('queue.connections.'.self::CONNECTION) !== null
            ? self::CONNECTION
            : null;
    }

    /**
     * Batches push their jobs on the batch's connection / queue, not the jobs' own.
     */
    public static function batch(PendingBatch $batch, string $queue = self::QUEUE): PendingBatch
    {
        $connection = self::connection();

        if ($connection !== null) {
            $batch->onConnection($connection);
        }

        return $batch->onQueue($queue);
    }
}
