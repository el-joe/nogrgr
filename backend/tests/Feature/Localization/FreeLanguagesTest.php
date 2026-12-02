<?php

use App\Modules\Ai\Enums\AdminTranslationKind;
use App\Modules\Ai\Jobs\StartAdminTranslationRun;
use App\Modules\Ai\Models\AdminTranslationRun;
use App\Modules\Identity\Database\Seeders\CentralPermissionSeeder;
use App\Modules\Identity\Models\Admin;
use App\Modules\Localization\Enums\TenantLanguageSource;
use App\Modules\Localization\Events\StaticTextsNeedTranslation;
use App\Modules\Localization\Events\StoreTranslationRunQueued;
use App\Modules\Localization\Models\Language;
use App\Modules\Localization\Models\StoreTranslationRun;
use App\Modules\Localization\Models\TenantLanguage;
use App\Modules\Localization\Models\TenantStaticText;
use App\Modules\Localization\Models\TranslationOverride;
use App\Modules\Localization\Services\StaticTexts\StaticTextCatalog;
use App\Modules\Localization\Services\StaticTexts\StaticTextResolver;
use App\Modules\Localization\Services\StaticTexts\StaticTextSyncService;
use App\Modules\Localization\Services\StoreLanguages;
use App\Modules\Localization\Services\TenantLanguageService;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/*
| Decision #184 — free languages: the admin marks a language free (no price) and
| generates it with the existing admin AI runs; a store switches it on at once with no
| payment, no run and no copied rows; storefront texts fall back to the platform's
| translation of each key.
*/

function freeLanguagesAdmin(): Admin
{
    test()->seed(CentralPermissionSeeder::class);
    $admin = Admin::factory()->create();
    $admin->givePermissionTo(['dashboard.view', 'localization.languages.view', 'localization.languages.manage']);

    return $admin;
}

function freeLanguagePayload(array $overrides = []): array
{
    return array_replace([
        'code' => 'tr',
        'name' => ['en' => 'Turkish', 'ar' => 'التركية'],
        'native_name' => 'Türkçe',
        'direction' => 'ltr',
        'flag' => 'tr',
        'is_active' => '1',
        'is_free' => '1',
        'sort_order' => '5',
    ], $overrides);
}

it('saves a free language without a price and still requires one for a paid language', function (): void {
    $this->actingAs(freeLanguagesAdmin(), 'admin');

    $this->postJson($this->centralUrl('/admin/localization/languages'), freeLanguagePayload())->assertCreated();
    $language = Language::query()->where('code', 'tr')->sole();

    expect($language->is_free)->toBeTrue()
        ->and($language->price_minor)->toBe(0)
        ->and($language->isFreeToEnable())->toBeTrue()
        ->and($language->isPurchasable())->toBeFalse();

    $this->postJson($this->centralUrl('/admin/localization/languages'), freeLanguagePayload(['code' => 'de', 'is_free' => '0']))
        ->assertStatus(422)->assertJsonValidationErrors(['price']);

    $this->putJson($this->centralUrl("/admin/localization/languages/{$language->id}"), freeLanguagePayload(['code' => null, 'is_free' => '0', 'price' => '25']))->assertOk();
    expect($language->refresh()->is_free)->toBeFalse()->and($language->price_minor)->toBe(2500);
});

it('queues the catalogue and static texts runs on "Save and generate with AI" and from the list action', function (): void {
    Bus::fake([StartAdminTranslationRun::class]);
    $this->actingAs(freeLanguagesAdmin(), 'admin');

    $this->postJson($this->centralUrl('/admin/localization/languages'), freeLanguagePayload(['generate' => '1']))->assertCreated();

    expect(AdminTranslationRun::query()->where('locale', 'tr')->pluck('kind')->map->value->sort()->values()->all())
        ->toBe([AdminTranslationKind::Catalog->value, AdminTranslationKind::StaticKeys->value]);

    // Active runs are reused: asking again does not start a second pair.
    $this->postJson($this->centralUrl('/admin/localization/ai-translation/generate'), ['locale' => 'tr'])->assertOk()->assertJsonStructure(['data' => ['runs']]);
    expect(AdminTranslationRun::query()->where('locale', 'tr')->count())->toBe(2);

    $this->getJson($this->centralUrl('/admin/localization/languages/data?search=Turkish'))->assertOk()->assertSee('data-ai-run-open', false);
});

