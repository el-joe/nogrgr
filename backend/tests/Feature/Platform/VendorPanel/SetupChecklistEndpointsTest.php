<?php

use App\Modules\Commerce\Enums\GatewayConnection;
use App\Modules\Identity\Models\VendorStaff;
use App\Modules\Integrations\Enums\PaymentGatewayCode;
use App\Modules\Localization\Models\Country;
use App\Modules\Localization\Services\TenantLanguageService;
use App\Modules\Platform\Enums\SetupStep;
use App\Modules\Platform\Enums\SetupStepState;
use App\Modules\Platform\Enums\StoreSettingKey;
use App\Modules\Platform\Models\StoreSetting;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Services\OnboardingService;
use Illuminate\Support\Str;

require_once __DIR__.'/../../Commerce/StoreApiHelpers.php';

/*
| B-SETUP (decision #159): the checklist of a freshly registered store, the payment
| readiness rule from real gateway rows, hide / show per staff member, "Mark reviewed"
| of the default pages, store details on Settings › General and the soft-gate banners.
*/

beforeEach(function (): void {
    $this->store = $this->createTenant('fresh-'.Str::lower(Str::random(8)), [
        'name' => 'Megz Kids',
        'owner_email' => 'owner@megz.test',
        'owner_phone' => '+966500000000',
        'selling_country_ids' => [Country::factory()->create()->id],
        'selling_category_ids' => [7],
        Tenant::LAUNCH_PENDING => true,
    ]);
    $this->store->run(fn () => app(TenantLanguageService::class)->enableCoreLanguages());
    $this->owner = $this->createVendorOwner($this->store);
    $this->url = fn (string $path): string => $this->tenantUrl($this->store, 'admin/'.$path);
    $this->as = fn (?VendorStaff $staff = null) => $this->actingAsVendor($staff ?? $this->owner, $this->store);
    $this->setting = fn (StoreSettingKey $key): mixed => $this->store->run(fn () => StoreSetting::query()->where('key', $key->value)->value('value'));
});

function setupMember(Tenant $tenant, array $permissions): VendorStaff
{
    return $tenant->run(function () use ($permissions): VendorStaff {
        $staff = VendorStaff::factory()->create();
        $staff->givePermissionTo(['dashboard.view', ...$permissions]);

        return $staff;
    });
}

function freshStepState(Tenant $tenant, SetupStep $step): SetupStepState
{
    return $tenant->run(fn (): SetupStepState => app(OnboardingService::class)->progress($tenant->fresh())->step($step)->state);
}

describe('fresh vendor checklist', function (): void {
    it('shows every step with its state and links to existing pages', function (): void {
        $response = ($this->as)()->get(($this->url)('onboarding?tab=checklist'))->assertOk();
        $html = $response->getContent();

        expect(substr_count($html, 'data-step="'))->toBe(count(SetupStep::cases()));

        // Countries & languages + categories are set at registration: 2 of 10 = 20 %.
        $response->assertSee(__('platform::onboarding.of', ['done' => 2, 'total' => 10]))
            ->assertSee('data-setup-percent>20%', false)
            ->assertSee(__('platform::onboarding.steps.store_details.missing', ['fields' => __('platform::onboarding.store_fields.description').__('platform::onboarding.list_separator').__('platform::onboarding.store_fields.address')]))
            ->assertSee(($this->url)('settings/general'), false)
            ->assertSee(($this->url)('catalog/products/new'), false)
            ->assertSee(($this->url)('store/themes'), false)
            ->assertSee(($this->url)('settings/payment-gateways'), false)
            ->assertSee(($this->url)('settings/compliance'), false)
            ->assertSee(($this->url)('store/pages'), false)
            ->assertSee(($this->url)('onboarding/setup'), false)
            ->assertSee(__('platform::onboarding.pages.mark'));

        foreach (SetupStep::cases() as $step) {
            $response->assertSee('data-step="'.$step->value.'"', false);
        }
    });

    it('keeps the sidebar setup badge until launch', function (): void {
        ($this->as)()->withSession(['vendor.setup_wizard_seen.'.$this->store->id => true])
            ->get(($this->url)('dashboard'))
            ->assertOk()
            ->assertSee('data-nav-badge="setup"', false);

        $this->store->update([Tenant::LAUNCH_PENDING => null]);
        // The test app keeps the first request's tenant model (stancl skips re-initialising
        // the same tenant); end tenancy so the next request resolves the launched store,
        // like a real new request does.
        $this->endTenancy();

        ($this->as)()->get(($this->url)('dashboard'))
            ->assertOk()
            ->assertDontSee('data-nav-badge="setup"', false);
    });
});

