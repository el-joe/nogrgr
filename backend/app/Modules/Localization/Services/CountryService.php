<?php

namespace App\Modules\Localization\Services;

use App\Modules\Localization\DTOs\CountryData;
use App\Modules\Localization\Models\Country;
use App\Modules\Localization\Repositories\Contracts\CountryRepositoryContract;
use Illuminate\Database\Eloquent\Collection;

/**
 * Central ISO countries: the admin edits names, phone code, default currency, main language and region,
 * and switches countries on/off (inactive countries disappear from stores and checkout).
 */
class CountryService
{
    public function __construct(private readonly CountryRepositoryContract $countries) {}

    /**
     * Tab counters of the admin list.
     *
     * @return array{active: int, all: int}
     */
    public function counts(): array
    {
        return [
            'active' => $this->countries->query()->where('is_active', true)->count(),
            'all' => $this->countries->query()->count(),
        ];
    }

    /**
     * @return array<int, string>
     */
    public function options(): array
    {
        return $this->countries->options();
    }

    /**
     * Active countries (optionally only the given ids), by ISO code.
     *
     * @param  list<int>|null  $ids
     * @return Collection<int, Country>
     */
    public function active(?array $ids = null): Collection
    {
        return $this->countries->active($ids);
    }

    public function update(Country $country, CountryData $data): Country
    {
        return $this->countries->update($country, [
            'name' => array_filter($data->name, static fn (?string $value): bool => $value !== null && $value !== ''),
            'phone_code' => $data->phoneCode !== null ? ltrim($data->phoneCode, '+') : null,
            'currency_code' => $data->currencyCode !== null ? strtoupper($data->currencyCode) : null,
            'language_code' => $data->languageCode !== null ? strtolower($data->languageCode) : null,
            'continent' => $data->continent,
            'is_active' => $data->isActive,
        ]);
    }

    public function setActive(Country $country, bool $active): Country
    {
        return $this->countries->update($country, ['is_active' => $active]);
    }
}
