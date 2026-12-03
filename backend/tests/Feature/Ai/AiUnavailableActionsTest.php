<?php

use App\Modules\Ai\Enums\AdminTranslationKind;
use App\Modules\Ai\Enums\AdminTranslationRunStatus;
use App\Modules\Ai\Models\AdminTranslationRun;
use App\Modules\Billing\Models\AddonPurchase;
use App\Modules\Identity\Database\Seeders\CentralPermissionSeeder;
use App\Modules\Identity\Models\Admin;
use App\Modules\Integrations\Enums\GatewayMode;
use App\Modules\Integrations\Enums\GatewayPurpose;
use App\Modules\Integrations\Enums\IntegrationSection;
use App\Modules\Integrations\Enums\PaymentGatewayCode;
use App\Modules\Integrations\Models\PaymentGateway;
use App\Modules\Localization\Jobs\TranslateMissingStaticTexts;
use App\Modules\Localization\Models\Language;
use App\Modules\Localization\Services\LanguageService;
use App\Modules\Localization\Services\StaticTexts\StaticTextCatalog;
use App\Modules\Localization\Services\TenantLanguageService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/*
| Decision #187: an AI button whose provider cannot run is disabled with the reason
| (data-ai-unavailable + ai::partials.unavailable), and a forced request gets that same
| reason as a 422 — never a provider error or a 500. Every translation action here runs
| on OpenAI without a key ("not configured").
*/

beforeEach(function (): void {
    Notification::fake();
    Queue::fake();
    config(['ai.providers.openai.api_key' => null]);
    $this->useSettings(IntegrationSection::Ai, [
        'action_custom_translation_provider' => 'openai',
        'action_admin_translation_provider' => 'openai',
        'action_store_translation_provider' => 'openai',
    ]);
    $this->reason = (string) __('ai::providers.unavailable.not_configured');
    $this->french = Language::query()->where('code', 'fr')->first() ?? Language::factory()->create(['code' => 'fr', 'name' => ['en' => 'French', 'ar' => 'الفرنسية'], 'native_name' => 'Français']);
    $this->french->update(['is_active' => true, 'price_minor' => 4900, 'country_ids' => null]);
});

function unavailableAiAdmin(): Admin
{
    test()->seed(CentralPermissionSeeder::class);
    $admin = Admin::factory()->create();
    $admin->givePermissionTo(['dashboard.view', 'localization.languages.manage', 'localization.translations.manage']);

    return $admin;
}

it('disables the vendor store-translation buttons and refuses forced suggestions and runs with the reason', function (): void {
    $tenant = $this->createTenant('aiu-'.Str::lower(Str::random(6)), ['selling_country_ids' => null]);
    $tenant->run(fn () => app(TenantLanguageService::class)->enableCoreLanguages());
    app(LanguageService::class)->activateForTenant($tenant, 'fr');
    $owner = $this->createVendorOwner($tenant, ['email' => 'owner-'.Str::lower(Str::random(6)).'@megz.test']);
    $url = fn (string $path = '') => $this->tenantUrl($tenant, 'admin/settings/translations'.$path);
    $this->actingAsVendor($owner, $tenant);

    $this->get($url('?locale=fr'))->assertOk()
        ->assertSee('data-ai-unavailable', false)
        ->assertSee($this->reason)
        ->assertDontSee('static/translate-missing', false);

    $key = app(StaticTextCatalog::class)->keys()[0];
    $this->postJson($url('/static/suggest'), ['key' => $key, 'locale' => 'fr'])
        ->assertUnprocessable()
        ->assertJsonPath('message', $this->reason);
    $this->postJson($url('/static/translate-missing'), ['locale' => 'fr'])
        ->assertUnprocessable()
        ->assertJsonPath('message', $this->reason);
    Queue::assertNotPushed(TranslateMissingStaticTexts::class);
});

it('blocks paying for a language while its translation cannot run', function (): void {
    $tenant = $this->createTenant('aiu-'.Str::lower(Str::random(6)), ['selling_country_ids' => null]);
    $tenant->run(fn () => app(TenantLanguageService::class)->enableCoreLanguages());
    $owner = $this->createVendorOwner($tenant, ['email' => 'owner-'.Str::lower(Str::random(6)).'@megz.test']);
    $gateway = PaymentGateway::factory()->create(['code' => PaymentGatewayCode::Stripe, 'is_active' => true, 'sort_order' => 0, 'fee_percent_bps' => 0, 'fee_fixed_minor' => 0]);
    $gateway->configs()->create(['purpose' => GatewayPurpose::VendorPayments, 'is_enabled' => true, 'mode' => GatewayMode::Test, 'credentials' => ['publishable_key' => 'pk_test_1', 'secret_key' => 'sk_test_1', 'webhook_secret' => 'whsec_test_secret']]);
    Http::preventStrayRequests();
    $this->actingAsVendor($owner, $tenant);

    $this->get($this->tenantUrl($tenant, 'admin/settings/languages?buy='.$this->french->id))->assertOk()
        ->assertSee('data-ai-unavailable', false)
        ->assertDontSee('data-language-purchase', false);

    $this->postJson($this->tenantUrl($tenant, 'admin/settings/languages/'.$this->french->id.'/purchase'), ['gateway' => 'stripe'])
        ->assertUnprocessable()
        ->assertJsonPath('message', $this->reason);
    $this->postJson($this->tenantUrl($tenant, 'admin/onboarding/setup/languages/'.$this->french->id.'/purchase'), ['gateway' => 'stripe'])
        ->assertUnprocessable()
        ->assertJsonPath('message', $this->reason);
    expect(AddonPurchase::query()->withoutGlobalScopes()->exists())->toBeFalse();
});

it('refuses the admin language runs, one-key suggestion, retry and "save and generate" with the reason', function (): void {
    $admin = unavailableAiAdmin();
    $this->actingAs($admin, 'admin');
    $central = fn (string $path): string => $this->centralUrl('/admin/localization/'.$path);

    $this->get($central('languages/'.$this->french->id.'/edit'))->assertOk()
        ->assertSee('data-ai-unavailable', false)
        ->assertDontSee('data-language-generate', false);

    $this->postJson($central('ai-translation/catalog'), ['locale' => 'fr'])->assertUnprocessable()->assertJsonPath('message', $this->reason);
    $this->postJson($central('ai-translation/generate'), ['locale' => 'fr'])->assertUnprocessable()->assertJsonPath('message', $this->reason);

    $run = AdminTranslationRun::query()->create([
        'kind' => AdminTranslationKind::Catalog,
        'locale' => 'fr',
        'status' => AdminTranslationRunStatus::Failed,
        'sections' => array_fill_keys(AdminTranslationKind::Catalog->sections(), ['total' => 0, 'done' => 0, 'failed' => 0]),
        'admin_id' => $admin->id,
    ]);
    $this->postJson($central('ai-translation/runs/'.$run->id.'/retry'))->assertUnprocessable()->assertJsonPath('message', $this->reason);
    expect($run->fresh()->status)->toBe(AdminTranslationRunStatus::Failed);

    $this->putJson($central('languages/'.$this->french->id), [
        'name' => ['en' => 'French', 'ar' => 'الفرنسية'],
        'native_name' => 'Français',
        'direction' => 'ltr',
        'is_active' => 1,
        'is_free' => 0,
        'price' => '49',
        'sort_order' => 3,
        'generate' => 1,
    ])->assertUnprocessable()->assertJsonValidationErrors(['generate' => $this->reason]);
});
