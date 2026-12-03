<?php

namespace App\Modules\Localization\Services;

use App\Modules\Billing\Services\AddonPurchaseService;
use App\Modules\Localization\DTOs\LanguageData;
use App\Modules\Localization\Enums\TenantLanguageSource;
use App\Modules\Localization\Exceptions\LockedRecordException;
use App\Modules\Localization\Models\Language;
use App\Modules\Localization\Models\TenantLanguage;
use App\Modules\Localization\Repositories\Contracts\LanguageRepositoryContract;
use App\Modules\Localization\Repositories\Contracts\StoreTranslationRunRepositoryContract;
use App\Modules\Localization\Repositories\Contracts\TenantLanguageRepositoryContract;
use App\Modules\Platform\Models\Tenant;
use App\Shared\Money\Money;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Central language list (admin) and the store side of decisions #45 / #184: ar + en are
 * free and always on; a language the admin marked free is switched on by a store at once
 * (enableFreeForTenant()); every other active, priced language can be bought (Billing
 * add-on), and the paid AI translation run (P10) switches it on with activateForTenant().
 */
class LanguageService
{
    public function __construct(
        private readonly LanguageRepositoryContract $languages,
        private readonly TenantLanguageRepositoryContract $tenantLanguages,
        private readonly AddonPurchaseService $purchases,
        private readonly StoreTranslationRunRepositoryContract $runs,
    ) {}

    /**
     * @return Collection<int, Language>
     */
    public function active(): Collection
    {
        return $this->languages->active();
    }

    /**
     * code => label pairs for selects (every language of the catalogue).
     *
     * @return array<string, string>
     */
    public function options(): array
    {
        return $this->languages->options();
    }

    public function activate(string $code): Language
    {
        $language = $this->findOrFail($code);

        // A paid language needs its price before stores see it (decision #184, QA-DEC-010).
        if (! $language->isFree() && $language->price_minor <= 0) {
            throw new DomainException(__('localization::admin.languages.price_before_active', ['name' => $language->name]));
        }

        return $this->languages->update($language, ['is_active' => true]);
    }

    public function deactivate(string $code): Language
    {
        $language = $this->findOrFail($code);

        if ($language->isCore()) {
            throw LockedRecordException::coreLanguage();
        }

        if ($language->is_default) {
            throw new DomainException(__('localization::admin.languages.default_locked'));
        }

        return $this->languages->update($language, ['is_active' => false]);
    }

    public function setDefault(string $code): Language
    {
        $language = $this->findOrFail($code);

        if (! $language->is_active) {
            throw new DomainException(__('localization::admin.languages.default_requires_active'));
        }

        return DB::transaction(function () use ($language): Language {
            $this->languages->query()
                ->where('is_default', true)
                ->whereKeyNot($language->getKey())
                ->update(['is_default' => false]);

            return $this->languages->update($language, ['is_default' => true]);
        });
    }

    public function default(): ?Language
    {
        return $this->languages->query()->where('is_default', true)->first()
            ?? $this->languages->findByCode(Language::FALLBACK);
    }

    /**
     * Tab counters of the admin list.
     *
     * @return array{active: int, all: int}
     */
    public function counts(): array
    {
        return [
            'active' => $this->languages->query()->where('is_active', true)->count(),
            'all' => $this->languages->query()->count(),
        ];
    }

    /**
     * Adds a language. Every ISO language is seeded as an inactive row (All ISO tab), so a code
     * that already exists but is not active is set up in place instead of being refused
     * (QA-DEC-009); an active code is refused by LanguageRequest.
     */
    public function create(LanguageData $data): Language
    {
        $code = strtolower($data->code);
        $existing = $this->languages->findByCode($code);

        if ($existing instanceof Language) {
            if ($existing->is_active) {
                throw new DomainException(__('localization::admin.languages.code_active', ['name' => $existing->name]));
            }

            return $this->languages->update($existing, $this->attributes($data));
        }

        return $this->languages->create($this->attributes($data) + ['code' => $code]);
    }

    /**
     * The code is the language's identity and never changes. ar / en stay active and free.
     */
    public function update(Language $language, LanguageData $data): Language
    {
        if ($language->isCore() && ! $data->isActive) {
            throw LockedRecordException::coreLanguage();
        }

        if ($language->is_default && ! $data->isActive) {
            throw new DomainException(__('localization::admin.languages.default_locked'));
        }

        return $this->languages->update($language, $this->attributes($data));
    }

    public function setActive(Language $language, bool $active): Language
    {
        return $active ? $this->activate($language->code) : $this->deactivate($language->code);
    }

    public function delete(Language $language): void
    {
        if ($language->isCore()) {
            throw LockedRecordException::coreLanguage();
        }

        if ($language->is_default) {
            throw new DomainException(__('localization::admin.languages.default_locked'));
        }

        $this->languages->delete($language);
    }

