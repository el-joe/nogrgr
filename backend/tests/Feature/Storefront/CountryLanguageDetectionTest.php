<?php

use App\Modules\Localization\Models\Country;
use App\Modules\Localization\Models\TenantLanguage;
use App\Modules\Localization\Services\StoreLanguages;
use App\Modules\Localization\Services\TenantLanguageService;
use App\Modules\Storefront\Services\StorefrontContext;

require_once __DIR__.'/../Commerce/StoreApiHelpers.php';

/*
| Decision #179: a first storefront visit opens in the main language of the visitor's
| country when the store has it on (else the store default); a language the shopper picked
| (`?lang=` → `locale` cookie) wins and stays; `?country=XX` overrides the detection.
*/

beforeEach(function (): void {
    $this->shop = shopSetup();
    $this->shop->tenant->run(function (): void {
        app(TenantLanguageService::class)->enableCoreLanguages();
        TenantLanguage::query()->update(['is_default' => false]);
        TenantLanguage::query()->where('language_code', 'en')->update(['is_default' => true]);
        app(StoreLanguages::class)->forget();
    });
    tenancy()->end();
    Country::query()->whereKey($this->shop->sa->id)->update(['language_code' => 'ar']);
    Country::query()->whereKey($this->shop->ae->id)->update(['language_code' => 'tr']);
    $this->home = $this->tenantUrl($this->shop->tenant, '/account/login');
});

it('opens a first visit in the language of the country', function (array $headers, string $query, string $lang): void {
    $this->get($this->home.$query, $headers)->assertOk()->assertSee('<html lang="'.$lang.'"', false);
})->with([
    'geo header, language on' => [['CF-IPCountry' => 'SA'], '', 'ar'],
    'country override, language on' => [['Accept-Language' => 'en-US'], '?country=SA', 'ar'],
    'country language not in the store: store default' => [['CF-IPCountry' => 'AE'], '', 'en'],
    'country the store does not sell to: store default' => [['CF-IPCountry' => 'FR'], '', 'en'],
    '?lang= is authoritative' => [['CF-IPCountry' => 'SA'], '?lang=en', 'en'],
]);

it('keeps a manual language when the country changes and re-derives an automatic one', function (): void {
    $this->get($this->home.'?country=SA')->assertSee('<html lang="ar"', false);
    app()->forgetScopedInstances();
    $this->get($this->home.'?country=FR')->assertSee('<html lang="en"', false);
    app()->forgetScopedInstances();

    $this->withUnencryptedCookie('locale', 'en')->get($this->home.'?country=SA')->assertSee('<html lang="en"', false);
});

it('keeps the override in the session and drops an earlier switcher country', function (): void {
    $this->withSession([StorefrontContext::COUNTRY_SESSION_KEY => $this->shop->sa->id])
        ->get($this->home.'?country=ae')
        ->assertSessionHas(StorefrontContext::COUNTRY_OVERRIDE_SESSION_KEY, 'AE')
        ->assertSessionMissing(StorefrontContext::COUNTRY_SESSION_KEY);
});

it('lists only the languages of the store', function (): void {
    $this->shop->tenant->run(function (): void {
        expect(app(StoreLanguages::class)->codes())->toEqualCanonicalizing(['ar', 'en'])
            ->and(app(StoreLanguages::class)->default())->toBe('en')
            ->and(app(StoreLanguages::class)->supports('tr'))->toBeFalse();
    });
});