describe('payment readiness from gateway configuration', function (): void {
    it('is open without a store gateway', function (): void {
        expect(freshStepState($this->store, SetupStep::PaymentReadiness))->not->toBe(SetupStepState::Done);
    });

    it('is not done with the platform account only (decision #212)', function (): void {
        shopPlatformGateway($this->store);

        expect(freshStepState($this->store, SetupStep::PaymentReadiness))->not->toBe(SetupStepState::Done);
    });

    it('is open while the store row is inactive', function (): void {
        shopGateway($this->store, PaymentGatewayCode::Stripe, ['is_active' => false]);

        expect(freshStepState($this->store, SetupStep::PaymentReadiness))->not->toBe(SetupStepState::Done);
    });

    it('follows the connection check of the store own keys', function (): void {
        $keys = ['publishable_key' => 'pk_own', 'secret_key' => 'sk_own', 'webhook_secret' => 'whsec_own'];
        shopGateway($this->store, PaymentGatewayCode::Stripe, ['use_own' => true, 'credentials' => $keys, 'connection_status' => GatewayConnection::NotConnected]);

        expect(freshStepState($this->store, SetupStep::PaymentReadiness))->not->toBe(SetupStepState::Done);

        shopGateway($this->store, PaymentGatewayCode::Stripe, ['use_own' => true, 'credentials' => $keys, 'connection_status' => GatewayConnection::Connected]);

        expect(freshStepState($this->store, SetupStep::PaymentReadiness))->toBe(SetupStepState::Done);
    });

    it('is done with the store own keys and names the gateway with its mode', function (): void {
        shopGateway($this->store, PaymentGatewayCode::Stripe, ['use_own' => true, 'credentials' => ['publishable_key' => 'pk_test_own', 'secret_key' => 'sk_test_own'], 'connection_status' => GatewayConnection::Connected]);

        $detail = $this->store->run(fn (): string => app(OnboardingService::class)->progress($this->store->fresh())->step(SetupStep::PaymentReadiness)->detail);

        expect(freshStepState($this->store, SetupStep::PaymentReadiness))->toBe(SetupStepState::Done)
            ->and($detail)->toContain('Stripe')->toContain(__('platform::onboarding.steps.payment_readiness.mode.test'));
    });

    it('cannot be skipped any more', function (): void {
        ($this->as)()->post(($this->url)('onboarding/payment-readiness/skip'))->assertNotFound();

        expect(freshStepState($this->store, SetupStep::PaymentReadiness))->not->toBe(SetupStepState::Done);
    });
});

describe('hide and show the checklist', function (): void {
    it('hides the dashboard widget for the member only, then shows it again', function (): void {
        $other = setupMember($this->store, []);
        $session = ['vendor.setup_wizard_seen.'.$this->store->id => true];

        ($this->as)()->post(($this->url)('onboarding/checklist/hide'))
            ->assertRedirect(($this->url)('onboarding?tab=checklist'))
            ->assertSessionHas('success', __('platform::onboarding.checklist.hidden'));

        expect(($this->setting)(StoreSettingKey::SetupChecklistHidden))->toHaveKey((string) $this->owner->id);

        ($this->as)()->withSession($session)->get(($this->url)('dashboard'))->assertOk()->assertDontSee('data-setup-hide', false);
        ($this->as)($other)->withSession($session)->get(($this->url)('dashboard'))->assertOk()->assertSee('data-setup-hide', false);
        ($this->as)()->get(($this->url)('onboarding?tab=checklist'))->assertOk()->assertSee('data-setup-toggle="show"', false);

        ($this->as)()->postJson(($this->url)('onboarding/checklist/show'))->assertOk();

        expect(($this->setting)(StoreSettingKey::SetupChecklistHidden))->toBeNull();
        ($this->as)()->withSession($session)->get(($this->url)('dashboard'))->assertOk()->assertSee('data-setup-hide', false);
    });

    it('needs a panel member', function (): void {
        $this->post(($this->url)('onboarding/checklist/hide'))->assertRedirect();
        expect(($this->setting)(StoreSettingKey::SetupChecklistHidden))->toBeNull();
    });
});

