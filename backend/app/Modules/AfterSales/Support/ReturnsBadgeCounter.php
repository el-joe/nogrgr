<?php

namespace App\Modules\AfterSales\Support;

use App\Modules\AfterSales\Repositories\Contracts\RefundRepositoryContract;
use App\Modules\AfterSales\Repositories\Contracts\ReturnRequestRepositoryContract;
use App\Modules\Identity\Models\Admin;
use App\Shared\Navigation\Contracts\PanelBadgeCounter;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Admin sidebar (central return_requests / refunds tables):
 *   "returns" open return requests of every store;
 *   "refunds" refunds waiting on a person (pending or failed).
 */
class ReturnsBadgeCounter implements PanelBadgeCounter
{
    public function __construct(
        private readonly ReturnRequestRepositoryContract $returns,
        private readonly RefundRepositoryContract $refunds,
    ) {}

    public function surface(): string
    {
        return 'admin';
    }

    public function counts(?Authenticatable $user): array
    {
        if (! $user instanceof Admin) {
            return [];
        }

        $counts = [];

        if ($user->can('returns.view')) {
            $counts['returns'] = $this->returns->openCount();
        }

        if ($user->can('refunds.view')) {
            $counts['refunds'] = $this->refunds->countNeedingAction();
        }

        return $counts;
    }
}
