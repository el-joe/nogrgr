<?php

namespace App\Modules\Ai\Services\PriceFinder;

use App\Modules\Ai\DTOs\TrustedRetailerData;
use App\Modules\Ai\Models\TrustedRetailer;
use App\Modules\Ai\Repositories\Contracts\TrustedRetailerRepositoryContract;
use App\Modules\Platform\Services\Auditor;
use App\Shared\Services\BaseService;
use DomainException;

/**
 * Admin › Integrations › AI › Trusted retailers: the per-country retailer list the price
 * finder's web search is limited to (decision #185).
 */
class TrustedRetailerService extends BaseService
{
    public function __construct(
        private readonly TrustedRetailerRepositoryContract $retailers,
        private readonly Auditor $auditor,
    ) {}

    public function create(TrustedRetailerData $data): TrustedRetailer
    {
        $this->guardUnique($data, null);

        /** @var TrustedRetailer $retailer */
        $retailer = $this->retailers->create(['country_id' => $data->countryId, 'name' => $data->name, 'domain' => $data->domain, 'is_active' => $data->isActive]);
        $this->auditor->record('ai.retailer_created', $retailer, ['domain' => $data->domain, 'country_id' => $data->countryId]);

        return $retailer;
    }

    public function update(TrustedRetailer $retailer, TrustedRetailerData $data): TrustedRetailer
    {
        $this->guardUnique($data, $retailer->id);

        /** @var TrustedRetailer $retailer */
        $retailer = $this->retailers->update($retailer, ['country_id' => $data->countryId, 'name' => $data->name, 'domain' => $data->domain, 'is_active' => $data->isActive]);
        $this->auditor->record('ai.retailer_updated', $retailer, ['domain' => $data->domain, 'country_id' => $data->countryId]);

        return $retailer;
    }

    public function delete(TrustedRetailer $retailer): void
    {
        $this->auditor->record('ai.retailer_deleted', $retailer, ['domain' => $retailer->domain, 'country_id' => $retailer->country_id]);
        $this->retailers->delete($retailer);
    }

    /**
     * Host of whatever the admin typed ("https://www.Noon.com/saudi-en/" → "noon.com").
     */
    public static function normalizeDomain(string $value): string
    {
        $value = strtolower(trim($value));
        $host = parse_url(str_contains($value, '://') ? $value : 'https://'.$value, PHP_URL_HOST);

        return (string) preg_replace('/^www\./', '', is_string($host) ? $host : $value);
    }

    private function guardUnique(TrustedRetailerData $data, ?int $exceptId): void
    {
        if ($this->retailers->existsFor($data->countryId, $data->domain, $exceptId)) {
            throw new DomainException((string) __('ai::retailers.errors.duplicate'));
        }
    }
}
