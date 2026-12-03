<?php

use App\Modules\Commerce\Enums\GatewayConnection;
use App\Modules\Commerce\Enums\ReadinessState;
use App\Modules\Commerce\Models\StorePaymentGateway;
use App\Modules\Commerce\Notifications\OrderAlertNotification;
use App\Modules\Commerce\Services\Payments\PaymentReadinessService;
use App\Modules\Commerce\Services\Payments\StorefrontGatewayService;
use App\Modules\Integrations\Enums\GatewayMode;
use App\Modules\Integrations\Enums\GatewayPurpose;
use App\Modules\Integrations\Enums\PaymentGatewayCode;
use App\Modules\Integrations\Models\PaymentGateway;
use App\Modules\Platform\Enums\StoreSettingKey;
use App\Modules\Platform\Models\StoreSetting;
use App\Modules\Platform\Models\Tenant;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

require_once __DIR__.'/StoreApiHelpers.php';

/*
| Decision #212 — "Set up a payment gateway" is mandatory and needs the STORE's own keys:
| the platform account does not count, the gateways page shows the requirement, the
| webhook URL to paste, the way back to the setup, test keys on a launched store and the
| platform gateways that cannot run on store keys; checkout without any gateway says the
| store can't take payments; a launched store that loses its last own-key gateway alerts
| the vendor once.
*/

const OWN_STRIPE_KEYS = ['publishable_key' => 'pk_test_own', 'secret_key' => 'sk_test_own', 'webhook_secret' => 'whsec_own'];

beforeEach(function (): void {
    Notification::fake();
    $this->shop = shopSetup('req-'.uniqid());
    shopGateway($this->shop->tenant);
    $this->owner = $this->createVendorOwner($this->shop->tenant);
    $this->url = fn (string $path = '') => $this->tenantUrl($this->shop->tenant, 'admin/settings/payment-gateways'.$path);
    $this->ownStripe = fn (array $extra = []) => shopGateway($this->shop->tenant, PaymentGatewayCode::Stripe, ['use_own' => true, 'credentials' => OWN_STRIPE_KEYS, 'connection_status' => GatewayConnection::Connected] + $extra);
});

it('does not count the platform account and lists own-key gateways only', function (): void {
    expect($this->shop->tenant->run(fn (): array => app(StorefrontGatewayService::class)->ownOptions()))->toBe([]);

    ($this->ownStripe)();

    $own = $this->shop->tenant->run(fn (): array => app(StorefrontGatewayService::class)->ownOptions());
    expect($own)->toHaveCount(1)->and($own[0]->code)->toBe(PaymentGatewayCode::Stripe);
});

it('shows the requirement, then the way back to the setup once a gateway is connected', function (): void {
    $this->actingAsVendor($this->owner, $this->shop->tenant);

    $this->get(($this->url)('?from=onboarding'))->assertOk()
        ->assertSee('data-gateway-requirement', false)
        ->assertSee(__('commerce::gateways.requirement.title'))
        ->assertDontSee('data-gateway-return', false);

    ($this->ownStripe)();

    $this->get(($this->url)('/stripe'))->assertOk()
        ->assertSee('data-gateway-return', false)
        ->assertSee($this->tenantUrl($this->shop->tenant, 'admin/onboarding?tab=checklist'), false)
        ->assertDontSee('data-gateway-requirement', false);
});

it('shows the exact webhook URL to paste and the active mode', function (): void {
    ($this->ownStripe)();
    $this->actingAsVendor($this->owner, $this->shop->tenant);

    $this->get(($this->url)('/stripe'))->assertOk()
        ->assertSee('data-webhook-url', false)
        ->assertSee('/store-api/v1/payments/webhooks/stripe', false)
        ->assertSee('data-gateway-mode="test"', false)
        ->assertSee(__('commerce::gateways.mode_test'));
});

it('warns when a launched store charges with test keys', function (): void {
    ($this->ownStripe)();
    $this->actingAsVendor($this->owner, $this->shop->tenant);

    $this->get(($this->url)())->assertOk()->assertSee('data-gateway-test-keys', false);

    $this->shop->tenant->update([Tenant::LAUNCH_PENDING => true]);
    $this->endTenancy();

    $this->get(($this->url)())->assertOk()->assertDontSee('data-gateway-test-keys', false);
});

it('hides platform gateways that cannot run on store keys, with the reason', function (): void {
    PaymentGateway::factory()->create(['code' => PaymentGatewayCode::Tap, 'is_active' => true])
        ->configs()->create(['purpose' => GatewayPurpose::VendorPayments, 'is_enabled' => true, 'mode' => GatewayMode::Test, 'credentials' => ['public_key' => 'pk', 'secret_key' => 'sk']]);
    $this->actingAsVendor($this->owner, $this->shop->tenant);

    $this->get(($this->url)())->assertOk()
        ->assertSee('data-gateways-unsupported', false)
        ->assertSee(__('commerce::gateways.unsupported.reason'))
        ->assertSee('Tap');
    $this->getJson(($this->url)('/tap'))->assertNotFound();
});

