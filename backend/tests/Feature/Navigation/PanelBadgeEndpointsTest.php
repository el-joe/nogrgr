<?php

use App\Modules\Billing\Enums\InvoiceStatus;
use App\Modules\Billing\Enums\SubscriptionStatus;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\Plan;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Identity\Models\Owner;
use App\Modules\Identity\Models\VendorStaff;
use App\Modules\Platform\Enums\ComplianceStatus;
use App\Modules\Platform\Models\ComplianceProfile;

require_once __DIR__.'/PanelBadgeHelpers.php';

/*
| Live sidebar badges: the per-panel JSON endpoints (auth + gate, the viewer's own
| permissions) and the sidebar markup the JS module updates.
*/

it('serves the admin badge counts to signed-in admins only', function (): void {
    $this->getJson(route('admin.panel.badges'))->assertUnauthorized();

    $store = badgeTenant();
    Subscription::factory()->status(SubscriptionStatus::PastDue)->create(['tenant_id' => $store->id, 'plan_id' => Plan::factory()->create()->id]);

    $this->actingAs(badgeAdmin(), 'admin')->getJson(route('admin.panel.badges'))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.counts.subscriptions', 1)
        ->assertJsonPath('data.counts.orders', 0);

    $this->actingAs(badgeAdmin([]), 'admin')->getJson(route('admin.panel.badges'))
        ->assertOk()
        ->assertJsonMissingPath('data.counts.subscriptions')
        ->assertJsonMissingPath('data.counts.orders');
});

it('renders the badge slots, the refresh URL and an accessible count in the admin sidebar', function (): void {
    $store = badgeTenant();
    ComplianceProfile::factory()->create(['tenant_id' => $store->id, 'status' => ComplianceStatus::NeedsReview]);

    $this->actingAs(badgeAdmin(), 'admin')->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('data-badges-url="'.route('admin.panel.badges').'"', false)
        ->assertSee('data-nav-badge="vendors.compliance"', false)
        ->assertSee('data-nav-badge-keys="vendors.index vendors.pending vendors.compliance vendors.domains"', false)
        ->assertSee(__('ui.sidebar.badge_pending', ['count' => 1]))
        ->assertDontSee('data-nav-badge="subscriptions"', false);
});

it('serves the vendor badge counts for the member’s own permissions', function (): void {
    $tenant = $this->createTenant('badgeshop');
    $owner = $this->createVendorOwner($tenant);
    Invoice::factory()->create(['tenant_id' => $tenant->id, 'status' => InvoiceStatus::Unpaid]);
    Invoice::factory()->create(['tenant_id' => $tenant->id, 'status' => InvoiceStatus::Paid]);
    Invoice::factory()->create(['tenant_id' => badgeTenant()->id, 'status' => InvoiceStatus::Unpaid]);
    $url = $this->tenantUrl($tenant, 'admin/panel/badges');

    $this->getJson($url)->assertUnauthorized();

    $this->actingAsVendor($owner, $tenant)->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.counts.finance\.invoices', 1)
        ->assertJsonPath('data.counts.sales\.orders', 0)
        ->assertJsonPath('data.counts.sales\.returns', 0)
        ->assertJsonPath('data.counts.settings\.compliance', 0);

    $viewer = $tenant->run(function (): VendorStaff {
        $staff = VendorStaff::factory()->create();
        $staff->givePermissionTo(['dashboard.view']);

        return $staff;
    });

    $this->actingAsVendor($viewer, $tenant)->getJson($url)
        ->assertOk()
        ->assertJsonMissingPath('data.counts.finance\.invoices')
        ->assertJsonMissingPath('data.counts.sales\.orders');
});

it('serves the owner portal badge counts across the owner’s stores', function (): void {
    $owner = Owner::factory()->create();
    $store = badgeTenant(['owner_id' => $owner->id]);
    Subscription::factory()->status(SubscriptionStatus::PastDue)->create(['tenant_id' => $store->id, 'plan_id' => Plan::factory()->create()->id]);
    Invoice::factory()->create(['tenant_id' => $store->id, 'status' => InvoiceStatus::Unpaid]);
    Invoice::factory()->create(['tenant_id' => badgeTenant()->id, 'status' => InvoiceStatus::Unpaid]);

    $this->getJson(route('owner.panel.badges'))->assertUnauthorized();

    $this->actingAs($owner, 'owner')->getJson(route('owner.panel.badges'))
        ->assertOk()
        ->assertJsonPath('data.counts.subscriptions', 1)
        ->assertJsonPath('data.counts.invoices', 1);
});
