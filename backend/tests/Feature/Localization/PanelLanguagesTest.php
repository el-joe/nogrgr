<?php

use App\Modules\Identity\Database\Seeders\CentralPermissionSeeder;
use App\Modules\Identity\Models\Admin;
use App\Modules\Localization\DTOs\TranslationValuesData;
use App\Modules\Localization\Models\Language;
use App\Modules\Localization\Models\TranslationOverride;
use App\Modules\Localization\Services\PanelLanguages;
use App\Modules\Localization\Services\Translations\TranslationEditorService;
use App\Modules\Localization\Support\PanelTextCache;
use App\Shared\Support\Locale;

/*
| Decision #195 — a generated language is a panel interface language: offered in the
| admin / vendor / affiliate switches once its panel texts exist, served from
| translation_overrides with per-key fallback to English, cached per locale.
*/

function panelLanguagesAdmin(): Admin
{
    test()->seed(CentralPermissionSeeder::class);
    $admin = Admin::factory()->create();
    $admin->givePermissionTo(['dashboard.view']);

    return $admin;
}

function panelLanguage(string $code, array $attributes = []): Language
{
    return Language::query()->updateOrCreate(['code' => $code], array_replace([
        'name' => ['en' => strtoupper($code)],
        'native_name' => 'Native '.$code,
        'direction' => 'ltr',
        'is_active' => true,
        'is_free' => true,
        'price_minor' => 0,
        'sort_order' => 50,
    ], $attributes));
}

function panelOverride(string $file, string $key, string $locale, string $value): void
{
    TranslationOverride::query()->create(['file' => $file, 'key' => $key, 'locale' => $locale, 'value' => $value]);
    PanelTextCache::bump();
    app(PanelLanguages::class)->forget();
}

it('offers generated languages with panel texts, greys those without and hides inactive ones', function (): void {
    panelLanguage('fr');
    panelOverride('ui', 'skip_to_content', 'fr', 'Aller au contenu');
    panelLanguage('de');
    panelLanguage('it', ['is_active' => false]);
    panelOverride('ui', 'skip_to_content', 'it', 'Vai al contenuto');

    $languages = Locale::panel();

    expect(array_keys($languages))->toContain('en', 'ar', 'fr', 'de')->not->toContain('it')
        ->and($languages['en']['ready'])->toBeTrue()
        ->and($languages['fr']['ready'])->toBeTrue()
        ->and($languages['de']['ready'])->toBeFalse()
        ->and(Locale::panelChoices())->toHaveKeys(['en', 'ar', 'fr'])->not->toHaveKey('de');

    $this->actingAs(panelLanguagesAdmin(), 'admin')
        ->get($this->centralUrl('/admin'))
        ->assertOk()
        ->assertSee('Native fr')
        ->assertSee('Native de')
        ->assertSee(__('ui.language_not_ready'));
});

it('does not count storefront texts as panel texts', function (): void {
    panelLanguage('fr');
    panelOverride('storefront', 'shell.search', 'fr', 'Rechercher');

    expect(Locale::isPanelLanguage('fr'))->toBeFalse();
});

it('serves the panel in a generated language with per-key English fallback', function (): void {
    panelLanguage('fr');
    panelOverride('ui', 'skip_to_content', 'fr', 'Aller au contenu');

    $response = $this->actingAs(panelLanguagesAdmin(), 'admin')
        ->get($this->centralUrl('/admin?lang=fr'))
        ->assertOk()
        ->assertCookie('locale', 'fr', false)
        ->assertSee('lang="fr"', false)
        ->assertSee('dir="ltr"', false)
        ->assertSee('Aller au contenu');

    expect(app()->getLocale())->toBe('fr');
    $response->assertSee(trans('ui.search.placeholder', [], 'en'));
});

it('refuses a language whose panel texts were never generated', function (): void {
    panelLanguage('de');

    $this->actingAs(panelLanguagesAdmin(), 'admin')
        ->get($this->centralUrl('/admin?lang=de'))
        ->assertOk()
        ->assertSee('lang="en"', false);
});

it('keeps the central website on the base languages', function (): void {
    panelLanguage('fr');
    panelOverride('ui', 'skip_to_content', 'fr', 'Aller au contenu');

    $this->withUnencryptedCookie('locale', 'fr')
        ->get($this->centralUrl('/'))
        ->assertOk()
        ->assertSee('lang="en"', false);
});

it('saves a generated language as the admin panel language only when it is ready', function (): void {
    panelLanguage('fr');
    panelLanguage('de');
    panelOverride('ui', 'skip_to_content', 'fr', 'Aller au contenu');
    $admin = panelLanguagesAdmin();

    $this->actingAs($admin, 'admin')
        ->putJson($this->centralUrl('/admin/account'), ['name' => $admin->name, 'email' => $admin->email, 'locale' => 'de'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('locale');

    $this->actingAs($admin, 'admin')
        ->putJson($this->centralUrl('/admin/account'), ['name' => $admin->name, 'email' => $admin->email, 'locale' => 'fr'])
        ->assertOk()
        ->assertCookie('locale', 'fr', false);

    expect($admin->fresh()->locale)->toBe('fr');
});

it('falls back per key inside whole groups, validation messages included', function (): void {
    panelLanguage('fr');
    panelOverride('validation', 'required', 'fr', 'Le champ :attribute est obligatoire.');
    app('translator')->setLoaded([]);

    expect(trans('validation.required', ['attribute' => 'x'], 'fr'))->toBe('Le champ x est obligatoire.')
        ->and(trans('validation.email', ['attribute' => 'x'], 'fr'))->toBe(trans('validation.email', ['attribute' => 'x'], 'en'))
        ->and(array_keys((array) trans('validation', [], 'fr')))->toEqual(array_keys((array) trans('validation', [], 'en')))
        ->and(trans('js', [], 'fr'))->toEqual(trans('js', [], 'en'));
});

it('busts the cached texts when an override is saved', function (): void {
    panelLanguage('fr');
    $editor = app(TranslationEditorService::class);

    $editor->putMany('ui', 'fr', ['skip_to_content' => 'Aller au contenu']);
    expect(trans('ui.skip_to_content', [], 'fr'))->toBe('Aller au contenu')
        ->and(Locale::isPanelLanguage('fr'))->toBeFalse(); // memoised for this request

    app(PanelLanguages::class)->forget();
    expect(Locale::isPanelLanguage('fr'))->toBeTrue();

    $editor->save(new TranslationValuesData('ui', 'skip_to_content', ['fr' => 'Passer au contenu']));
    expect(trans('ui.skip_to_content', [], 'fr'))->toBe('Passer au contenu');
});

it('takes the direction of a generated language from its row', function (): void {
    panelLanguage('ku', ['direction' => 'rtl']);
    panelOverride('ui', 'skip_to_content', 'ku', 'Qu');

    expect(Locale::isRtl('ku'))->toBeTrue()
        ->and(Locale::isRtl('fr'))->toBeFalse()
        ->and(Locale::isRtl('fa'))->toBeTrue();
});