it('does not generate an inactive language and needs the manage permission', function (): void {
    Bus::fake([StartAdminTranslationRun::class]);
    $admin = freeLanguagesAdmin();
    $this->actingAs($admin, 'admin');

    $this->postJson($this->centralUrl('/admin/localization/languages'), freeLanguagePayload(['is_active' => '0', 'generate' => '1']))->assertCreated();
    $this->postJson($this->centralUrl('/admin/localization/ai-translation/generate'), ['locale' => 'tr'])->assertStatus(422);
    expect(AdminTranslationRun::query()->count())->toBe(0);

    $admin->revokePermissionTo('localization.languages.manage');
    $this->postJson($this->centralUrl('/admin/localization/ai-translation/generate'), ['locale' => 'tr'])->assertForbidden();
});

it('lets a store switch a free language on at once: no payment, no run, no copied texts', function (): void {
    Notification::fake();
    Event::fake([StoreTranslationRunQueued::class, StaticTextsNeedTranslation::class]);
    $tenant = $this->createTenant('free-'.Str::lower(Str::random(6)), ['selling_country_ids' => null]);
    $tenant->run(fn () => app(TenantLanguageService::class)->enableCoreLanguages());
    $owner = $this->createVendorOwner($tenant);
    $free = Language::factory()->free()->create(['code' => 'tr', 'name' => ['en' => 'Turkish', 'ar' => 'التركية'], 'native_name' => 'Türkçe']);
    $paid = Language::factory()->create(['code' => 'de', 'name' => ['en' => 'German', 'ar' => 'الألمانية'], 'native_name' => 'Deutsch', 'price_minor' => 4900]);
    $url = fn (string $path = '') => $this->tenantUrl($tenant, 'admin/settings/languages'.$path);
    $this->actingAsVendor($owner, $tenant);

    $this->get($url())->assertOk()
        ->assertSee('data-free-language="tr"', false)
        ->assertSee('data-purchasable="de"', false)
        ->assertSee(__('localization::vendor_languages.enable'));

    $this->postJson($url("/{$paid->id}/enable"))->assertStatus(422);
    $this->postJson($url("/{$free->id}/enable"))->assertOk();

    $state = $tenant->run(fn (): array => [
        'row' => TenantLanguage::query()->where('language_code', 'tr')->first(),
        'texts' => TenantStaticText::query()->where('locale', 'tr')->count(),
        'switcher' => array_keys(app(StoreLanguages::class)->all()),
    ]);

    expect($state['row']?->is_enabled)->toBeTrue()
        ->and($state['row']->source)->toBe(TenantLanguageSource::Free)
        ->and($state['texts'])->toBe(0)
        ->and($state['switcher'])->toContain('tr')
        ->and(StoreTranslationRun::query()->where('tenant_id', $tenant->id)->count())->toBe(0);

    Event::assertNotDispatched(StoreTranslationRunQueued::class);
    $this->get($url())->assertOk()->assertDontSee('data-free-language="tr"', false);

    // A later base-text sync never asks for a per-store translation of a free language.
    $tenant->run(fn () => app(StaticTextSyncService::class)->syncCurrentTenant());
    Event::assertNotDispatched(StaticTextsNeedTranslation::class, fn (StaticTextsNeedTranslation $event): bool => in_array('tr', $event->locales, true));
});

it('falls back to the platform translation of a storefront text when the store has no own row', function (): void {
    $tenant = $this->createTenant('fb-'.Str::lower(Str::random(6)), ['selling_country_ids' => null]);
    $key = array_key_first(app(StaticTextCatalog::class)->lines('en'));
    TranslationOverride::query()->create(['file' => StaticTextCatalog::FILE, 'key' => $key, 'locale' => 'tr', 'value' => 'Platform çevirisi']);
    app(StaticTextCatalog::class)->flush();

    $value = $tenant->run(fn (): string => app(StaticTextResolver::class)->get($key, [], 'tr'));

    expect($value)->toBe('Platform çevirisi');
});
