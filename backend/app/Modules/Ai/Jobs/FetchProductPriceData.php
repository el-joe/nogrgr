<?php

namespace App\Modules\Ai\Jobs;

use App\Modules\Ai\Models\StoreProductPriceData;
use App\Modules\Ai\Services\PriceFinder\PriceFinderService;
use App\Modules\Ai\Services\Product\ProductAiRunService;
use App\Shared\Support\Concerns\RunsOnLongQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * "Fetch AI price data" of one store product + country (dispatched in the store's tenant
 * context, so it runs tenant-aware), then settles the History run it belongs to (decision
 * #218; one job per country, they run in parallel). Not retried automatically: every
 * attempt is a paid web search; the vendor re-fetches from the product modal.
 */
class FetchProductPriceData implements ShouldQueue
{
    use Queueable, RunsOnLongQueue;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public readonly int $priceDataId)
    {
        $this->onLongQueue();
    }

    public function handle(PriceFinderService $finder, ProductAiRunService $runs): void
    {
        try {
            $finder->run($this->priceDataId);
        } finally {
            $runId = StoreProductPriceData::query()->whereKey($this->priceDataId)->value('run_id');

            if ($runId !== null) {
                $runs->syncPrice((int) $runId);
            }
        }
    }
}
