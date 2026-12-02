<?php

namespace App\Modules\Catalog\Listeners;

use App\Modules\Catalog\Enums\StoreProductChange;
use App\Modules\Catalog\Events\Store\StoreProductsChanged;
use App\Modules\Catalog\Services\Vendor\NewProductReviewService;

/**
 * Products joined or left the store (import from any page, removal): the cached pending
 * review count of the store is recounted on its next read (decision #181).
 */
class ForgetNewProductsCount
{
    public function __construct(private readonly NewProductReviewService $review) {}

    public function handle(StoreProductsChanged $event): void
    {
        if (tenancy()->initialized && in_array($event->change, [StoreProductChange::Imported, StoreProductChange::Removed], true)) {
            $this->review->forgetPendingCount();
        }
    }
}
