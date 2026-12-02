<?php

namespace App\Modules\Ai\Repositories\Eloquent;

use App\Modules\Ai\Models\TrustedRetailer;
use App\Modules\Ai\Repositories\Contracts\TrustedRetailerRepositoryContract;
use App\Shared\Repositories\BaseRepository;

/**
 * @extends BaseRepository<TrustedRetailer>
 */
class TrustedRetailerRepository extends BaseRepository implements TrustedRetailerRepositoryContract
{
    protected function model(): string
    {
        return TrustedRetailer::class;
    }

    public function domainsFor(int $countryId): array
    {
        return array_values($this->query()->where('country_id', $countryId)->where('is_active', true)->orderBy('id')->pluck('domain')->all());
    }

    public function existsFor(int $countryId, string $domain, ?int $exceptId = null): bool
    {
        return $this->query()->where('country_id', $countryId)->where('domain', $domain)
            ->when($exceptId !== null, static fn ($query) => $query->whereKeyNot($exceptId))->exists();
    }
}
