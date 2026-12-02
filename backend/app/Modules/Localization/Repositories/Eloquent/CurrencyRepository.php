<?php

namespace App\Modules\Localization\Repositories\Eloquent;

use App\Modules\Localization\Models\Currency;
use App\Modules\Localization\Repositories\Contracts\CurrencyRepositoryContract;
use App\Shared\Money\Money;
use App\Shared\Repositories\BaseRepository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Stancl\Tenancy\Facades\GlobalCache;

/**
 * @extends BaseRepository<Currency>
 */
class CurrencyRepository extends BaseRepository implements CurrencyRepositoryContract
{
    /**
     * Raw attributes of the default display currency ([] = none), dropped on every write.
     * Kept in the tenancy-independent cache: one entry serves the platform and every store.
     */
    private const DEFAULT_CACHE_KEY = 'localization:currencies:default-display';

    protected function model(): string
    {
        return Currency::class;
    }

    public function findByCode(string $code): ?Currency
    {
        return $this->query()->where('code', strtoupper($code))->first();
    }

    public function active(): Collection
    {
        return $this->query()->active()->orderBy('sort_order')->orderBy('code')->get();
    }

    public function options(): array
    {
        $options = [];

        foreach ($this->query()->orderBy('code')->get() as $currency) {
            $options[$currency->code] = $currency->code.' — '.$currency->name;
        }

        return $options;
    }

    public function updateRates(array $rates, Carbon $syncedAt): int
    {
        $updated = 0;

        foreach ($this->query()->where('code', '!=', Money::BASE_CURRENCY)->whereIn('code', array_keys($rates))->get(['id', 'code']) as $currency) {
            $updated += $this->query()->whereKey($currency->id)->update([
                'rate' => number_format((float) $rates[$currency->code], 6, '.', ''),
                'rate_synced_at' => $syncedAt,
                'updated_at' => $syncedAt,
            ]);
        }

        $this->query()->where('code', Money::BASE_CURRENCY)->update(['rate' => '1.000000', 'rate_synced_at' => $syncedAt]);
        $this->forgetDefaultDisplay();

        return $updated;
    }

    public function upsertMany(array $rows): int
    {
        $count = $this->query()->upsert($rows, ['code'], ['name', 'symbol', 'decimals', 'updated_at']);
        $this->forgetDefaultDisplay();

        return $count;
    }

    public function lastSyncedAt(): ?Carbon
    {
        $value = $this->query()->max('rate_synced_at');

        return $value !== null ? Carbon::parse((string) $value) : null;
    }

    public function defaultDisplay(): ?Currency
    {
        /** @var array<string, mixed> $attributes */
        $attributes = GlobalCache::rememberForever(self::DEFAULT_CACHE_KEY, fn (): array => $this->query()->where('is_default', true)->orderBy('id')->first()?->getAttributes() ?? []);

        return $attributes === [] ? null : (new Currency)->newFromBuilder($attributes);
    }

    public function markDefault(Currency $currency): void
    {
        DB::connection($currency->getConnectionName())->transaction(function () use ($currency): void {
            $this->query()->where('is_default', true)->whereKeyNot($currency->getKey())->update(['is_default' => false]);
            $currency->forceFill(['is_default' => true])->save();
        });

        $this->forgetDefaultDisplay();
    }

    public function forgetDefaultDisplay(): void
    {
        GlobalCache::forget(self::DEFAULT_CACHE_KEY);
    }
}
