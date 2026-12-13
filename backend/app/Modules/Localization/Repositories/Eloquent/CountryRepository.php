<?php

namespace App\Modules\Localization\Repositories\Eloquent;

use App\Modules\Localization\Models\Country;
use App\Modules\Localization\Repositories\Contracts\CountryRepositoryContract;
use App\Shared\Repositories\BaseRepository;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends BaseRepository<Country>
 */
class CountryRepository extends BaseRepository implements CountryRepositoryContract
{
    protected function model(): string
    {
        return Country::class;
    }

    public function findByIso2(string $iso2): ?Country
    {
        return $this->query()->where('iso2', strtoupper($iso2))->first();
    }

    public function findActive(int $id): ?Country
    {
        return $this->query()->active()->whereKey($id)->first();
    }

    public function countUsingCurrency(string $code): int
    {
        return $this->query()->where('currency_code', strtoupper($code))->count();
    }

    public function options(bool $activeOnly = false): array
    {
        $options = [];

        foreach ($this->query()->when($activeOnly, fn ($query) => $query->active())->get(['id', 'name', 'flag']) as $country) {
            $options[(int) $country->id] = trim($country->flag.' '.$country->name);
        }

        asort($options, SORT_NATURAL | SORT_FLAG_CASE);

        return $options;
    }

    public function active(?array $ids = null): Collection
    {
        return $this->query()
            ->active()
            ->when($ids !== null, fn ($query) => $query->whereKey($ids ?? []))
            ->orderBy('iso2')
            ->get();
    }

    public function lockQuickPicks(): array
    {
        /** @var array<int, int|null> $rows */
        $rows = $this->query()
            ->where('is_quick_pick', true)
            ->orderByRaw('quick_pick_order is null')
            ->orderBy('quick_pick_order')
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('quick_pick_order', 'id')
            ->map(fn (mixed $order): ?int => $order === null ? null : (int) $order)
            ->all();

        return $rows;
    }

    public function lockCountry(int $id): void
    {
        $this->query()->whereKey($id)->lockForUpdate()->first(['id']);
    }

    public function writeQuickPickOrder(array $orderedIds, array $current): void
    {
        foreach ($orderedIds as $index => $id) {
            $position = $index + 1;

            if (array_key_exists($id, $current) && $current[$id] === $position) {
                continue;
            }

            $this->query()->whereKey($id)->update(['is_quick_pick' => true, 'quick_pick_order' => $position]);
        }
    }

    public function idsByIso2(): array
    {
        /** @var array<string, int> $ids */
        $ids = $this->query()->pluck('id', 'iso2')->map(fn (mixed $id): int => (int) $id)->all();

        return $ids;
    }

    public function upsertMany(array $rows): int
    {
        return $this->query()->upsert($rows, ['iso2'], ['iso3', 'numeric_code', 'name', 'phone_code', 'currency_code', 'language_code', 'flag', 'continent', 'updated_at']);
    }
}
