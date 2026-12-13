<?php

namespace App\Modules\Localization\Services;

use App\Modules\Localization\DTOs\CountryData;
use App\Modules\Localization\Exceptions\TranslationRuleException;
use App\Modules\Localization\Models\Country;
use App\Modules\Localization\Repositories\Contracts\CountryRepositoryContract;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Central ISO countries: the admin edits names, phone code, default currency, main language and region,
 * and switches countries on/off (inactive countries disappear from stores and checkout). It also picks the
 * store setup quick picks (decision #203): only active countries, so switching a country off drops it from them;
 * positions stay unique and contiguous 1..N, all changes go through placeQuickPick().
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
     * Enabled countries only (id => "flag name"): every vendor / store / public country picker.
     * Admin lists keep options() so a switched-off country stays editable there.
     *
     * @return array<int, string>
     */
    public function activeOptions(): array
    {
        return $this->countries->options(activeOnly: true);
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

        return $this->transaction($country, function () use ($country, $data): Country {
            $this->countries->update($country, [
                'name' => array_filter($data->name, static fn (?string $value): bool => $value !== null && $value !== ''),
                'phone_code' => $data->phoneCode !== null ? ltrim($data->phoneCode, '+') : null,
                'currency_code' => $data->currencyCode !== null ? strtoupper($data->currencyCode) : null,
                'language_code' => $data->languageCode !== null ? strtolower($data->languageCode) : null,
                'continent' => $data->continent,
                'is_active' => $data->isActive,
            ]);

            return $this->placeQuickPick($country, $data->isQuickPick ? ($data->quickPickOrder ?? PHP_INT_MAX) : null);
        });
    }

    public function setActive(Country $country, bool $active): Country
    {
        return $this->transaction($country, function () use ($country, $active): Country {
            $this->countries->update($country, ['is_active' => $active]);

            return $active ? $country : $this->placeQuickPick($country, null);
        });
    }

    /**
     * List switch: on puts the country last (highest + 1) unless it already is a quick pick;
     * off removes it and closes the gap. Only an enabled country can be a quick pick.
     */
    public function setQuickPick(Country $country, bool $quickPick): Country
    {
        if ($quickPick && ! $country->is_active) {
            throw TranslationRuleException::quickPickInactive();
        }

        if ($quickPick && $country->is_quick_pick && $country->quick_pick_order !== null) {
            return $country;
        }

        return $this->placeQuickPick($country, $quickPick ? PHP_INT_MAX : null);
    }

    /**
     * Highest position the edit form offers for this country: N + 1 for a new quick pick, N when it already is one.
     */
    public function quickPickSlots(Country $country): int
    {
        $others = $this->countries->query()->where('is_quick_pick', true)->whereKeyNot($country->getKey())->count();

        return $others + 1;
    }

    /**
     * The one place quick-pick positions change (amendment to decision #203): positions stay unique and
     * contiguous (1..N). A position puts the country there and shifts the country at it and the ones after
     * down by one (moving up/down shifts the ones in between); a number past the end puts it last; null
     * removes it and closes the gap. One transaction on the central connection with the rows locked.
     */
    public function placeQuickPick(Country $country, ?int $position): Country
    {
        return $this->transaction($country, function () use ($country, $position): Country {
            $id = (int) $country->getKey();
            $this->countries->lockCountry($id);
            $current = $this->countries->lockQuickPicks();
            $ids = array_values(array_filter(array_keys($current), static fn (int $other): bool => $other !== $id));

            if ($position !== null) {
                $position = max(1, min($position, count($ids) + 1));
                array_splice($ids, $position - 1, 0, [$id]);
            } else {
                $this->countries->query()->whereKey($id)->update(['is_quick_pick' => false, 'quick_pick_order' => null]);
            }

            $this->countries->writeQuickPickOrder($ids, $current);

            return $country->refresh();
        });
    }

    /**
     * @template TResult
     *
     * @param  callable(): TResult  $callback
     * @return TResult
     */
    private function transaction(Country $country, callable $callback): mixed
    {
        return DB::connection($country->getConnectionName())->transaction($callback);
    }
}
