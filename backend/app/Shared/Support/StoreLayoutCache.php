<?php

namespace App\Shared\Support;

use Closure;
use Illuminate\Contracts\Cache\Repository;

/**
 * Versioned, store-keyed cache of storefront layout data (decision #190), today the resolved
 * theme of a store + country (StoreThemeService::resolve). Every key carries
 * the store id and the store's layout version, so a change bumps one integer and every
 * entry of that store is unreachable at once (works on Redis, database and array stores; no
 * tags). Keys never mix stores; callers add what else the value depends on (locale,
 * country, currency) to `$vary`. Reads go to the plain store (not the tenancy-tagged
 * manager), so the same key is used in tenant and central context; within one request a
 * value is read once (RequestMemo). Values must be arrays / scalars: the cache unserializes
 * no classes outside config/cache.php `serializable_classes`.
 */
final class StoreLayoutCache
{
    public const TTL = 3600;

    /**
     * @template T
     *
     * @param  array<int|string, scalar|null>  $vary
     * @param  Closure(): T  $build
     * @return T
     */
    public static function remember(string $name, array $vary, Closure $build, int $ttl = self::TTL): mixed
    {
        $tenant = self::tenant();

        if ($tenant === null) {
            return $build();
        }

        $key = 'sf:layout:'.$tenant.':'.self::version($tenant).':'.$name.($vary === [] ? '' : ':'.md5(json_encode($vary, JSON_THROW_ON_ERROR)));

        return RequestMemo::remember($key, static function () use ($key, $build, $ttl): mixed {
            $cached = self::store()->get($key);

            if (is_array($cached) && array_key_exists('v', $cached)) {
                return $cached['v'];
            }

            $value = $build();
            self::store()->put($key, ['v' => $value], $ttl);

            return $value;
        });
    }

    /**
     * Drops every layout entry of one store (or of all stores without an id).
     */
    public static function bump(int|string|null $tenantId = null): void
    {
        $key = 'sf:layout:ver:'.($tenantId ?? 'all');
        $store = self::store();
        $store->put($key, ((int) $store->get($key, 0)) + 1, 86400 * 30);
        RequestMemo::forget('sf:layout:');
    }

    private static function version(string $tenant): string
    {
        $store = self::store();

        return ((int) $store->get('sf:layout:ver:all', 0)).'.'.((int) $store->get('sf:layout:ver:'.$tenant, 0));
    }

    private static function tenant(): ?string
    {
        return tenancy()->initialized ? (string) tenant()?->getTenantKey() : null;
    }

    private static function store(): Repository
    {
        return app('cache')->store();
    }
}
