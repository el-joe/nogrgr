<?php

namespace App\Modules\Ai\Repositories\Contracts;

use App\Modules\Ai\Models\TrustedRetailer;
use App\Shared\Repositories\Contracts\RepositoryContract;

/**
 * @extends RepositoryContract<TrustedRetailer>
 */
interface TrustedRetailerRepositoryContract extends RepositoryContract
{
    /**
     * Active retailer domains of a country.
     *
     * @return list<string>
     */
    public function domainsFor(int $countryId): array;

    public function existsFor(int $countryId, string $domain, ?int $exceptId = null): bool;
}
