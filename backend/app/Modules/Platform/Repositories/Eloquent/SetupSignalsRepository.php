<?php

namespace App\Modules\Platform\Repositories\Eloquent;

use App\Modules\Localization\Models\TenantLanguage;
use App\Modules\Platform\Enums\DomainType;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Platform\Repositories\Contracts\SetupSignalsRepositoryContract;
use App\Shared\Repositories\BaseRepository;

/**
 * Setup checklist signals: tenant `tenant_languages` (the repository model), central `domains`.
 *
 * @extends BaseRepository<TenantLanguage>
 */
class SetupSignalsRepository extends BaseRepository implements SetupSignalsRepositoryContract
{
    protected function model(): string
    {
        return TenantLanguage::class;
    }

    public function hasEnabledLanguage(): bool
    {
        return $this->query()->where('is_enabled', true)->exists();
    }

    public function enabledLanguageCodes(): array
    {
        /** @var list<string> $codes */
        $codes = $this->query()
            ->where('is_enabled', true)
            ->orderBy('sort_order')
            ->pluck('language_code')
            ->map(static fn (mixed $code): string => (string) $code)
            ->values()
            ->all();

        return $codes;
    }

    public function hasCustomDomain(Tenant $tenant): bool
    {
        return $tenant->domains()->where('type', DomainType::Custom->value)->exists();
    }
}
