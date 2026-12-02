<?php

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Services\Vendor\NewProductReviewService;
use App\Modules\Identity\Models\VendorStaff;
use App\Shared\Navigation\Contracts\PanelBadgeCounter;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Vendor sidebar: "New products" badge = central products waiting for the store's review
 * (decision #181). The number is cached per store (NewProductReviewService), so the badge
 * costs no query on most page loads.
 */
final class NewProductsBadgeCounter implements PanelBadgeCounter
{
    public const KEY = 'catalog-new';

    public function __construct(private readonly NewProductReviewService $review) {}

    public function surface(): string
    {
        return 'vendor';
    }

    public function counts(?Authenticatable $user): array
    {
        if (! $user instanceof VendorStaff || ! tenancy()->initialized || ! $user->can('catalog.products.manage')) {
            return [];
        }

        return [self::KEY => $this->review->pendingCount()];
    }
}
