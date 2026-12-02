<?php

namespace App\Modules\Notifications\Support;

use App\Modules\Identity\Models\Customer;
use App\Modules\Notifications\Repositories\Contracts\TenantNotificationRepositoryContract;
use Illuminate\Support\Facades\Cache;

/**
 * Unread count of a customer's notifications (storefront bell, Store app inbox): one
 * indexed count query, cached per customer for a minute in the store's cache (the cache is
 * tenant-scoped) and dropped whenever a row is added, read or deleted. Guests never reach it.
 */
final class CustomerUnreadCounter
{
    public const TTL_SECONDS = 60;

    /** @var array<int, int> per-request memo: several bells on one page cost one cache read */
    private array $memo = [];

    public function __construct(private readonly TenantNotificationRepositoryContract $notifications) {}

    public function count(Customer $customer): int
    {
        $id = (int) $customer->getKey();

        return $this->memo[$id] ??= (int) Cache::remember(self::key($id), self::TTL_SECONDS, fn (): int => $this->notifications->unreadCount($customer));
    }

    public function forget(Customer|int $customer): void
    {
        $id = $customer instanceof Customer ? (int) $customer->getKey() : $customer;
        unset($this->memo[$id]);
        Cache::forget(self::key($id));
    }

    private static function key(int $customerId): string
    {
        return 'notifications:customer-unread:'.$customerId;
    }
}