    /**
     * Languages the store can buy: active, priced, not ar / en, not already on the store,
     * not already paid for (paid purchase or a queued / translating run, RQA-VEN-001:
     * a language is bought once) and offered in at least one of the store's selling
     * countries (all when either list is empty).
     *
     * @return Collection<int, Language>
     */
    public function availableToPurchase(Tenant $tenant): Collection
    {
        /** @var list<string> $owned */
        $owned = [...$tenant->run(fn (): array => $this->tenantLanguages->codes()), ...$this->boughtCodes($tenant)];
        $selling = array_map('intval', array_values(array_filter((array) $tenant->getAttribute('selling_country_ids'), 'is_numeric')));

        return $this->languages->active()
            ->filter(static fn (Language $language): bool => $language->isPurchasable()
                && ! in_array($language->code, $owned, true)
                && ($selling === [] || $language->country_ids === null || $language->country_ids === []
                    || array_intersect($selling, array_map('intval', $language->country_ids)) !== []))
            ->values()
            ->toBase();
    }

    /**
     * Free languages the store can switch on right away (decision #184): active, marked
     * free, not ar / en, not on the store yet and offered in one of its selling countries.
     *
     * @return Collection<int, Language>
     */
    public function availableFree(Tenant $tenant): Collection
    {
        /** @var list<string> $owned */
        $owned = $tenant->run(fn (): array => $this->tenantLanguages->codes());
        $selling = array_map('intval', array_values(array_filter((array) $tenant->getAttribute('selling_country_ids'), 'is_numeric')));

        return $this->languages->active()
            ->filter(static fn (Language $language): bool => $language->isFreeToEnable()
                && ! in_array($language->code, $owned, true)
                && ($selling === [] || $language->country_ids === null || $language->country_ids === []
                    || array_intersect($selling, array_map('intval', $language->country_ids)) !== []))
            ->values()
            ->toBase();
    }

    /**
     * Switch a free language on for the store: one `tenant_languages` row, nothing else.
     * No payment, no translation run and no copied texts — catalogue translations are
     * central and the storefront static texts fall back to the platform's translation of
     * each key (StaticTextResolver). Idempotent.
     */
    public function enableFreeForTenant(Tenant $tenant, Language $language): TenantLanguage
    {
        if (! $language->isFreeToEnable()) {
            throw new DomainException(__('localization::vendor_languages.errors.not_free'));
        }

        return $tenant->run(function () use ($language): TenantLanguage {
            $existing = $this->tenantLanguages->findByCode($language->code);

            if ($existing !== null) {
                return $this->tenantLanguages->update($existing, ['is_enabled' => true]);
            }

            return $this->tenantLanguages->create([
                'language_code' => $language->code,
                'is_enabled' => true,
                'is_default' => false,
                'sort_order' => $this->tenantLanguages->nextSortOrder(),
                'source' => TenantLanguageSource::Free,
                'enabled_at' => now(),
            ]);
        });
    }

    /**
     * Language codes the store has paid for and whose translation has not switched them on
     * yet or already did: paid purchases plus queued / translating runs.
     *
     * @return list<string>
     */
    public function boughtCodes(Tenant $tenant): array
    {
        return array_values(array_unique([
            ...$this->purchases->paidLanguageCodes((int) $tenant->id),
            ...$this->runs->activeLanguageCodes((int) $tenant->id),
        ]));
    }

    public function isBought(Tenant $tenant, string $code): bool
    {
        return in_array(strtolower($code), $this->boughtCodes($tenant), true);
    }

    /**
     * Switch a bought language on for the store once its paid AI translation run has
     * finished (called by the P10 run). Idempotent.
     */
    public function activateForTenant(Tenant $tenant, string $code): TenantLanguage
    {
        $language = $this->findOrFail($code);

        if ($language->isCore()) {
            throw LockedRecordException::coreLanguage();
        }

        return $tenant->run(function () use ($language): TenantLanguage {
            $existing = $this->tenantLanguages->findByCode($language->code);

            if ($existing !== null) {
                return $this->tenantLanguages->update($existing, ['is_enabled' => true, 'source' => TenantLanguageSource::Purchased]);
            }

            return $this->tenantLanguages->create([
                'language_code' => $language->code,
                'is_enabled' => true,
                'is_default' => false,
                'sort_order' => $this->tenantLanguages->nextSortOrder(),
                'source' => TenantLanguageSource::Purchased,
                'enabled_at' => now(),
            ]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(LanguageData $data): array
    {
        $countries = $data->countryIds === null || $data->countryIds === []
            ? null
            : array_values(array_unique(array_map('intval', $data->countryIds)));

        $core = in_array(strtolower($data->code), Language::CORE, true);

        return [
            'name' => array_filter($data->name, static fn (?string $value): bool => $value !== null && $value !== ''),
            'native_name' => $data->nativeName,
            'direction' => $data->direction,
            'flag' => $data->flag !== null && $data->flag !== '' ? strtoupper($data->flag) : null,
            'is_active' => $data->isActive,
            'price_minor' => $core || $data->isFree ? 0 : Money::of($data->price ?? 0)->minor,
            'is_free' => $core || $data->isFree,
            'country_ids' => $countries,
            'sort_order' => $data->sortOrder,
        ];
    }

    private function findOrFail(string $code): Language
    {
        return $this->languages->findByCode($code)
            ?? throw (new ModelNotFoundException)->setModel(Language::class, [$code]);
    }
}
