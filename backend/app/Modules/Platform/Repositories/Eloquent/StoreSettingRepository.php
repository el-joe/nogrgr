<?php

namespace App\Modules\Platform\Repositories\Eloquent;

use App\Modules\Platform\Enums\StoreSettingKey;
use App\Modules\Platform\Models\StoreSetting;
use App\Modules\Platform\Repositories\Contracts\StoreSettingRepositoryContract;
use App\Shared\Repositories\BaseRepository;
use App\Shared\Support\RequestMemo;
use App\Shared\Support\StoreLayoutCache;

/**
 * @extends BaseRepository<StoreSetting>
 */
class StoreSettingRepository extends BaseRepository implements StoreSettingRepositoryContract
{
    protected function model(): string
    {
        return StoreSetting::class;
    }

    private const CACHE_TTL = 3600;

    /**
     * Read from one cached map of every setting of the store (decision #190: the storefront
     * layout reads ~10 keys per page); every write below drops it.
     */
    public function get(StoreSettingKey $key): mixed
    {
        return $this->values()[$key->value] ?? null;
    }

    public function put(StoreSettingKey $key, mixed $value): void
    {
        $this->query()->updateOrCreate(['key' => $key->value], ['value' => $value]);
        $this->flush();
    }

    public function forget(StoreSettingKey $key): void
    {
        $this->query()->where('key', $key->value)->delete();
        $this->flush();
    }

    /**
     * key => decoded value of every setting row.
     *
     * @return array<string, mixed>
     */
    private function values(): array
    {
        return RequestMemo::remember('store-settings', function (): array {
            $cacheKey = self::cacheKey();
            $cached = $cacheKey !== null ? app('cache')->store()->get($cacheKey) : null;

            if (is_array($cached)) {
                return $cached;
            }

            $values = [];

            foreach ($this->query()->toBase()->get(['key', 'value']) as $row) {
                $values[(string) $row->key] = $row->value === null ? null : json_decode((string) $row->value, true);
            }

            if ($cacheKey !== null) {
                app('cache')->store()->put($cacheKey, $values, self::CACHE_TTL);
            }

            return $values;
        });
    }

    private function flush(): void
    {
        RequestMemo::forget('store-settings');

        if (($cacheKey = self::cacheKey()) !== null) {
            app('cache')->store()->forget($cacheKey);
        }

        StoreLayoutCache::bump(tenant()?->getTenantKey());
    }

    /**
     * Per store; null outside a store (nothing cached).
     */
    private static function cacheKey(): ?string
    {
        return tenancy()->initialized ? 'store-settings:'.tenant()?->getTenantKey() : null;
    }
}
