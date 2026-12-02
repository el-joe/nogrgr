<?php

namespace App\Modules\Catalog\Listeners;

use App\Modules\Catalog\Events\ProductOfferedToStores;
use App\Modules\Catalog\Jobs\SendNewProductsDigest;
use App\Modules\Catalog\Support\NewProductsDigestBuffer;

/**
 * A central product was offered to stores (decision #181): remember it and make sure ONE
 * digest job is waiting. The job runs after a short quiet window, so a bulk publish of 200
 * products ends in one "N new products await your review" notification per store instead
 * of 200 (the old system sent one e-mail per product per store).
 */
class NotifyStoresOfOfferedProduct
{
    public function __construct(private readonly NewProductsDigestBuffer $buffer) {}

    public function handle(ProductOfferedToStores $event): void
    {
        $this->buffer->add($event);

        SendNewProductsDigest::dispatch()->delay(now()->addSeconds(SendNewProductsDigest::QUIET_SECONDS));
    }
}
