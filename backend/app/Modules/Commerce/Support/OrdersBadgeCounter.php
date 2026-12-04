<?php

namespace App\Modules\Commerce\Support;

use App\Modules\Identity\Models\Admin;
use App\Modules\Reporting\Repositories\Contracts\OrderFactRepositoryContract;
use App\Shared\Navigation\Contracts\PanelBadgeCounter;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Admin sidebar, from the central order_facts table (no store database is opened):
 *   "orders"         platform-fulfilled orders that are paid and not processed yet;
 *   "shipping-queue" the queue's "To ship" tab (pending / packed catalog orders).
 */
final class OrdersBadgeCounter implements PanelBadgeCounter
{
    public function __construct(private readonly OrderFactRepositoryContract $facts) {}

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

        if ($user->can('orders.view')) {
            $counts['orders'] = $this->facts->countAwaitingProcessing();
        }

        if ($user->can('shipping-queue.view')) {
            $counts['shipping-queue'] = $this->facts->countToShip();
        }

        return $counts;
    }
}
