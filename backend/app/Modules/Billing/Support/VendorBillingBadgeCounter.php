<?php

namespace App\Modules\Billing\Support;

use App\Modules\Billing\Enums\SubscriptionStatus;
use App\Modules\Billing\Repositories\Contracts\InvoiceRepositoryContract;
use App\Modules\Billing\Repositories\Contracts\SubscriptionRepositoryContract;
use App\Modules\Identity\Models\VendorStaff;
use App\Shared\Navigation\Contracts\PanelBadgeCounter;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Vendor sidebar (central billing tables, filtered by the store):
 *   "finance.invoices"     unpaid invoices of the store (pay from the invoice page);
 *   "finance.subscription" 1 while the current subscription is past due.
 */
final class VendorBillingBadgeCounter implements PanelBadgeCounter
{
    public function __construct(
        private readonly InvoiceRepositoryContract $invoices,
        private readonly SubscriptionRepositoryContract $subscriptions,
    ) {}

    public function surface(): string
    {
        return 'vendor';
    }

    public function counts(?Authenticatable $user): array
    {
        $tenantId = tenancy()->initialized ? tenant()?->getTenantKey() : null;

        if (! $user instanceof VendorStaff || $tenantId === null) {
            return [];
        }

        $counts = [];

        if ($user->can('finance.invoices.view')) {
            $counts['finance.invoices'] = $this->invoices->countUnpaid(['tenant_id' => (int) $tenantId]);
        }

        if ($user->can('finance.subscription.view')) {
            $counts['finance.subscription'] = $this->subscriptions->currentFor((int) $tenantId)?->status === SubscriptionStatus::PastDue ? 1 : 0;
        }

        return $counts;
    }
}
