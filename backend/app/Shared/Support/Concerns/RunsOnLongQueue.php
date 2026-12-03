<?php

namespace App\Shared\Support\Concerns;

use App\Shared\Support\LongQueue;

/**
 * For a queued job (Queueable) whose $timeout is above a minute: call onLongQueue() in
 * the constructor so it is dispatched on the long Redis connection (see LongQueue).
 */
trait RunsOnLongQueue
{
    protected function onLongQueue(string $queue = LongQueue::QUEUE): void
    {
        $connection = LongQueue::connection();

        if ($connection !== null) {
            $this->onConnection($connection);
        }

        $this->onQueue($queue);
    }
}