describe('default pages reviewed', function (): void {
    it('marks the pages reviewed from the pages list', function (): void {
        ($this->as)()->get(($this->url)('store/pages'))->assertOk()->assertSee('data-pages-review-hint', false);

        ($this->as)()->post(($this->url)('onboarding/pages-reviewed'))
            ->assertRedirect(($this->url)('store/pages'))
            ->assertSessionHas('success', __('platform::onboarding.pages.reviewed'));

        expect(($this->setting)(StoreSettingKey::PagesReviewedAt))->toBeString()
            ->and(freshStepState($this->store, SetupStep::Pages))->toBe(SetupStepState::Done);

        ($this->as)()->get(($this->url)('store/pages'))->assertOk()->assertDontSee('data-pages-review-hint', false);
    });

    it('stamps the review on the first page save', function (): void {
        ($this->as)()->postJson(($this->url)('store/pages'), [
            'title' => ['en' => 'Our story', 'ar' => 'قصتنا'],
            'body' => ['en' => '<p>Since 2020.</p>', 'ar' => '<p>منذ 2020.</p>'],
            'is_active' => true,
            'show_in_footer' => true,
        ])->assertSuccessful();

        expect(($this->setting)(StoreSettingKey::PagesReviewedAt))->toBeString();
    });

    it('needs store.pages.manage', function (): void {
        $viewer = setupMember($this->store, ['store.pages.view']);

        ($this->as)($viewer)->post(($this->url)('onboarding/pages-reviewed'))->assertForbidden();
        expect(($this->setting)(StoreSettingKey::PagesReviewedAt))->toBeNull();
    });
});

describe('store details on Settings › General', function (): void {
    it('saves the description and address and completes the step', function (): void {
        ($this->as)()->putJson(($this->url)('settings/general'), [
            'store_name' => 'Megz Kids',
            'support_email' => '',
            'profit_percent' => '25',
            'timezone' => 'Asia/Riyadh',
            'description' => '  Kids clothes and toys  ',
            'address' => 'King Fahd Road, Riyadh',
        ])->assertOk();

        expect(($this->setting)(StoreSettingKey::StoreDescription))->toBe('Kids clothes and toys')
            ->and(($this->setting)(StoreSettingKey::StoreAddress))->toBe('King Fahd Road, Riyadh')
            ->and(freshStepState($this->store, SetupStep::StoreDetails))->toBe(SetupStepState::Done);

        ($this->as)()->get(($this->url)('settings/general'))->assertOk()->assertSee('Kids clothes and toys');
    });

    it('clears empty details and validates their length', function (): void {
        $payload = ['store_name' => 'Megz Kids', 'profit_percent' => '25', 'timezone' => 'Asia/Riyadh'];

        ($this->as)()->putJson(($this->url)('settings/general'), $payload + ['description' => str_repeat('a', 1001)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('description');

        ($this->as)()->putJson(($this->url)('settings/general'), $payload + ['description' => 'Toys', 'address' => 'Riyadh'])->assertOk();
        ($this->as)()->putJson(($this->url)('settings/general'), $payload + ['description' => '', 'address' => ''])->assertOk();

        expect(($this->setting)(StoreSettingKey::StoreDescription))->toBeNull()
            ->and(($this->setting)(StoreSettingKey::StoreAddress))->toBeNull();
    });
});

describe('soft-gate banners', function (): void {
    it('links Products to the theme step until a theme is chosen', function (): void {
        ($this->as)()->get(($this->url)('catalog/products'))
            ->assertOk()
            ->assertSee('data-setup-banner="theme"', false)
            ->assertSee(($this->url)('store/themes'), false);

        $this->store->forceFill(['theme_family' => 'souqify'])->save();
        $this->endTenancy(); // next request resolves the store with its theme (see above)

        ($this->as)()->get(($this->url)('catalog/products'))->assertOk()->assertDontSee('data-setup-banner="theme"', false);
    });

    it('links Orders to the gateway step until a gateway on the store own keys is ready', function (): void {
        shopPlatformGateway($this->store); // the platform account alone does not count (decision #212)

        ($this->as)()->get(($this->url)('sales/orders'))
            ->assertOk()
            ->assertSee('data-setup-banner="payment_readiness"', false)
            ->assertSee(($this->url)('settings/payment-gateways'), false);

        shopGateway($this->store, PaymentGatewayCode::Stripe, ['use_own' => true, 'credentials' => ['publishable_key' => 'pk_test_own', 'secret_key' => 'sk_test_own'], 'connection_status' => GatewayConnection::Connected]);

        ($this->as)()->get(($this->url)('sales/orders'))->assertOk()->assertDontSee('data-setup-banner="payment_readiness"', false);
    });
});
