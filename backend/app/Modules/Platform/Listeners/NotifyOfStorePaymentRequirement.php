<?php

namespace App\Modules\Platform\Listeners;

use App\Modules\Commerce\Events\StorePaymentRequirementChecked;
use App\Modules\Commerce\Notifications\OrderAlertNotification;
use App\Modules\Identity\Repositories\Contracts\VendorStaffRepositoryContract;
use App\Modules\Platform\Enums\StoreSettingKey;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Repositories\Contracts\StoreSettingRepositoryContract;
use App\Modules\Platform\Repositories\Contracts\TenantRepositoryContract;
use App\Modules\Platform\Services\StoreSettingsService;
use Illuminate\Support\Facades\Notification;

/**
 * Decision #212 / #213: keeps the central `own_gateway_ready` flag of the store (Admin ›
 * Vendors), and a launched store that has no storefront gateway on its own merchant keys
 * (= its checkout is closed) alerts its owners and the members who manage payment gateways (inbox +
 * mail + Reverb through the Notifications module) — once per loss: the stamp
 * `payments_unavailable_alerted_at` is cleared when a gateway is connected again. Stores
 * that are not launched yet see the mandatory setup step instead. Runs in the store's
 * tenant context (the event is fired there).
 */
class NotifyOfStorePaymentRequirement
{
    public function __construct(
        private readonly StoreSettingsService $settings,
        private readonly StoreSettingRepositoryContract $storeSettings,
        private readonly VendorStaffRepositoryContract $staff,
        private readonly TenantRepositoryContract $tenants,
    ) {}

    public function handle(StorePaymentRequirementChecked $event): void
    {
        $tenant = tenant();

        if (! $tenant instanceof Tenant || (int) $tenant->getTenantKey() !== $event->tenantId) {
            return;
        }

        // Central flag for Admin › Vendors (own gateway column / filter, decision #213).
        if ((bool) $tenant->getAttribute(Tenant::OWN_GATEWAY_READY) !== $event->met) {
            $this->tenants->update($tenant, [Tenant::OWN_GATEWAY_READY => $event->met]);
        }

        $alerted = $this->settings->timestamp(StoreSettingKey::PaymentsUnavailableAlertedAt) !== null;

        if ($event->met) {
            if ($alerted) {
                $this->storeSettings->forget(StoreSettingKey::PaymentsUnavailableAlertedAt);
            }

            return;
        }

        if ($alerted || $tenant->isLaunchPending()) {
            return;
        }

        $this->settings->stamp(StoreSettingKey::PaymentsUnavailableAlertedAt);

        $recipients = $this->staff->activeOwners()
            ->merge($this->staff->activeWithPermission('settings.payment-gateways.manage'))
            ->unique('id')
            ->values();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, new OrderAlertNotification(
                'store_payments_unavailable',
                ['store' => (string) $tenant->name],
                forStore: true,
                link: rescue(static fn (): string => vendor_route('settings.payment-gateways.index'), null, false),
            ));
        }
    }
}
