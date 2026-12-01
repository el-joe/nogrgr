<?php

use App\Modules\Identity\Models\VendorStaff;
use App\Modules\Notifications\Models\TenantNotificationRecord;
use App\Modules\Platform\Models\Tenant;
use Illuminate\Support\Str;

/*
| B3 Vendor › Notifications (Figma 12:17282): filter counts (all / unread / read / unread
| per category), the structured `item` per data row (meta line, urls), the counts endpoint
| and cross-tenant ids.
*/

function inboxPageRow(Tenant $tenant, VendorStaff $staff, string $type, array $data = [], ?string $readAt = null): string
{
    $id = (string) Str::uuid();

    $tenant->run(fn () => TenantNotificationRecord::query()->create([
        'id' => $id,
        'type' => $type,
        'notifiable_type' => $staff->getMorphClass(),
        'notifiable_id' => $staff->id,
        'data' => $data + ['title' => 'Stock is running low', 'body' => 'Only 2 left.'],
        'read_at' => $readAt,
    ]));

    return $id;
}

beforeEach(function (): void {
    $this->tenant = $this->createTenant('inb-'.Str::lower(Str::random(6)));
    $this->owner = $this->createVendorOwner($this->tenant, ['email' => 'own-'.Str::lower(Str::random(6)).'@megz.test']);
    $this->url = fn (string $path = '') => $this->tenantUrl($this->tenant, 'admin/notifications'.$path);

    $this->product = inboxPageRow($this->tenant, $this->owner, 'orders.stock_low', ['product_id' => 969]);
    inboxPageRow($this->tenant, $this->owner, 'orders.placed', ['order_number' => 'NG-1042']);
    inboxPageRow($this->tenant, $this->owner, 'payments.received', [], now()->toDateTimeString());
});

it('counts every filter chip of the inbox', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant)->getJson(($this->url)('/counts'))->assertOk()
        ->assertJsonPath('data.all', 3)
        ->assertJsonPath('data.unread', 2)
        ->assertJsonPath('data.read', 1)
        ->assertJsonPath('data.categories.orders', 2)
        ->assertJsonPath('data.categories.payments', 0)
        ->assertJsonPath('data.categories.support', 0);

    $this->actingAsVendor($this->owner, $this->tenant)->get(($this->url)(''))->assertOk()->assertViewHas('counts', fn (array $counts): bool => $counts['all'] === 3 && $counts['unread'] === 2);
});

it('returns the structured item with its meta line for every row', function (): void {
    $rows = collect($this->actingAsVendor($this->owner, $this->tenant)
        ->getJson(($this->url)('/data?draw=1&start=0&length=10&state=unread&category=orders'))->assertOk()->json('data'))->pluck('item')->keyBy('id');

    expect($rows)->toHaveCount(2)
        ->and($rows[$this->product]['meta'])->toBe(__('notifications::panel.inbox.meta.product', ['value' => '969']))
        ->and($rows[$this->product]['unread'])->toBeTrue()
        ->and($rows[$this->product]['category'])->toBe('orders')
        ->and($rows[$this->product]['mark_url'])->toContain($this->product)
        ->and($rows->firstWhere('title', 'Stock is running low'))->not->toBeNull();
});

it('updates the counts after mark read and mark all read', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant)->patchJson(($this->url)('/'.$this->product.'/read'), ['read' => true])->assertOk()->assertJsonPath('data.unread', 1);
    $this->actingAsVendor($this->owner, $this->tenant)->getJson(($this->url)('/counts'))->assertJsonPath('data.unread', 1)->assertJsonPath('data.read', 2);

    $this->actingAsVendor($this->owner, $this->tenant)->postJson(($this->url)('/read-all'))->assertOk()->assertJsonPath('data.unread', 0);
    $this->actingAsVendor($this->owner, $this->tenant)->getJson(($this->url)('/counts'))->assertJsonPath('data.unread', 0)->assertJsonPath('data.categories.orders', 0);
});

it('keeps another store\'s notification out of reach', function (): void {
    $other = $this->createTenant('inc-'.Str::lower(Str::random(6)));
    $otherOwner = $this->createVendorOwner($other, ['email' => 'oth-'.Str::lower(Str::random(6)).'@megz.test']);
    $foreign = inboxPageRow($other, $otherOwner, 'orders.placed');

    $this->actingAsVendor($this->owner, $this->tenant)->patchJson(($this->url)('/'.$foreign.'/read'), ['read' => true])->assertNotFound();
    $this->actingAsVendor($this->owner, $this->tenant)->getJson(($this->url)('/counts'))->assertJsonPath('data.all', 3);
});

it('forbids the counts without notifications.view', function (): void {
    $staff = $this->tenant->run(function (): VendorStaff {
        $staff = VendorStaff::factory()->create();
        $staff->givePermissionTo('dashboard.view');

        return $staff;
    });

    $this->actingAsVendor($staff, $this->tenant)->getJson(($this->url)('/counts'))->assertForbidden();
});
