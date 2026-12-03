<?php

namespace App\Shared\Support;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class Locale
{
    /**
     * Right-to-left languages when no language row says otherwise.
     *
     * @var list<string>
     */
    public const RTL = ['ar', 'fa', 'he', 'ur', 'ps', 'sd', 'ckb', 'yi', 'dv', 'ug'];

    /**
     * Common left-to-right languages answered without a lookup.
     *
     * @var list<string>
     */
    public const LTR = ['en', 'fr', 'de', 'es', 'it', 'pt', 'tr', 'ru', 'zh', 'ja', 'hi', 'id'];

    /**
     * Route name prefixes of the panels (admin, vendor, affiliate, store owner).
     *
     * @var list<string>
     */
    public const PANEL_ROUTES = ['admin.', 'vendor.', 'vendor-central.', 'affiliate.', 'owner.', 'panel-fallback.'];

    /**
     * Supplies the panel interface languages (the Localization module registers it).
     *
     * @var (Closure(): array<string, array{name: string, native: string, dir: string, ready: bool}>)|null
     */
    private static ?Closure $panelLanguages = null;

    public static function isRtl(?string $locale = null): bool
    {
        $language = strtolower(explode('_', str_replace('-', '_', $locale ?? app()->getLocale()))[0]);

        if (in_array($language, self::RTL, true)) {
            return true;
        }

        return ! in_array($language, self::LTR, true) && (self::panel()[$language]['dir'] ?? 'ltr') === 'rtl';
    }

    /**
     * @param  (Closure(): array<string, array{name: string, native: string, dir: string, ready: bool}>)|null  $resolver
     */
    public static function usePanelLanguages(?Closure $resolver): void
    {
        self::$panelLanguages = $resolver;
    }

    /**
     * Panel interface languages (decision #195): the base languages of enabled() plus every
     * active generated language; `ready` = false means "texts not generated yet" (shown
     * greyed, not selectable).
     *
     * @return array<string, array{name: string, native: string, dir: string, ready: bool}>
     */
    public static function panel(): array
    {
        if (self::$panelLanguages !== null) {
            return (self::$panelLanguages)();
        }

        return array_map(static fn (array $language): array => $language + ['ready' => true], self::enabled());
    }

    /**
     * Languages a switch on the current page may offer: panel() on panel routes, the base
     * languages elsewhere (shared auth frames also serve the central site).
     *
     * @return array<string, array{name: string, native: string, dir: string, ready: bool}>
     */
    public static function switchable(): array
    {
        return self::isPanelRequest()
            ? self::panel()
            : array_map(static fn (array $language): array => $language + ['ready' => true], self::enabled());
    }

    /**
     * Selectable panel languages: code => native name.
     *
     * @return array<string, string>
     */
    public static function panelChoices(): array
    {
        $choices = [];

        foreach (self::panel() as $code => $language) {
            if ($language['ready']) {
                $choices[$code] = $language['native'];
            }
        }

        return $choices;
    }

    /**
     * The selectable panel language after the current one (cycling), for one-tap switches.
     */
    public static function nextPanelLanguage(): string
    {
        $codes = array_keys(self::panelChoices());
        $index = array_search(app()->getLocale(), $codes, true);

        return $codes === [] ? app()->getLocale() : $codes[$index === false ? 0 : ($index + 1) % count($codes)];
    }

    public static function isPanelLanguage(?string $locale): bool
    {
        return is_string($locale) && (self::panel()[$locale]['ready'] ?? false);
    }

    /**
     * The request is answered by a panel route (admin, vendor, affiliate, owner).
     */
    public static function isPanelRequest(?Request $request = null): bool
    {
        $name = ($request ?? request())->route()?->getName();

        return is_string($name) && Str::startsWith($name, self::PANEL_ROUTES);
    }

    public static function direction(?string $locale = null): string
    {
        return self::isRtl($locale) ? 'rtl' : 'ltr';
    }

    /**
     * Enabled interface languages: code => [name, native, dir].
     *
     * @return array<string, array{name: string, native: string, dir: string}>
     */
    public static function enabled(): array
    {
        /** @var array<string, array{name: string, native: string, dir: string}> $locales */
        $locales = (array) config('app.supported_locales', []);

        return $locales !== [] ? $locales : ['en' => ['name' => 'English', 'native' => 'English', 'dir' => 'ltr']];
    }

    public static function isSupported(?string $locale): bool
    {
        return is_string($locale) && array_key_exists($locale, self::enabled());
    }

    /**
     * ICU locale for numbers: Latin digits in every language (Figma RTL frame 56:17016
     * keeps 1,248 / 30 / 2026 in Latin digits), with the locale's separators and words.
     */
    public static function numberLocale(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return str_contains($locale, '@') ? $locale : $locale.'@numbers=latn';
    }

    public static function htmlLang(): string
    {
        return str_replace('_', '-', app()->getLocale());
    }

    /**
     * Geo result of the request (the CDN country header), null when there is none.
     */
    public static function geoCountry(): ?string
    {
        $country = request()->header('CF-IPCountry') ?? request()->header('X-Country-Code');

        return is_string($country) && preg_match('/^[A-Za-z]{2}$/', $country) === 1 && strtoupper($country) !== 'XX' ? strtolower($country) : null;
    }

    /**
     * Visitor country (ISO-3166 alpha-2) for intl-tel-input pre-selection.
     * Trusts the CDN header when present, falls back to config('app.default_country').
     */
    public static function visitorCountry(): string
    {
        return self::detectedCountry() ?? strtolower((string) config('app.default_country', 'sa'));
    }

    /**
     * What the request itself says about the visitor country: the geo header, else the
     * region of Accept-Language ("en-EG" → EG, old storefront fallback); null when neither.
     */
    public static function detectedCountry(): ?string
    {
        if (($country = self::geoCountry()) !== null) {
            return $country;
        }

        if (preg_match('/[a-z]{2,3}-([A-Z]{2})/', (string) request()->header('Accept-Language'), $match) === 1) {
            return strtolower($match[1]);
        }

        return null;
    }
}
