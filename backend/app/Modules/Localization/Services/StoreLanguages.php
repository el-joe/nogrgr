<?php

namespace App\Modules\Localization\Services;

use App\Modules\Localization\Models\Country;
use App\Modules\Localization\Models\Language;
use App\Modules\Localization\Models\TenantLanguage;
use App\Modules\Localization\Repositories\Contracts\LanguageRepositoryContract;
use App\Modules\Localization\Repositories\Contracts\TenantLanguageRepositoryContract;
use App\Shared\Support\Locale;
use Illuminate\Contracts\Cache\Repository as Cache;
use Throwable;

/**
 * Languages of the storefront a shopper can read the store in (decision #179): the store's
 * switched-on languages (Vendor › Settings › Languages) in the switcher order, with the
 * store default. Outside a store, or for a store without language rows, the platform
 * interface languages.
 *
 * Read on every storefront request, so the list is cached per store (dropped whenever a
 * store language row changes) and memoised for the request: no query on a warm cache.
 */
class StoreLanguages
{
    public const CACHE_PREFIX = 'store-languages';

    /** Central language names / directions can change too: the cached list is refreshed hourly. */
    public const CACHE_SECONDS = 3600;

    /**
     * @var array<string, array<string, array{name: string, native: string, dir: string, is_default: bool}>>
     */
    private array $loaded = [];

    public function __construct(
        private readonly TenantLanguageRepositoryContract $tenantLanguages,
        private readonly LanguageRepositoryContract $languages,
    ) {}

    /**
     * code => [name, native, dir, is_default], in the switcher order.
     *
     * @return array<string, array{name: string, native: string, dir: string, is_default: bool}>
     */
    public function all(): array
    {
        $tenant = $this->tenantKey();

        if ($tenant === null) {
            return $this->platform();
        }

        if (isset($this->loaded[$tenant])) {
            return $this->loaded[$tenant];
        }

        try {
            /** @var array<string, array{name: string, native: string, dir: string, is_default: bool}> $languages */
            $languages = $this->cache()->remember($this->cacheKey($tenant), self::CACHE_SECONDS, fn (): array => $this->load());
        } catch (Throwable) {
            // Store database without the languages table yet: platform languages.
            $languages = [];
        }

        return $this->loaded[$tenant] = $languages !== [] ? $languages : $this->platform();
    }

    /**
     * @return list<string>
     */
    public function codes(): array
    {
        return array_map(strval(...), array_keys($this->all()));
    }

    public function supports(mixed $code): bool
    {
        return is_string($code) && $code !== '' && array_key_exists($code, $this->all());
    }

    public function default(): string
    {
        $languages = $this->all();

        foreach ($languages as $code => $language) {
            if ($language['is_default']) {
                return (string) $code;
            }
        }

        return (string) (array_key_first($languages) ?? config('app.locale'));
    }

    /**
     * Language a first visit opens in: the country's main language when the store has it
     * on, else the store default.
     */
    public function forCountry(?Country $country): string
    {
        $code = $country?->language_code;

        return is_string($code) && $this->supports(strtolower($code)) ? strtolower($code) : $this->default();
    }

    public function direction(string $code): string
    {
        return $this->all()[$code]['dir'] ?? Locale::direction($code);
    }

    /**
     * Drop the cached list of the current store.
     */
    public function forget(): void
    {
        $tenant = $this->tenantKey();
        $this->loaded = [];

        if ($tenant !== null) {
            $this->cache()->forget($this->cacheKey($tenant));
        }
    }

    public function cacheKey(string $tenant): string
    {
        return self::CACHE_PREFIX.':'.$tenant;
    }

    /**
     * @return array<string, array{name: string, native: string, dir: string, is_default: bool}>
     */
    private function load(): array
    {
        $rows = $this->tenantLanguages->ordered()->filter(static fn (TenantLanguage $row): bool => $row->is_enabled)->values();

        if ($rows->isEmpty()) {
            return [];
        }

        $central = $this->languages->byCodes($rows->pluck('language_code')->all())->keyBy('code');
        $platform = Locale::enabled();
        $languages = [];

        foreach ($rows as $row) {
            $code = $row->language_code;
            /** @var Language|null $language */
            $language = $central->get($code);
            $languages[$code] = [
                'name' => (string) ($language?->getTranslation('name', 'en') ?: ($platform[$code]['name'] ?? strtoupper($code))),
                'native' => (string) ($language->native_name ?? $platform[$code]['native'] ?? strtoupper($code)),
                'dir' => $language !== null ? $language->direction->value : ($platform[$code]['dir'] ?? Locale::direction($code)),
                'is_default' => $row->is_default,
            ];
        }

        return $languages;
    }

    /**
     * @return array<string, array{name: string, native: string, dir: string, is_default: bool}>
     */
    private function platform(): array
    {
        $languages = [];

        foreach (Locale::enabled() as $code => $language) {
            $languages[(string) $code] = [...$language, 'is_default' => $code === config('app.locale')];
        }

        return $languages;
    }

    /**
     * Resolved per call: in a store request the tenancy cache bootstrapper tags it per tenant.
     */
    private function cache(): Cache
    {
        return app('cache')->store();
    }

    private function tenantKey(): ?string
    {
        return tenancy()->initialized && tenant() !== null ? (string) tenant()->getTenantKey() : null;
    }
}
