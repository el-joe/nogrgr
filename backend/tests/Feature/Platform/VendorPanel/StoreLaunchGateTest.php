<?php

use App\Modules\Commerce\Enums\GatewayConnection;
use App\Modules\Integrations\Enums\PaymentGatewayCode;
use App\Modules\Localization\Models\Country;
use App\Modules\Platform\Models\Tenant;
use Illuminate\Support\Facades\Notification;

require_once __DIR__.'/../../Commerce/StoreApiHelpers.php';

/*
| B-REG (decision #160, old StoreLaunchGate): a registered store stays hidden from the
| public until the vendor launches it from the setup wizard; signed-in staff preview it,
| and the first dashboard visit lands on the wizard (once per session).
*/

beforeEach(function (): void {
    Notification::fake();
});

function launchPending(Tenant $tenant): Tenant
{
    $tenant->setAttribute(Tenant::LAUNCH_PENDING, true);
    $tenant->save();

    return $tenant->fresh();
}

it('shows the opening soon page to the public until launch', function (): void {
    $shop = shopSetup('gate-'.uniqid());
    launchPending($shop->tenant);

    $this->get($this->tenantUrl($shop->tenant, '/'))
        ->assertStatus(503)
        ->assertHeader('Retry-After', '3600')
        ->assertSee('Opening shortly');
});

it('keeps stores without the flag live', function (): void {
    $shop = shopSetup('live-'.uniqid());

    $this->get($this->tenantUrl($shop->tenant, '/'))->assertOk()->assertDontSee('Opening shortly');
});

it('lets signed-in staff preview a store that is not launched', function (): void {
    $shop = shopSetup('prev-'.uniqid());
    $tenant = launchPending($shop->tenant);
    $owner = $this->createVendorOwner($tenant);

    $this->actingAsVendor($owner, $tenant)->get($this->tenantUrl($tenant, '/'))->assertOk()->assertDontSee('Opening shortly');
});

it('opens the storefront when the vendor launches the store', function (): void {
    $sa = Country::query()->where('iso2', 'SA')->first() ?? Country::factory()->iso('SA')->create();
    $tenant = launchPending($this->createTenant('launch-'.uniqid(), ['selling_country_ids' => [$sa->id], 'default_country_id' => $sa->id]));
    $owner = $this->createVendorOwner($tenant);
    // Decision #212: launching needs a gateway on the store's own keys.
    shopGateway($tenant, PaymentGatewayCode::Stripe, ['use_own' => true, 'credentials' => ['publishable_key' => 'pk_test_own', 'secret_key' => 'sk_test_own'], 'connection_status' => GatewayConnection::Connected]);

    $this->actingAsVendor($owner, $tenant)
        ->post($this->tenantUrl($tenant, 'admin/onboarding/setup/launch'))
        ->assertRedirect($this->tenantUrl($tenant, 'admin/dashboard'));

    expect($tenant->fresh()->isLaunchPending())->toBeFalse();
});

it('sends the first dashboard visit of a store that is not launched to the setup wizard, once', function (): void {
    $tenant = launchPending($this->createTenant('first-'.uniqid()));
    $owner = $this->createVendorOwner($tenant);

    $this->actingAsVendor($owner, $tenant)->get($this->tenantUrl($tenant, 'admin/dashboard'))
        ->assertRedirect($this->tenantUrl($tenant, 'admin/onboarding/setup'));

    $this->actingAsVendor($owner, $tenant)->get($this->tenantUrl($tenant, 'admin/dashboard'))->assertOk();
});

it('opens the dashboard straight away for a launched store', function (): void {
    $tenant = $this->createTenant('done-'.uniqid());
    $owner = $this->createVendorOwner($tenant);

    $this->actingAsVendor($owner, $tenant)->get($this->tenantUrl($tenant, 'admin/dashboard'))->assertOk();
});
