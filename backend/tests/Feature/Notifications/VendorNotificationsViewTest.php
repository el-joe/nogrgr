<?php

use App\Modules\Notifications\Models\TenantNotificationRecord;
use Illuminate\Support\Str;

/*
| B3 Vendor › Notifications views (Figma 12:17282 / 12:24611): chips with counts, the
| infinite list shell (loading / empty / error), the phone header title and the row
| markup served by the data endpoint (meta line, "new" pill, Mark as read).
*/

beforeEach(function (): void {
    $this->tenant = $this->createTenant('inv-'.Str::lower(Str::random(6)));
    $this->owner = $this->createVendorOwner($this->tenant, ['email' => 'inv-'.Str::lower(Str::random(6)).'@megz.test']);
    $this->url = fn (string $path = '') => $this->tenantUrl($this->tenant, 'admin/notifications'.$path);
    $this->row = (string) Str::uuid();

    $this->tenant->run(fn () => TenantNotificationRecord::query()->create([
        'id' => $this->row,
        'type' => 'orders.stock_low',
        'notifiable_type' => $this->owner->getMorphClass(),
        'notifiable_id' => $this->owner->id,
        'data' => ['title' => 'New Product Added for You', 'body' => 'A new product has been added.', 'product_id' => 969],
        'read_at' => null,
    ]));
});

it('renders the chips, the list states and the phone header title', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant)->get(($this->url)())->assertOk()
        ->assertSee('data-inbox-chip="unread"', false)
        ->assertSee('data-inbox-chip="orders"', false)
        ->assertSee('data-inbox-loading', false)
        ->assertSee('data-inbox-empty', false)
        ->assertSee('data-inbox-error', false)
        ->assertSee('data-mobile-head', false)
        ->assertSee(trans_choice('notifications::panel.unread_count', 1, ['count' => 1]))
        ->assertSee(vendor_route('notifications.counts'), false);
});

it('serves the Figma row with its meta line and Mark as read', function (): void {
    $html = $this->actingAsVendor($this->owner, $this->tenant)
        ->getJson(($this->url)('/data?draw=1&start=0&length=15'))->assertOk()->json('data.0.notification');

    expect($html)->toContain('New Product Added for You')
        ->toContain(__('notifications::panel.inbox.meta.product', ['value' => '969']))
        ->toContain(__('notifications::panel.inbox.new'))
        ->toContain('data-notification-mark')
        ->toContain('data-unread');
});
