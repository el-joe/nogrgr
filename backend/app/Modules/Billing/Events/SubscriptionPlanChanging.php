<?php

namespace App\Modules\Billing\Events;

use App\Modules\Billing\Models\Plan;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A store is about to move to another plan (new subscription replaces the open one). Fired
 * synchronously inside the subscribe transaction, BEFORE the old subscription is expired,
 * so listeners can still compare the previous plan with the new one (decision #201:
 * "All categories" → limited keeps the categories the store had).
 */
final class SubscriptionPlanChanging
{
    use Dispatchable;

    public function __construct(
        public readonly int $tenantId,
        public readonly ?Plan $previousPlan,
        public readonly Plan $newPlan,
    ) {}
}
