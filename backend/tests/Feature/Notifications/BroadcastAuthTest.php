<?php

use App\Modules\Identity\Database\Seeders\CentralPermissionSeeder;
use App\Modules\Identity\Models\Admin;
use App\Modules\Identity\Models\Owner;

/*
| Reverb private-channel auth (POST …/broadcasting/auth) of every panel inbox. Regression: the
| controllers set a user resolver that called $request->user() again, i.e. infinite recursion
| (and an ~8 MB stack trace per hit in the log). The auth must answer, never recurse.
*/

function broadcastAuthPayload(string $channel): array
{
    return ['socket_id' => '1234.5678', 'channel_name' => $channel];
}

it('authorises an admin on their own channel without recursing', function (): void {
    $this->seed(CentralPermissionSeeder::class);
    $admin = Admin::factory()->create();
    $admin->givePermissionTo(['dashboard.view', 'notifications.view']);

    $this->actingAs($admin, 'admin')
        ->postJson($this->centralUrl('/admin/notifications/broadcasting/auth'), broadcastAuthPayload('private-admin.'.$admin->id))
        ->assertOk();
});

it('refuses an admin on another admin\'s channel', function (): void {
    $this->seed(CentralPermissionSeeder::class);
    $admin = Admin::factory()->create();
    $admin->givePermissionTo(['dashboard.view', 'notifications.view']);

    $this->actingAs($admin, 'admin')
        ->postJson($this->centralUrl('/admin/notifications/broadcasting/auth'), broadcastAuthPayload('private-admin.'.($admin->id + 999)))
        ->assertForbidden();
});

it('authorises an owner on their own channel without recursing', function (): void {
    $owner = Owner::factory()->create(['locale' => 'en']);

    $this->actingAs($owner, 'owner')
        ->postJson(route('owner.notifications.broadcast-auth'), broadcastAuthPayload('private-owner.'.$owner->id))
        ->assertOk();
});

it('authorises vendor staff on their own store channel without recursing', function (): void {
    $tenant = $this->createTenant('bcast');
    $staff = $this->createVendorOwner($tenant);

    $this->actingAsVendor($staff, $tenant)
        ->postJson($this->tenantUrl($tenant, 'admin/notifications/broadcasting/auth'), broadcastAuthPayload('private-tenant.'.$tenant->id.'.vendor.'.$staff->getKey()))
        ->assertOk();
});
