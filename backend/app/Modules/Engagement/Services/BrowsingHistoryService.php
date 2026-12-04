<?php

namespace App\Modules\Engagement\Services;

use App\Modules\Engagement\Models\BrowsingHistoryEntry;
use App\Modules\Engagement\Repositories\Contracts\BrowsingHistoryRepositoryContract;
use App\Modules\Identity\Models\Customer;
use Illuminate\Database\Eloquent\Collection;

/**
 * Account › Browsing history: signed-in customers only, last 100 products, newest first.
 */
class BrowsingHistoryService
{
    public const KEEP = 100;

    public function __construct(private readonly BrowsingHistoryRepositoryContract $history) {}

    public function record(Customer $customer, int $storeProductId): void
    {
        $this->history->record($customer->id, $storeProductId, self::KEEP);
    }

    /**
     * @return Collection<int, BrowsingHistoryEntry>
     */
    public function forCustomer(Customer $customer): Collection
    {
        return $this->history->latest($customer->id, self::KEEP);
    }

    public function remove(Customer $customer, int $storeProductId): void
    {
        $this->history->remove($customer->id, $storeProductId);
    }

    public function clear(Customer $customer): void
    {
        $this->history->clear($customer->id);
    }
}
