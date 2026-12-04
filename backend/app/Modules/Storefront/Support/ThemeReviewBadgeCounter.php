<?php

namespace App\Modules\Storefront\Support;

use App\Modules\Identity\Models\Admin;
use App\Modules\Storefront\Repositories\Contracts\CustomThemeRepositoryContract;
use App\Shared\Navigation\Contracts\PanelBadgeCounter;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Admin sidebar "storefront.theme-review": custom theme versions waiting for review.
 */
final class ThemeReviewBadgeCounter implements PanelBadgeCounter
{
    public const KEY = 'storefront.theme-review';

    public function __construct(private readonly CustomThemeRepositoryContract $themes) {}

    public function surface(): string
    {
        return 'admin';
    }

    public function counts(?Authenticatable $user): array
    {
        return $user instanceof Admin && $user->can('storefront.theme-reviews.view')
            ? [self::KEY => $this->themes->countPendingReview()]
            : [];
    }
}
