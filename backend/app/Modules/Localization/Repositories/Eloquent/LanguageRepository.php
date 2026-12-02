<?php

namespace App\Modules\Localization\Repositories\Eloquent;

use App\Modules\Localization\Models\Language;
use App\Modules\Localization\Repositories\Contracts\LanguageRepositoryContract;
use App\Shared\Repositories\BaseRepository;
use Illuminate\Database\Eloquent\Collection;

/**
 * @extends BaseRepository<Language>
 */
class LanguageRepository extends BaseRepository implements LanguageRepositoryContract
{
    protected function model(): string
    {
        return Language::class;
    }

    public function findByCode(string $code): ?Language
    {
        return $this->query()->where('code', strtolower($code))->first();
    }

    public function findActiveByCode(string $code): ?Language
    {
        return $this->query()->active()->where('code', strtolower($code))->first();
    }

    public function active(): Collection
    {
        return $this->query()->active()->orderBy('sort_order')->orderBy('code')->get();
    }

    public function byCodes(array $codes): Collection
    {
        return $this->query()->whereIn('code', $codes)->get();
    }

    public function options(): array
    {
        $options = [];

        foreach ($this->query()->get(['id', 'code', 'name', 'native_name']) as $language) {
            $options[$language->code] = $language->name === $language->native_name ? $language->name : $language->name.' ('.$language->native_name.')';
        }

        asort($options, SORT_NATURAL | SORT_FLAG_CASE);

        return $options;
    }

    public function upsertMany(array $rows): int
    {
        return $this->query()->upsert($rows, ['code'], ['name', 'native_name', 'direction', 'flag', 'updated_at']);
    }
}
