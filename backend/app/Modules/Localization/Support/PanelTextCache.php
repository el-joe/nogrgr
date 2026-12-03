<?php

namespace App\Modules\Localization\Support;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Throwable;

/**
 * Versioned cache of the resolved interface texts (decision #195): the admin's
 * `translation_overrides` map per locale and the panel language list. Every key carries one
 * version integer; a translation save (editor, AI static-key run) or a language change
 * bumps it, so every locale is fresh at once in web requests and queue workers. Reads use
 * the plain store (not the tenancy-tagged manager), so central and store contexts share it.
 * Values are arrays / scalars only.
 */
final class PanelTextCache
{
    public const TTL = 86400;

    private const VERSION_KEY = 'l10n:texts:ver';

    /**
     * @template T
     *
     * @param  Closure(): T  $build
     * @return T
     */
    public static function remember(string $name, Closure $build): mixed
    {
        try {
            $store = self::store();
            $key = 'l10n:texts:'.((int) $store->get(self::VERSION_KEY, 0)).':'.$name;
            $cached = $store->get($key);

            if (is_array($cached) && array_key_exists('v', $cached)) {
                return $cached['v'];
            }
        } catch (Throwable) {
            return $build();
        }

        $value = $build();
        $store->put($key, ['v' => $value], self::TTL);

        return $value;
    }

    public static function bump(): void
    {
        try {
            $store = self::store();
            $store->put(self::VERSION_KEY, ((int) $store->get(self::VERSION_KEY, 0)) + 1, self::TTL * 30);
        } catch (Throwable) {
            // No cache store yet (fresh install): nothing cached either.
        }
    }

    private static function store(): Repository
    {
        return app('cache')->store();
    }
}
