<?php

namespace App\Modules\Commerce\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * The store's mandatory payment gateway requirement (decision #212: an active gateway on
 * the store's OWN keys whose connection check passed) was re-evaluated — after a gateway
 * save / connection check, or when checkout found no gateway with the store's keys.
 * Fired in the store's tenant context. Listener: Platform NotifyOfStorePaymentRequirement
 * (vendor alert once per loss on a launched store, cleared when met again).
 */
final class StorePaymentRequirementChecked
{
    use Dispatchable;

    public function __construct(
        public readonly int $tenantId,
        public readonly bool $met,
    ) {}
}
