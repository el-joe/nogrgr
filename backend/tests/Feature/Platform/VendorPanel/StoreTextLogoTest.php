<?php

use App\Modules\Notifications\Services\MailLayoutService;
use App\Modules\Platform\DTOs\Logo\LogoSettingsData;
use App\Modules\Platform\Enums\LogoFont;
use App\Modules\Platform\Enums\LogoType;
use App\Modules\Platform\Enums\SetupStep;
use App\Modules\Platform\Enums\StoreSettingKey;
use App\Modules\Platform\Models\StoreSetting;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Services\OnboardingService;
use App\Modules\Platform\Services\StoreSettingsService;
use App\Modules\Storefront\Services\Appearance\StorefrontAppearance;
use App\Modules\Storefront\Services\Pages\StorePageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/*
| Store logo: image or text logo (old project's logo builder parity) — Appearance › Logo
| and the setup checklist logo step validate the same fields, the "logo" step is done for
| an image OR a non-empty text logo, and x-sf::logo / the appearance stylesheet / the
| store e-mails render the text logo.
*/

beforeEach(function (): void {
    $this->tenant = $this->createTenant('logo-'.Str::lower(Str::random(6)), ['name' => 'Nova']);
    $this->owner = $this->createVendorOwner($this->tenant);
    $this->appearanceUrl = $this->tenantUrl($this->tenant, 'admin/store/appearance/logo');
    $this->onboardingUrl = $this->tenantUrl($this->tenant, 'admin/onboarding/logo');
    $this->style = fn (): ?array => $this->tenant->run(fn () => StoreSetting::query()->where('key', StoreSettingKey::LogoStyle->value)->value('value'));
    $this->logoStepDone = fn (): bool => collect(app(OnboardingService::class)->progress(Tenant::query()->findOrFail($this->tenant->id))->steps)
        ->firstWhere('step', SetupStep::Logo)->state->isComplete();
});

function textLogoPayload(array $overrides = []): array
{
    return array_replace([
        'logo_type' => 'text',
        'logo_text' => ['en' => 'Nova Market', 'ar' => 'سوق نوفا'],
        'logo_font_arabic' => 'lalezar',
        'logo_font_latin' => 'playfair',
        'logo_color' => '#C2410C',
        'logo_background' => 'transparent',
        'logo_shape' => 'rounded',
    ], $overrides);
}

it('validates the text logo fields on both endpoints', function (string $endpoint, array $overrides, string $error): void {
    $this->actingAsVendor($this->owner, $this->tenant)
        ->postJson($this->{$endpoint}, textLogoPayload($overrides))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($error);

    expect(($this->style)())->toBeNull();
})->with([
    'appearance: no text' => ['appearanceUrl', ['logo_text' => ['en' => '  ', 'ar' => '']], 'logo_text'],
    'appearance: latin font as arabic' => ['appearanceUrl', ['logo_font_arabic' => 'poppins'], 'logo_font_arabic'],
    'appearance: unknown font' => ['appearanceUrl', ['logo_font_latin' => 'comic_sans'], 'logo_font_latin'],
    'appearance: bad colour' => ['appearanceUrl', ['logo_color' => 'red'], 'logo_color'],
    'appearance: bad background' => ['appearanceUrl', ['logo_background' => 'none'], 'logo_background'],
    'appearance: bad shape' => ['appearanceUrl', ['logo_shape' => 'circle'], 'logo_shape'],
    'appearance: text too long' => ['appearanceUrl', ['logo_text' => ['en' => str_repeat('x', 61)]], 'logo_text.en'],
    'appearance: bad type' => ['appearanceUrl', ['logo_type' => 'video'], 'logo_type'],
    'setup: no text' => ['onboardingUrl', ['logo_text' => []], 'logo_text'],
    'setup: arabic font as latin' => ['onboardingUrl', ['logo_font_latin' => 'cairo'], 'logo_font_latin'],
]);

it('saves a text logo from Appearance and keeps the uploaded image for switching back', function (): void {
    Storage::fake('public');
    $this->actingAsVendor($this->owner, $this->tenant)
        ->post($this->appearanceUrl, ['logo_type' => 'image', 'logo' => [UploadedFile::fake()->image('logo.png', 200, 80)]], ['Accept' => 'application/json'])
        ->assertOk();

    $this->postJson($this->appearanceUrl, textLogoPayload())->assertOk();

    expect(($this->style)())->toMatchArray([
        'type' => 'text',
        'text' => ['en' => 'Nova Market', 'ar' => 'سوق نوفا'],
        'font_arabic' => 'lalezar',
        'font_latin' => 'playfair',
        'color' => '#c2410c',
        'background' => 'transparent',
        'shape' => 'rounded',
    ]);
    $this->tenant->run(fn () => expect(app(StoreSettingsService::class)->logoPath())->not->toBeNull());

    $this->get($this->tenantUrl($this->tenant, 'admin/store/appearance?tab=logo'))->assertOk()
        ->assertSee('data-logo-builder', false)
        ->assertSee('data-logo-current', false)
        ->assertSee('Nova Market');

    // Switching back to the image keeps the text settings for later.
    $this->post($this->appearanceUrl, ['logo_type' => 'image', 'logo_keep' => ['current']], ['Accept' => 'application/json'])->assertOk();
    expect(($this->style)())->toMatchArray(['type' => 'image', 'font_latin' => 'playfair']);
});

