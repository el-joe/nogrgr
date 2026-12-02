<?php

namespace App\Modules\Localization\Services;

use App\Modules\Localization\DTOs\CurrencyData;
use App\Modules\Localization\Exceptions\LockedRecordException;
use App\Modules\Localization\Models\Currency;
use App\Modules\Localization\Repositories\Contracts\CountryRepositoryContract;
use App\Modules\Localization\Repositories\Contracts\CurrencyRepositoryContract;
use App\Shared\Money\Money;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Central currencies. USD is the base (rate 1): it is always active, its code and rate
 * never change and it cannot be deleted. One currency is the default display currency
 * (USD until changed): what shoppers see when neither their pick nor their country's
 * currency applies; it must stay active and cannot be deleted. Charging is always USD. Rates (units per 1 USD) come from
 * open.er-api.com through the daily SyncExchangeRates job or the admin "Sync now" button.
 */
class CurrencyService
{
    public const RATES_URL = 'https://open.er-api.com/v6/latest/USD';

    /**
     * Daily schedule time (app timezone) of the SyncExchangeRates job.
     */
    public const SYNC_AT = '06:00';

    public function __construct(
        private readonly CurrencyRepositoryContract $currencies,
        private readonly CountryRepositoryContract $countries,
    ) {}

    public function create(CurrencyData $data): Currency
    {
        $currency = $this->currencies->create($this->attributes($data) + [
            'code' => strtoupper($data->code),
            'is_base' => false,
            'rate' => $this->rate($data->rate),
        ]);

        return $this->applyDefault($currency, $data);
    }

    public function update(Currency $currency, CurrencyData $data): Currency
    {
        if ($currency->isBase()) {
            if (! $data->isActive) {
                throw LockedRecordException::baseCurrency();
            }

            return $this->applyDefault($this->currencies->update($currency, $this->attributes($data)), $data);
        }

        if ($currency->is_default && ! $data->isActive && ! $data->isDefault) {
            throw LockedRecordException::defaultCurrency();
        }

        $attributes = $this->attributes($data);

        if ($data->rate !== null && $data->rate !== '') {
            $attributes['rate'] = $this->rate($data->rate);
        }

        return $this->applyDefault($this->currencies->update($currency, $attributes), $data);
    }

    /**
     * Make this the default display currency (it must be active).
     */
    public function makeDefault(Currency $currency): Currency
    {
        if (! $currency->is_active && ! $currency->isBase()) {
            throw LockedRecordException::defaultCurrencyInactive();
        }

        $this->currencies->markDefault($currency);

        return $currency;
    }

    public function setActive(Currency $currency, bool $active): Currency
    {
        if ($currency->isBase() && ! $active) {
            throw LockedRecordException::baseCurrency();
        }

        if ($currency->is_default && ! $active) {
            throw LockedRecordException::defaultCurrency();
        }

        $currency = $this->currencies->update($currency, ['is_active' => $active]);
        $this->currencies->forgetDefaultDisplay();

        return $currency;
    }

    public function delete(Currency $currency): void
    {
        if ($currency->isBase()) {
            throw LockedRecordException::baseCurrency();
        }

        if ($currency->is_default) {
            throw LockedRecordException::defaultCurrency();
        }

        $used = $this->countries->countUsingCurrency($currency->code);

        if ($used > 0) {
            throw new DomainException(trans_choice('localization::admin.currencies.in_use', $used, ['count' => $used]));
        }

        $this->currencies->delete($currency);
    }

    /**
     * Pull the latest USD rates and store them; returns how many currencies changed.
     *
     * @throws RuntimeException when the provider answers with an error or an unexpected payload
     */
    public function syncRates(): int
    {
        $response = Http::acceptJson()->timeout(15)->retry(2, 500, throw: false)->get(self::RATES_URL);

        if ($response->failed()) {
            throw new RuntimeException('Exchange rate provider answered HTTP '.$response->status().'.');
        }

        $rates = $response->json('rates');

        if ($response->json('result') !== 'success' || ! is_array($rates)) {
            throw new RuntimeException('Exchange rate provider returned an unexpected payload.');
        }

        $valid = array_filter($rates, static fn (mixed $rate, mixed $code): bool => is_string($code) && is_numeric($rate) && (float) $rate > 0, ARRAY_FILTER_USE_BOTH);

        return $this->currencies->updateRates($valid, now());
    }

    /**
     * code => label pairs for selects.
     *
     * @return array<string, string>
     */
    public function options(): array
    {
        return $this->currencies->options();
    }

    /**
     * Tab counters of the admin list.
     *
     * @return array{active: int, all: int}
     */
    public function counts(): array
    {
        return [
            'active' => $this->currencies->query()->where('is_active', true)->count(),
            'all' => $this->currencies->query()->count(),
        ];
    }

    /**
     * Active non-base currencies whose rate was never synced (QA-FINAL-009): shoppers do
     * not see them until the sync runs; the admin list warns about them.
     *
     * @return list<string> currency codes
     */
    public function unsyncedActiveCodes(): array
    {
        return $this->currencies->query()
            ->where('is_active', true)
            ->where('is_base', false)
            ->where('code', '!=', Money::BASE_CURRENCY)
            ->whereNull('rate_synced_at')
            ->orderBy('code')
            ->pluck('code')
            ->map(static fn ($code): string => (string) $code)
            ->all();
    }

    public function lastSyncedAt(): ?Carbon
    {
        return $this->currencies->lastSyncedAt();
    }

    public function nextSyncAt(): Carbon
    {
        $next = now()->setTimeFromTimeString(self::SYNC_AT);

        return $next->isPast() ? $next->addDay() : $next;
    }

    /**
     * The form's "Default display currency" switch only ever moves the flag here; it is
     * taken away by choosing another currency. Always drops the cached default.
     */
    private function applyDefault(Currency $currency, CurrencyData $data): Currency
    {
        if ($data->isDefault && ! $currency->is_default) {
            return $this->makeDefault($currency);
        }

        $this->currencies->forgetDefaultDisplay();

        return $currency;
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(CurrencyData $data): array
    {
        return [
            'name' => array_filter($data->name, static fn (?string $value): bool => $value !== null && $value !== ''),
            'symbol' => $data->symbol,
            'decimals' => $data->decimals,
            'is_active' => $data->isActive,
            'sort_order' => $data->sortOrder,
        ];
    }

    private function rate(?string $rate): string
    {
        return number_format((float) ($rate ?: 1), 6, '.', '');
    }
}
