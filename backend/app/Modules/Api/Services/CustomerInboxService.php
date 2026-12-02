<?php

namespace App\Modules\Api\Services;

use App\Modules\Identity\Models\Customer;
use App\Modules\Notifications\Models\PanelNotificationRecord;
use App\Modules\Notifications\Repositories\Contracts\TenantNotificationRepositoryContract;
use App\Modules\Notifications\Support\CustomerUnreadCounter;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Customer notifications inbox of the app (store DB `notifications`, the database channel
 * of every customer notification): newest first, unread filter, unread count (cached,
 * shared with the storefront bell), read one, read all, delete one. Another customer's row answers null (404).
 */
class CustomerInboxService
{
    public function __construct(
        private readonly TenantNotificationRepositoryContract $notifications,
        private readonly CustomerUnreadCounter $counter,
    ) {}

    /**
     * @return LengthAwarePaginator<int, PanelNotificationRecord>
     */
    public function page(Customer $customer, bool $unreadOnly, int $perPage, int $page): LengthAwarePaginator
    {
        return $this->notifications->queryFor($customer)
            ->when($unreadOnly, static fn ($query) => $query->whereNull('read_at'))
            ->latest()
            ->paginate($perPage, ['*'], 'page', $page);
    }

    public function unreadCount(Customer $customer): int
    {
        return $this->counter->count($customer);
    }

    public function markRead(Customer $customer, string $id): ?PanelNotificationRecord
    {
        $record = $this->notifications->findFor($customer, $id);

        if ($record !== null && $record->read_at === null) {
            $record->markAsRead();
            $this->counter->forget($customer);
        }

        return $record;
    }

    public function markAllRead(Customer $customer): int
    {
        $updated = $this->notifications->markAllRead($customer);
        $this->counter->forget($customer);

        return $updated;
    }

    public function delete(Customer $customer, string $id): bool
    {
        $record = $this->notifications->findFor($customer, $id);

        if ($record === null) {
            return false;
        }

        $record->delete();
        $this->counter->forget($customer);

        return true;
    }
}