it('completes the setup logo step for a text logo or an image, not for neither', function (): void {
    Storage::fake('public');
    expect(($this->logoStepDone)())->toBeFalse();

    $this->actingAsVendor($this->owner, $this->tenant)
        ->postJson($this->onboardingUrl, textLogoPayload())
        ->assertOk()
        ->assertJsonPath('redirect', $this->tenantUrl($this->tenant, 'admin/onboarding?tab=checklist'));

    $this->tenant->run(fn () => expect(app(StoreSettingsService::class)->logoPath())->toBeNull());
    expect(($this->logoStepDone)())->toBeTrue();

    // An empty text logo (type text, no wordmark) does not count.
    $this->tenant->run(fn () => app(StoreSettingsService::class)->saveLogoSettings(new LogoSettingsData(type: LogoType::Text)));
    expect(($this->logoStepDone)())->toBeFalse();

    $this->postJson($this->onboardingUrl, ['logo_type' => 'image', 'logo' => UploadedFile::fake()->image('logo.png', 256, 256)])->assertOk();
    expect(($this->logoStepDone)())->toBeTrue();
});

it('renders the text logo in the storefront slots, stylesheet, fonts and e-mail layout', function (): void {
    $this->tenant->run(fn () => app(StorePageService::class)->ensureSystemPages('Nova'));
    $this->tenant->run(fn () => app(StoreSettingsService::class)->saveLogoSettings(new LogoSettingsData(
        type: LogoType::Text,
        text: ['en' => 'Nova Market', 'ar' => 'سوق نوفا'],
        fontArabic: LogoFont::Tajawal,
        fontLatin: LogoFont::Montserrat,
        color: '#1d4ed8',
        background: '#fff7ed',
    )));

    $html = $this->get($this->tenantUrl($this->tenant, '/pages/about'))->assertOk()->getContent();
    expect($html)->toContain('class="sf-logo-text')
        ->and($html)->toContain('>Nova Market</span>');

    preg_match('#href="([^"]+/appearance/ecommet\.css\?v=[0-9a-f]{12})"#', $html, $match);
    $css = $this->get(html_entity_decode($match[1]))->assertOk()->getContent();
    expect($css)->toContain("html .sf-logo-text {\n    font-family: 'Montserrat', sans-serif;")
        ->and($css)->toContain('color: #1d4ed8;')
        ->and($css)->toContain('background-color: #fff7ed;')
        ->and($css)->toContain("html[dir='rtl'] .sf-logo-text {\n    font-family: 'Tajawal', sans-serif;");

    $this->tenant->run(function (): void {
        app()->setLocale('ar');
        $logo = Blade::render('<x-sf::logo size="sm" />');
        expect($logo)->toContain('سوق نوفا')->toContain('sf-logo-text')->not->toContain('<img')
            ->and(app(StorefrontAppearance::class)->fontEntries())->toContain(LogoFont::Tajawal->cssEntry());

        $mail = app(MailLayoutService::class)->forMail('en');
        expect($mail->logoText)->toBe('Nova Market')
            ->and($mail->logoUrl)->toBeNull()
            ->and($mail->logoTextStyle)->toContain("font-family:'Montserrat', sans-serif;color:#1d4ed8;");
        app()->setLocale('en');
    });
});

it('ships a self-hosted font file for every logo font (old project list: 11 Arabic, 12 Latin)', function (): void {
    expect(LogoFont::arabic())->toHaveCount(11)->and(LogoFont::latin())->toHaveCount(12);

    foreach (LogoFont::cases() as $font) {
        expect(base_path($font->cssEntry()))->toBeFile();
    }
});

it('starts a new store with a text logo of its name, which never overwrites the owner choice', function (): void {
    $this->tenant->run(fn () => app(StoreSettingsService::class)->useDefaultTextLogo('Nova'));

    expect(($this->style)())->toMatchArray(['type' => LogoType::Text->value, 'text' => ['en' => 'Nova']])
        ->and(($this->logoStepDone)())->toBeTrue()
        ->and($this->tenant->run(fn () => app(StoreSettingsService::class)->logoView('Nova', 'ar', 'rtl')->text))->toBe('Nova');

    $this->tenant->run(fn () => app(StoreSettingsService::class)->saveLogoSettings(new LogoSettingsData(type: LogoType::Image)));
    $this->tenant->run(fn () => app(StoreSettingsService::class)->useDefaultTextLogo('Nova'));

    expect(($this->style)()['type'])->toBe(LogoType::Image->value);
});

it('keeps an uploaded logo image when the default text logo is applied', function (): void {
    $this->tenant->run(function (): void {
        StoreSetting::query()->updateOrCreate(['key' => StoreSettingKey::LogoPath->value], ['value' => 'branding/logo.png']);
        app(StoreSettingsService::class)->useDefaultTextLogo('Nova');
    });

    expect(($this->style)())->toBeNull();
});
