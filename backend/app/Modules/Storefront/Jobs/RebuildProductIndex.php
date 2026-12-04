<?php

namespace App\Modules\Storefront\Jobs;

use App\Modules\Storefront\Services\Catalog\ProductIndex;
use App\Modules\Storefront\Services\StorefrontContext;
use App\Shared\Support\Concerns\RunsOnLongQueue;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Rebuilds the storefront product index of one store, shopping country, visibility country
 * and language after a shopper was served the previous (stale) build: shoppers never wait
 * for a build of a large catalog. Tenant context comes back through stancl's queue
 * bootstrapper; one pending rebuild per index (unique), a rebuild already done is skipped.
 */
class RebuildProductIndex implements ShouldBeUnique, ShouldQueue
{
    use Queueable, RunsOnLongQueue;

    public int $tries = 1;

    public int $timeout = 600;

    public int $uniqueFor = 600;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $countryId,
        public readonly ?int $visibilityCountryId,
        public readonly string $locale,
    ) {
        $this->onLongQueue();
    }

    public function uniqueId(): string
    {
        return $this->tenantId.':'.$this->countryId.':'.($this->visibilityCountryId ?? 0).':'.$this->locale;
    }

    public function handle(StorefrontContext $context, ProductIndex $index): void
    {
        app()->setLocale($this->locale);
        $context->pinCountries($this->countryId, $this->visibilityCountryId);
        $index->rebuildIfStale();
    }
}
