<?php

use App\Modules\Ai\Services\StoreTranslation\AiTranslationOverviewService;
use App\Modules\Billing\Enums\AddonPurchaseStatus;
use App\Modules\Billing\Enums\AddonType;
use App\Modules\Billing\Enums\InvoiceType;
use App\Modules\Billing\Models\AddonPurchase;
use App\Modules\Billing\Models\Invoice;
use App\Modules\Billing\Models\PaymentLog;
use App\Modules\Billing\Services\AddonPurchaseService;
use App\Modules\Integrations\Enums\GatewayMode;
use App\Modules\Integrations\Enums\GatewayPurpose;
use App\Modules\Integrations\Enums\IntegrationSection;
use App\Modules\Integrations\Enums\PaymentGatewayCode;
use App\Modules\Integrations\Models\IntegrationSetting;
use App\Modules\Integrations\Models\PaymentGateway;
use App\Modules\Localization\Enums\TranslationRunStatus;
use App\Modules\Localization\Enums\TranslationRunTrigger;
use App\Modules\Localization\Events\StoreTranslationRunQueued;
use App\Modules\Localization\Models\Language;
use App\Modules\Localization\Models\StoreTranslationRun;
use App\Modules\Localization\Services\LanguageService;
use App\Modules\Localization\Services\StoreLanguageService;
use App\Modules\Localization\Services\TenantLanguageService;
use App\Shared\Money\Money;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

require_once __DIR__.'/../Integrations/IntegrationsHelpers.php';

/*
| Decision #199: a custom AI translation run of the store's own content into one language
| costs the admin's single USD price (Admin › Settings › Platform › Billing); 0 = free.
| Paid through the shared invoice checkout as an `ai_translation` add-on, run queued after
| payment, failed runs retried free, per-item translation and bought-language runs never
| charged, nothing charged while the AI cannot run.
*/

