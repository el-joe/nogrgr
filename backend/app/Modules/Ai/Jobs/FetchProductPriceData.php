<?php

namespace App\Modules\Ai\Jobs;

use App\Modules\Ai\Services\PriceFinder\PriceFinderService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * "Fetch AI price data" of one store product + country (dispatched in the store's tenant
 * context, so it runs tenant-aware). Not retried automatically: every attempt is a paid web
 * search; the vendor re-fetches from the product modal.
 */
class FetchProductPriceData implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public readonly int $priceDataId) {}

    public function handle(PriceFinderService $finder): void
    {
        $finder->run($this->priceDataId);
    }
}
