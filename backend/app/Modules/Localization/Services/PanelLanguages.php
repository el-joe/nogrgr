<?php

namespace App\Modules\Localization\Services;

use App\Modules\Localization\Models\Language;
use App\Modules\Localization\Repositories\Contracts\LanguageRepositoryContract;
use App\Modules\Localization\Repositories\Contracts\TranslationOverrideRepositoryContract;
use App\Modules\Localization\Services\StaticTexts\StaticTextCatalog;
use App\Modules\Localization\Support\PanelTextCache;
use App\Shared\Support\Locale;
use Throwable;

/**
 * Interface languages of the admin / vendor / affiliate / owner panels (decision #195).
 * The base languages of `config('app.supported_locales')` (en, ar) are always offered; every
 * other active central language follows them, `ready` only when its panel / module texts
 * were generated (at least one `translation_overrides` row outside the storefront base set),
 * otherwise listed greyed with "texts not generated yet". Inactive languages are not listed.
 * Direction comes from the language's own `direction` column. Built from the versioned
 * PanelTextCache (no per-request query once warm) and memoised per request (scoped).
 */
class PanelLanguages
{
    /**
     * @var array<string, array{name: string, native: string, dir: string, ready: bool}>|null
     */
    private ?array $languages = null;

    public function __construct(
        private readonly LanguageRepositoryContract $repository,
        private readonly TranslationOverrideRepositoryContract $overrides,
    ) {}

    /**
     * code => [name, native, dir, ready]; base languages first.
     *
     * @return array<string, array{name: string, native: string, dir: string, ready: bool}>
     */
    public function all(): array
    {
        return $this->languages ??= $this->resolve();
    }

    public function isSelectable(?string $code): bool
    {
        return is_string($code) && ($this->all()[$code]['ready'] ?? false);
    }

    public function forget(): void
    {
        $this->languages = null;
    }

    /**
     * @return array<string, array{name: string, native: string, dir: string, ready: bool}>
     */
    private function resolve(): array
    {
        $languages = [];

        foreach (Locale::enabled() as $code => $language) {
            $languages[$code] = $language + ['ready' => true];
        }

        try {
            $generated = PanelTextCache::remember('panel-languages', function (): array {
                $counts = $this->overrides->keyCountsByLocale(StaticTextCatalog::FILE);
                $rows = [];

                foreach ($this->repository->active() as $language) {
                    $rows[$language->code] = [
                        'name' => (string) $language->getTranslation('name', Language::FALLBACK, true),
                        'native' => $language->native_name !== '' ? $language->native_name : strtoupper($language->code),
                        'dir' => $language->direction->value,
                        'ready' => ($counts[$language->code] ?? 0) > 0,
                    ];
                }

                return $rows;
            });
        } catch (Throwable) {
            // Central tables not migrated yet (fresh install): base languages only.
            return $languages;
        }

        foreach ($generated as $code => $language) {
            if (! array_key_exists($code, $languages)) {
                $languages[$code] = $language;
            }
        }

        return $languages;
    }
}
