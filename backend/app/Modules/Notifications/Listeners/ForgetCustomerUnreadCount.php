<?php

namespace App\Modules\Notifications\Listeners;

use App\Modules\Identity\Models\Customer;
use App\Modules\Notifications\Support\CustomerUnreadCounter;
use Illuminate\Notifications\Events\NotificationSent;

/**
 * A new customer inbox row (database channel) drops the cached unread count, so the
 * storefront bell shows it on the next page load.
 */
class ForgetCustomerUnreadCount
{
    public function __construct(private readonly CustomerUnreadCounter $counter) {}

    public function handle(NotificationSent $event): void
    {
        if ($event->channel === 'database' && $event->notifiable instanceof Customer) {
            $this->counter->forget($event->notifiable);
        }
    }
}
