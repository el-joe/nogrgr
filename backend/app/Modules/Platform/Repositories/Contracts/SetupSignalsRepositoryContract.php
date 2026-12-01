<?php

namespace App\Modules\Platform\Repositories\Contracts;

use App\Modules\Platform\Models\Tenant;

/**
 * Raw data signals of the setup checklist (decision #159), one query each. Central
 * signals take the store; store signals read the current tenant database and must only
 * be called once the store is provisioned.
 */
interface SetupSignalsRepositoryContract
{
    /**
     * Store DB: the store has at least one enabled storefront language.
     */
    public function hasEnabledLanguage(): bool;

    /**
     * Store DB: codes of the enabled storefront languages, in panel order.
     *
     * @return list<string>
     */
    public function enabledLanguageCodes(): array;

    /**
     * Central DB: a custom domain is attached to the store.
     */
    public function hasCustomDomain(Tenant $tenant): bool;
}
