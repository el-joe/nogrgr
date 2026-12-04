<?php

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Repositories\Contracts\SubscriptionRepositoryContract;
use App\Modules\Billing\Repositories\Contracts\TenantPayoutRepositoryContract;
use App\Modules\Identity\Models\Admin;
use App\Shared\Navigation\Contracts\PanelBadgeCounter;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Admin sidebar (central billing tables):
 *   "subscriptions"   past-due subscriptions (a renewal payment failed);
 *   "finance.payouts" platform → store payouts still open (scheduled / processing).
 */
final class BillingBadgeCounter implements PanelBadgeCounter
{
    public function __construct(
        private readonly SubscriptionRepositoryContract $subscriptions,
        private readonly TenantPayoutRepositoryContract $payouts,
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

        if ($user->can('subscriptions.view')) {
            $counts['subscriptions'] = $this->subscriptions->countPastDue();
        }

        if ($user->can('finance.payouts.view')) {
            $counts['finance.payouts'] = $this->payouts->countOpen();
        }

        return $counts;
    }
}
