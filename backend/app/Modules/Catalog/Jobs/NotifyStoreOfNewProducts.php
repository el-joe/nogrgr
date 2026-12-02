<?php

namespace App\Modules\Catalog\Jobs;

use App\Modules\Catalog\Notifications\RequestUpdateNotification;
use App\Modules\Catalog\Notifications\StoreRequestNotification;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRepositoryContract;
use App\Modules\Catalog\Services\Vendor\NewProductReviewService;
use App\Modules\Identity\Models\Owner;
use App\Modules\Identity\Repositories\Contracts\OwnerRepositoryContract;
use App\Modules\Identity\Repositories\Contracts\VendorStaffRepositoryContract;
use App\Modules\Notifications\Services\NotificationDispatcher;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Repositories\Contracts\TenantRepositoryContract;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * One digest notification for one store (decision #181): "N new products await your
 * review". Runs in the store's tenant context to count how many of the offered products
 * are really pending there (not already in the store, not rejected, inside its categories),
 * drops the store's cached sidebar count, then tells the staff allowed to manage products
 * (vendor bell + mail + Reverb) and the owner (central inbox + mail, or mail only when the
 * store has no owner account). Nothing is written to the store catalog.
 */
class NotifyStoreOfNewProducts implements ShouldQueue
{
    use Queueable;

    public const EVENT = 'new_products';

    public int $tries = 3;

    /**
     * @param  list<int>  $productIds  central product ids offered to the store
     */
    public function __construct(
        public readonly int $tenantId,
        public readonly array $productIds,
    ) {
        $this->onQueue('notifications');
    }

    public function handle(TenantRepositoryContract $tenants, OwnerRepositoryContract $owners, NotificationDispatcher $dispatcher): void
    {
        $tenant = $tenants->find($this->tenantId);

        if (! $tenant instanceof Tenant || $tenant->status !== TenantStatus::Active || $this->productIds === []) {
            return;
        }

        // A store whose database is not provisioned (yet) has nothing to review.
        $database = $tenant->database();

        if (! $database->manager()->databaseExists($database->getName())) {
            return;
        }

        $params = ['store' => (string) $tenant->name];

        $count = (int) $tenant->run(function () use (&$params): int {
            $count = app(StoreProductRepositoryContract::class)->newCentral($this->tenantId)->whereIn('products.id', $this->productIds)->count();

            if ($count === 0) {
                return 0;
            }

            app(NewProductReviewService::class)->forgetPendingCount();
            $params['count'] = $count;
            $staff = app(VendorStaffRepositoryContract::class)->activeWithPermission('catalog.products.manage');

            if ($staff->isNotEmpty()) {
                Notification::sendNow($staff, new StoreRequestNotification(self::EVENT, $params, 'catalog.products.new'));
            }

            return $count;
        });

        if ($count === 0) {
            return;
        }

        $notification = new RequestUpdateNotification(self::EVENT, $params, route('central.tenant.login'));
        $owner = $tenant->owner_id !== null ? $owners->find($tenant->owner_id) : null;

        if ($owner instanceof Owner) {
            $dispatcher->send($owner, $notification);

            return;
        }

        if (filled($tenant->owner_email)) {
            Notification::route('mail', (string) $tenant->owner_email)->notify($notification);
        }
    }
}
