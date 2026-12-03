<?php

namespace App\Modules\Localization\Services;

use App\Modules\Localization\DTOs\CountryData;
use App\Modules\Localization\Exceptions\TranslationRuleException;
use App\Modules\Localization\Models\Country;
use App\Modules\Localization\Repositories\Contracts\CountryRepositoryContract;
use Illuminate\Database\Eloquent\Collection;

/**
 * Central ISO countries: the admin edits names, phone code, default currency, main language and region,
 * and switches countries on/off (inactive countries disappear from stores and checkout). It also picks the
 * store setup quick picks (decision #203): only active countries, so switching a country off drops it from them.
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
        if ($data->isQuickPick && ! $data->isActive) {
            throw TranslationRuleException::quickPickInactive();
        }

        return $this->countries->update($country, [
            'name' => array_filter($data->name, static fn (?string $value): bool => $value !== null && $value !== ''),
            'phone_code' => $data->phoneCode !== null ? ltrim($data->phoneCode, '+') : null,
            'currency_code' => $data->currencyCode !== null ? strtoupper($data->currencyCode) : null,
            'language_code' => $data->languageCode !== null ? strtolower($data->languageCode) : null,
            'continent' => $data->continent,
            'is_active' => $data->isActive,
            'is_quick_pick' => $data->isQuickPick,
            'quick_pick_order' => $data->isQuickPick ? $data->quickPickOrder : null,
        ]);
    }

    public function setActive(Country $country, bool $active): Country
    {
        return $this->countries->update($country, $active ? ['is_active' => true] : ['is_active' => false, 'is_quick_pick' => false, 'quick_pick_order' => null]);
    }

    /**
     * List switch: on gives the country the next position (last + 1) unless it already has one;
     * off clears the position. Only an enabled country can be a quick pick.
     */
    public function setQuickPick(Country $country, bool $quickPick): Country
    {
        if (! $quickPick) {
            return $this->countries->update($country, ['is_quick_pick' => false, 'quick_pick_order' => null]);
        }

        if (! $country->is_active) {
            throw TranslationRuleException::quickPickInactive();
        }

        return $this->countries->update($country, [
            'is_quick_pick' => true,
            'quick_pick_order' => $country->quick_pick_order ?? $this->countries->maxQuickPickOrder() + 1,
        ]);
    }
}
