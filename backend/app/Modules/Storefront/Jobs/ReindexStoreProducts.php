<?php

namespace App\Modules\Storefront\Jobs;

use App\Modules\Storefront\Services\Catalog\ProductIndexer;
use App\Modules\Storefront\Support\ProductIndexQueue;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Re-prices at most ProductIndexer::CHUNK store products of one store into the storefront
 * product index (decision #223): a few seconds and a few MB, on the `index` queue (Horizon
 * supervisor-index, one worker). Identical pending chunks run once (unique).
 */
class ReindexStoreProducts implements ShouldBeUnique, ShouldQueue
{
    use Batchable, Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public int $uniqueFor = 600;

    /**
     * @param  list<int>  $ids  store product ids
     */
    public function __construct(
        public readonly int $tenantId,
        public readonly array $ids,
    ) {
        $this->onQueue(ProductIndexQueue::QUEUE);
    }

    public function uniqueId(): string
    {
        return $this->tenantId.':'.md5(implode(',', $this->ids));
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function handle(ProductIndexer $indexer): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        ProductIndexQueue::inTenant($this->tenantId, fn () => $indexer->reindex($this->ids));
    }
}
