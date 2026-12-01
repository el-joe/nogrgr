<?php

use App\Modules\Identity\Models\VendorStaff;
use Illuminate\Support\Facades\Notification;

require_once __DIR__.'/FulfilmentHelpers.php';

/*
| VEN-021 shipping status (BA §3.2): only own-product orders are shipped by the store —
| the modal and the update answer 403 on central-product orders (platform fulfilled),
| and the route needs orders.manage.
*/

beforeEach(function (): void {
    Notification::fake();
    $this->shop = shopSetup();
    shopGateway($this->shop->tenant);
    $this->owner = $this->createVendorOwner($this->shop->tenant);
    $this->central = paidShopOrder($this->shop, shopCustomer($this->shop), [$this->shop->catalog->id => 1], 'order-key-ship-c', 'tenant');
    $this->own = paidShopOrder($this->shop, shopCustomer($this->shop), [$this->shop->own->id => 1], 'order-key-ship-o', 'tenant');
    $this->url = fn (string $uuid) => $this->tenantUrl($this->shop->tenant, "admin/sales/orders/{$uuid}/shipping");
});

it('refuses the shipping modal and update on central-product orders', function (): void {
    $this->actingAsVendor($this->owner, $this->shop->tenant);

    $this->get(($this->url)($this->central->uuid), xhrHeaders())->assertForbidden();
    $this->putJson(($this->url)($this->central->uuid), ['status' => 'packed'])->assertForbidden();
    $this->get(($this->url)($this->own->uuid), xhrHeaders())->assertOk();
});

it('needs orders.manage', function (): void {
    $viewer = $this->shop->tenant->run(function () {
        $staff = VendorStaff::factory()->create();
        $staff->givePermissionTo(['dashboard.view', 'orders.view']);

        return $staff;
    });

    $this->actingAsVendor($viewer, $this->shop->tenant)->get(($this->url)($this->own->uuid), xhrHeaders())->assertForbidden();
});

it('offers the update-shipping row action on own-product orders only', function (): void {
    $this->actingAsVendor($this->owner, $this->shop->tenant);
    $rows = collect($this->getJson($this->tenantUrl($this->shop->tenant, 'admin/sales/orders/data?draw=1&start=0&length=12'))->assertOk()->json('data'));
    $actions = fn (string $number): string => (string) $rows->first(fn (array $row): bool => str_contains($row['order'], $number))['actions'];

    expect($actions($this->own->number))->toContain(__('commerce::vendor_orders.update_shipping'))
        ->and($actions($this->central->number))->not->toContain(__('commerce::vendor_orders.update_shipping'));
});