beforeEach(function (): void {
    config(['ai.providers.openai.api_key' => 'sk-test-key']);
    Notification::fake();
    $this->tenant = $this->createTenant('ctp-'.Str::lower(Str::random(6)), ['selling_country_ids' => null]);
    $this->tenant->run(fn () => app(TenantLanguageService::class)->enableCoreLanguages());
    $this->french = Language::query()->where('code', 'fr')->first() ?? Language::factory()->create(['code' => 'fr', 'name' => ['en' => 'French', 'ar' => 'الفرنسية'], 'native_name' => 'Français']);
    $this->french->update(['is_active' => true, 'is_free' => true, 'price_minor' => 0, 'country_ids' => null]);
    app(LanguageService::class)->activateForTenant($this->tenant, 'fr');
    $this->owner = $this->createVendorOwner($this->tenant, ['email' => 'owner-'.Str::lower(Str::random(6)).'@megz.test']);
    $this->url = fn (string $path = '') => $this->tenantUrl($this->tenant, 'admin/settings/ai-translation'.$path);
    $this->as = fn () => $this->actingAsVendor($this->owner, $this->tenant);
    $this->parts = ['language_code' => 'fr', 'scopes' => ['static_texts', 'products', 'categories', 'store_info', 'pages', 'marketing', 'navigation', 'emails']];
    $this->stripe = function (): void {
        $gateway = PaymentGateway::factory()->create(['code' => PaymentGatewayCode::Stripe, 'is_active' => true, 'sort_order' => 0, 'fee_percent_bps' => 0, 'fee_fixed_minor' => 0]);
        $gateway->configs()->create(['purpose' => GatewayPurpose::VendorPayments, 'is_enabled' => true, 'mode' => GatewayMode::Test, 'credentials' => ['publishable_key' => 'pk_test_1', 'secret_key' => 'sk_test_1', 'webhook_secret' => 'whsec_test_secret']]);
        Http::fake(['https://api.stripe.com/v1/checkout/sessions*' => fn (HttpRequest $request) => $request->method() === 'POST'
            ? Http::response(['id' => 'cs_test_ctp', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_ctp'])
            : Http::response(['id' => 'cs_test_ctp', 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_ctp', 'amount_total' => 1500, 'currency' => 'usd'])]);
    };
    $this->runs = fn () => StoreTranslationRun::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->get();
});

it('saves the price in USD as minor units on Admin › Settings › Platform › Billing', function (): void {
    $admin = integrationsAdmin('settings.manage');

    $this->actingAs($admin, 'admin')->get($this->centralUrl('/admin/settings/platform/billing'))->assertOk()
        ->assertSee(__('integrations::admin.sections.billing.fields.custom_translation_price_minor'))
        ->assertSee(__('integrations::admin.sections.billing.help.custom_translation_price_minor'));

    $this->actingAs($admin, 'admin')->putJson($this->centralUrl('/admin/settings/platform/billing'), ['custom_translation_price_minor' => '12.5'])->assertOk();
    expect(IntegrationSetting::query()->where('group', IntegrationSection::Billing->value)->where('key', 'custom_translation_price_minor')->value('value'))->toBe('1250')
        ->and(config('billing.custom_translation_price_minor'))->toBe(1250);

    $this->actingAs($admin, 'admin')->putJson($this->centralUrl('/admin/settings/platform/billing'), ['custom_translation_price_minor' => '-1'])
        ->assertUnprocessable()->assertJsonValidationErrors('custom_translation_price_minor');
    $this->actingAs($admin, 'admin')->putJson($this->centralUrl('/admin/settings/platform/billing'), ['custom_translation_price_minor' => '1.005'])
        ->assertUnprocessable()->assertJsonValidationErrors('custom_translation_price_minor');
});

it('queues the custom run at once while the price is 0', function (): void {
    Event::fake([StoreTranslationRunQueued::class]);
    config(['billing.custom_translation_price_minor' => 0]);
    ($this->as)();

    $this->get(($this->url)())->assertOk()->assertSee(__('ai::ai_translation.parts.submit'))->assertSee(__('ai::ai_translation.parts.price_free'));
    $this->postJson(($this->url)('/parts'), $this->parts + ['gateway' => 'stripe'])->assertUnprocessable()->assertJsonValidationErrors('gateway');
    $this->postJson(($this->url)('/parts'), ['language_code' => 'ar'] + $this->parts)->assertUnprocessable();

    $this->postJson(($this->url)('/parts'), $this->parts)->assertOk()->assertJsonPath('message', __('ai::ai_translation.parts.queued'));
    $run = ($this->runs)()->sole();
    expect($run->trigger)->toBe(TranslationRunTrigger::Custom)
        ->and($run->sections)->toBeNull()
        ->and($run->addon_purchase_id)->toBeNull();
    expect(AddonPurchase::withoutTenantScope()->where('tenant_id', $this->tenant->id)->count())->toBe(0);

    // A second run of the same language waits until this one finishes.
    $this->postJson(($this->url)('/parts'), $this->parts)->assertUnprocessable()
        ->assertJsonPath('message', __('localization::custom_translation.errors.running', ['language' => 'French · Français']));
});

it('makes the store pay the admin price first, then queues the run once', function (): void {
    Event::fake([StoreTranslationRunQueued::class]);
    config(['billing.custom_translation_price_minor' => 1500]);
    ($this->stripe)();
    ($this->as)();

    $this->get(($this->url)())->assertOk()->assertSee(__('ai::ai_translation.parts.pay', ['price' => '$15.00']));
    $this->get($this->tenantUrl($this->tenant, 'admin/settings/translations?locale=fr&tab=missing'))->assertOk()
        ->assertSee(__('localization::vendor_translations.translate_missing_paid', ['price' => '$15.00']));

    // Never free through a side door: no gateway, translate missing, run again.
    $this->postJson(($this->url)('/parts'), $this->parts)->assertUnprocessable()->assertJsonValidationErrors('gateway');
    $this->postJson($this->tenantUrl($this->tenant, 'admin/settings/translations/static/translate-missing'), ['locale' => 'fr'])
        ->assertUnprocessable()->assertJsonPath('message', __('localization::custom_translation.errors.payment_required', ['price' => '$15.00']));
    expect(($this->runs)())->toHaveCount(0);

    $this->post(($this->url)('/parts'), $this->parts + ['gateway' => 'stripe'])->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_ctp');
    $purchase = AddonPurchase::withoutTenantScope()->where('tenant_id', $this->tenant->id)->sole();
    $invoice = Invoice::query()->withoutGlobalScopes()->where('billable_id', $purchase->id)->sole();
    $log = PaymentLog::query()->withoutGlobalScopes()->sole();
    expect($purchase->type)->toBe(AddonType::AiTranslation)
        ->and($purchase->item_code)->toBe('fr')
        ->and($purchase->amount_minor)->toBe(1500)
        ->and($purchase->currency)->toBe('USD')
        ->and($invoice->type)->toBe(InvoiceType::AiTranslationAddon)
        ->and($log->amount_minor)->toBe(1500)
        ->and($log->currency)->toBe('USD');
    expect(($this->runs)())->toHaveCount(0);

    $this->get(($this->url)('/payments/'.$log->id.'/result'))->assertRedirect(($this->url)());
    $this->get(($this->url)())->assertOk()->assertSee(__('ai::ai_translation.result.custom_paid', ['language' => 'French', 'amount' => '$15.00']));

    $run = ($this->runs)()->sole();
    expect($purchase->fresh()->status)->toBe(AddonPurchaseStatus::Paid)
        ->and($run->trigger)->toBe(TranslationRunTrigger::Custom)
        ->and($run->addon_purchase_id)->toBe($purchase->id)
        ->and($run->language_code)->toBe('fr');

    // Settling the same purchase again (webhook) never queues a second run.
    app(AddonPurchaseService::class)->markPaid($purchase->fresh());
    expect(($this->runs)())->toHaveCount(1);

    // A failed run is retried free: no new purchase, no payment.
    $run->forceFill(['status' => TranslationRunStatus::Failed, 'last_error' => 'Timeout'])->save();
    $this->postJson(($this->url)('/runs/'.$run->id.'/retry'))->assertOk();
    expect($run->fresh()->status)->toBe(TranslationRunStatus::Queued)
        ->and(AddonPurchase::withoutTenantScope()->where('tenant_id', $this->tenant->id)->count())->toBe(1);

    // Run again of a completed run is a new paid run.
    $run->forceFill(['status' => TranslationRunStatus::Completed])->save();
    $this->postJson(($this->url)('/runs/'.$run->id.'/run-again'))->assertUnprocessable();

    // The purchase shows on the admin's purchases list with its type and on the store's history.
    $this->actingAs(integrationsAdmin('localization.purchases.view'), 'admin')
        ->getJson($this->centralUrl('/admin/localization/purchases/data').'?draw=1&start=0&length=10&type=ai_translation')
        ->assertOk()->assertJsonPath('data.0.purchase', __('localization::purchases.ai_translation_of', ['language' => 'French']));
});

it('refuses before any payment when the AI cannot run', function (): void {
    config(['ai.providers.openai.api_key' => null, 'billing.custom_translation_price_minor' => 1500]);
    $this->useSettings(IntegrationSection::Ai, ['action_store_translation_provider' => 'openai']);
    ($this->stripe)();
    ($this->as)();
    $reason = (string) __('ai::providers.unavailable.not_configured');

    $this->get(($this->url)())->assertOk()->assertSee('data-ai-unavailable', false)->assertSee($reason)
        ->assertSee(__('ai::ai_translation.parts.pay', ['price' => '$15.00']));
    $this->post(($this->url)('/parts'), $this->parts + ['gateway' => 'stripe'])->assertRedirect(($this->url)())->assertSessionHas('error', $reason);

    expect(AddonPurchase::withoutTenantScope()->where('tenant_id', $this->tenant->id)->count())->toBe(0)
        ->and(PaymentLog::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(($this->runs)())->toHaveCount(0);
});

it('never charges the run included in a bought language and counts only bought languages as paid', function (): void {
    Event::fake([StoreTranslationRunQueued::class]);
    config(['billing.custom_translation_price_minor' => 1500]);
    $run = app(StoreLanguageService::class)->queueRun((int) $this->tenant->id, $this->french->id, 'fr', 4242);
    expect($run->trigger)->toBe(TranslationRunTrigger::Purchase);

    $custom = app(StoreLanguageService::class)->queueRun((int) $this->tenant->id, $this->french->id, 'de', 4343, TranslationRunTrigger::Custom);
    expect($custom->trigger)->toBe(TranslationRunTrigger::Custom);

    $stats = app(AiTranslationOverviewService::class)->stats($this->tenant);
    expect($stats['paid_languages'])->toBe(1);
});

it('replaces an open custom purchase when the admin price changes', function (): void {
    $service = app(AddonPurchaseService::class);
    $first = $service->purchaseCustomTranslation((int) $this->tenant->id, 'fr', 'French', Money::ofMinor(1500));
    expect($service->purchaseCustomTranslation((int) $this->tenant->id, 'fr', 'French', Money::ofMinor(1500))->id)->toBe($first->id);

    $second = $service->purchaseCustomTranslation((int) $this->tenant->id, 'fr', 'French', Money::ofMinor(2000));
    expect($second->id)->not->toBe($first->id)
        ->and($second->amount_minor)->toBe(2000)
        ->and($first->fresh()->status)->toBe(AddonPurchaseStatus::Cancelled);
});
