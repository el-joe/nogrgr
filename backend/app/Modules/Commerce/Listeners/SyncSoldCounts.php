<?php

namespace App\Modules\Commerce\Listeners;

use App\Modules\Commerce\Events\OrderStatusChanged;
use App\Modules\Commerce\Services\Orders\SoldCountService;

/**
 * Every order status change (placement, payment, COD processing, cancel, refund, return) brings
 * the sold counts in line with the new status (decision #188). Fired in the store's tenant
 * context after commit; the service is idempotent.
 */
class SyncSoldCounts
{
    public function __construct(private readonly SoldCountService $soldCounts) {}

    public function handle(OrderStatusChanged $event): void
    {
        $this->soldCounts->sync((int) $event->order->getKey(), $event->to);
    }
}
