<?php

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Repositories\Contracts\InvoiceRepositoryContract;
use App\Modules\Billing\Repositories\Contracts\SubscriptionRepositoryContract;
use App\Modules\Identity\Models\Owner;
use App\Shared\Navigation\Contracts\PanelBadgeCounter;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Owner portal sidebar (across the owner's stores, central tables):
 *   "subscriptions" past-due subscriptions;
 *   "invoices"      unpaid invoices.
 */
final class OwnerBillingBadgeCounter implements PanelBadgeCounter
{
    public function __construct(
        private readonly InvoiceRepositoryContract $invoices,
        private readonly SubscriptionRepositoryContract $subscriptions,
    ) {}

    public function surface(): string
    {
        return 'owner';
    }

    public function counts(?Authenticatable $user): array
    {
        if (! $user instanceof Owner || ! $user->can('owner.portal')) {
            return [];
        }

        $scope = ['owner_id' => (int) $user->getKey()];

        return [
            'subscriptions' => $this->subscriptions->countPastDue($scope),
            'invoices' => $this->invoices->countUnpaid($scope),
        ];
    }
}
