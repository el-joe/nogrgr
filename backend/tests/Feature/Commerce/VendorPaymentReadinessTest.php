<?php

use App\Modules\Commerce\Enums\ReadinessState;
use App\Modules\Commerce\Models\StorePaymentGateway;
use App\Modules\Commerce\Services\Payments\PaymentReadinessService;
use App\Modules\Identity\Models\VendorStaff;
use App\Modules\Integrations\Enums\PaymentGatewayCode;
use Illuminate\Support\Facades\Route;

require_once __DIR__.'/FulfilmentHelpers.php';

/*
| VEN-078b Vendor › Settings › Payment readiness (decision #183): permission, the report
| built from real gateway / compliance state, links to the page that fixes each item.
*/

beforeEach(function (): void {
    $this->shop = shopSetup();
    shopGateway($this->shop->tenant);
    $this->owner = $this->createVendorOwner($this->shop->tenant);
    $this->url = $this->tenantUrl($this->shop->tenant, 'admin/settings/payment-readiness');
});

it('guards the page by the payment gateways permission', function (): void {
    $this->get($this->url)->assertRedirect($this->tenantUrl($this->shop->tenant, 'login'));

    $outsider = $this->shop->tenant->run(function (): VendorStaff {
        $staff = VendorStaff::factory()->create();
        $staff->givePermissionTo(['dashboard.view']);

        return $staff;
    });
    $this->actingAsVendor($outsider, $this->shop->tenant);
    $this->getJson($this->url)->assertForbidden();

    expect(Route::has('vendor.settings.payment-readiness'))->toBeTrue();
});

it('shows every check with its state and a link to fix the open ones', function (): void {
    $this->actingAsVendor($this->owner, $this->shop->tenant);

    $this->get($this->url)
        ->assertOk()
        ->assertSee(__('commerce::readiness.title'))
        ->assertSee(__('commerce::readiness.checks.gateway_ready'))
        ->assertSee(__('commerce::readiness.checks.bank_details'))
        ->assertSee('settings/compliance?step=bank', false)
        ->assertSee('data-state="attention"', false);
});

it('reflects the primary gateway and hides compliance links from staff who cannot open them', function (): void {
    $report = $this->shop->tenant->run(function (): array {
        $service = app(PaymentReadinessService::class);
        $state = static fn (string $key, $report): ?ReadinessState => collect($report->checks())->firstWhere('key', $key)?->state;
        $before = $service->report((int) tenant()->getTenantKey());
        StorePaymentGateway::query()->where('code', PaymentGatewayCode::Stripe->value)->update(['is_primary' => true]);
        $after = app()->make(PaymentReadinessService::class)->report((int) tenant()->getTenantKey());

        return [
            'ready' => $state('gateway_ready', $before),
            'before' => $state('primary_set', $before),
            'after' => $state('primary_set', $after),
            'bank_url' => collect($before->checks())->firstWhere('key', 'bank_details')?->url,
            'total' => $before->total(),
        ];
    });

    expect($report['ready'])->toBe(ReadinessState::Ok)
        ->and($report['before'])->toBe(ReadinessState::Attention)
        ->and($report['after'])->toBe(ReadinessState::Ok)
        ->and($report['bank_url'])->toBeNull()
        ->and($report['total'])->toBeGreaterThanOrEqual(8);
});