it('marks the own keys connected after a passing check that never charges', function (): void {
    Http::fake(['api.stripe.com/v1/balance' => Http::response(['object' => 'balance', 'available' => []])]);
    shopGateway($this->shop->tenant, PaymentGatewayCode::Stripe, ['use_own' => true, 'credentials' => OWN_STRIPE_KEYS, 'connection_status' => GatewayConnection::NotConnected]);
    $this->actingAsVendor($this->owner, $this->shop->tenant);

    $this->postJson(($this->url)('/stripe/test'))->assertOk()->assertJsonPath('data.ok', true);

    Http::assertSent(fn ($request): bool => $request->method() === 'GET' && str_ends_with($request->url(), '/v1/balance'));
    Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'payment_intents') || str_contains($request->url(), 'charges'));
    expect($this->shop->tenant->run(fn () => StorePaymentGateway::query()->where('code', 'stripe')->sole()->connection_status))->toBe(GatewayConnection::Connected);
});

it('alerts the vendor once when a launched store loses its last own-key gateway, and re-arms after reconnecting', function (): void {
    ($this->ownStripe)();
    $this->actingAsVendor($this->owner, $this->shop->tenant);
    $alerted = fn (): mixed => $this->shop->tenant->run(fn () => StoreSetting::query()->where('key', StoreSettingKey::PaymentsUnavailableAlertedAt->value)->value('value'));

    $this->putJson(($this->url)('/stripe'), ['is_active' => 0, 'use_own' => 1, 'mode' => 'test', 'credentials' => ['publishable_key' => 'pk_test_own']])->assertOk();

    Notification::assertSentTo($this->owner, OrderAlertNotification::class, fn (OrderAlertNotification $notification): bool => $notification->eventName === 'store_payments_unavailable' && $notification->forStore);
    expect($alerted())->not->toBeNull();

    // A second save while still unmet does not alert again.
    $this->putJson(($this->url)('/stripe'), ['is_active' => 0, 'use_own' => 1, 'mode' => 'test', 'credentials' => ['publishable_key' => 'pk_test_own']])->assertOk();
    Notification::assertSentToTimes($this->owner, OrderAlertNotification::class, 1);

    // Switched back on and its connection check passes again: the alert re-arms.
    $this->putJson(($this->url)('/stripe'), ['is_active' => 1, 'use_own' => 1, 'mode' => 'test', 'credentials' => ['publishable_key' => 'pk_test_own']])->assertOk();
    Http::fake(['api.stripe.com/v1/balance' => Http::response(['object' => 'balance'])]);
    $this->postJson(($this->url)('/stripe/test'))->assertOk();

    expect($alerted())->toBeNull();
});

it('does not alert a store that is not launched yet', function (): void {
    $this->shop->tenant->update([Tenant::LAUNCH_PENDING => true]);
    $this->endTenancy();
    $this->actingAsVendor($this->owner, $this->shop->tenant);

    $this->putJson(($this->url)('/stripe'), ['is_active' => 0, 'use_own' => 0, 'mode' => 'test'])->assertOk();

    Notification::assertNothingSentTo($this->owner);
});

it('blocks checkout with "this store can\'t take payments" when no gateway is left', function (): void {
    $customer = shopCustomer($this->shop);
    shopActingAs($customer);
    $this->postJson(storeApi('cart/items'), ['store_product_id' => $this->shop->catalog->id], shopHeaders($this->shop->tenant))->assertCreated();
    $this->shop->tenant->run(fn () => StorePaymentGateway::query()->update(['is_active' => false]));

    $this->getJson(storeApi('checkout/options'), shopHeaders($this->shop->tenant))
        ->assertOk()
        ->assertJsonPath('data.can_pay', false)
        ->assertJsonPath('data.block', 'no_gateway')
        ->assertJsonPath('data.block_message', __('commerce::checkout.blocks.no_gateway'));

    $this->postJson(storeApi('checkout/place'), ['gateway' => 'stripe'], shopHeaders($this->shop->tenant) + ['Idempotency-Key' => 'no-gw-1'])
        ->assertUnprocessable()
        ->assertJsonPath('data.reason', 'no_gateway');

    Notification::assertSentTo($this->owner, OrderAlertNotification::class, fn (OrderAlertNotification $notification): bool => $notification->eventName === 'store_payments_unavailable');
});

it('flags the payment readiness connection check while no gateway uses the store keys', function (): void {
    $state = fn (): ReadinessState => $this->shop->tenant->run(fn (): ReadinessState => collect(app(PaymentReadinessService::class)->report((int) tenant()->getTenantKey())->checks())->firstWhere('key', 'connection_checked')->state);

    expect($state())->toBe(ReadinessState::Attention);

    ($this->ownStripe)();

    expect($state())->toBe(ReadinessState::Ok);
});
