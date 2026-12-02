<?php

namespace App\Shared\Support;

use Closure;

/**
 * Values remembered for the current request only (decision #190): a scoped container instance,
 * so a queue worker starts every job empty, and each value is also tied to the request object
 * and the current store, so a test making several requests or a console loop over stores never
 * reads another request's / store's value. Writers call forget() with the key prefix.
 */
final class RequestMemo
{
    /** @var array<string, mixed> */
    private array $values = [];

    /**
     * @template T
     *
     * @param  Closure(): T  $resolve
     * @return T
     */
    public static function remember(string $key, Closure $resolve): mixed
    {
        $memo = app(self::class);
        $full = self::scope().$key;

        if (array_key_exists($full, $memo->values)) {
            return $memo->values[$full];
        }

        return $memo->values[$full] = $resolve();
    }

    /**
     * Forgets every remembered key starting with `$prefix` (any request / store).
     */
    public static function forget(string $prefix = ''): void
    {
        $memo = app(self::class);

        foreach (array_keys($memo->values) as $key) {
            if ($prefix === '' || str_contains($key, '|'.$prefix)) {
                unset($memo->values[$key]);
            }
        }
    }

    private static function scope(): string
    {
        $tenant = function_exists('tenancy') && tenancy()->initialized ? (string) tenant()?->getTenantKey() : 'central';

        return spl_object_id(app('request')).':'.$tenant.'|';
    }
}
