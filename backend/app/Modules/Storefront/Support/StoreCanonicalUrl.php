<?php

namespace App\Modules\Storefront\Support;

use App\Modules\Platform\Enums\DomainType;
use App\Modules\Platform\Models\Domain;
use App\Modules\Platform\Support\TenantSlug;
use Throwable;

/**
 * Canonical origin of the current store (decision #191): the store's primary domain (custom
 * host or `{slug}.{base domain}`), whichever host the visitor used — a store answering on its
 * sub-domain and on a custom domain must not publish two canonicals. Canonical / og:url /
 * hreflang / JSON-LD / sitemap / robots URLs are rebased on it. The scheme comes from the
 * request; a non-standard port (local development) is kept. The primary host is cached per
 * store for 10 minutes, so a primary-domain switch reaches the tags within that time.
 */
final class StoreCanonicalUrl
{
    public const TTL_SECONDS = 600;

    /** @var array<string, string> per-request memo: tenant key => host */
    private static array $hosts = [];

    /**
     * The URL with its scheme / host / port replaced by the store's canonical origin.
     */
    public static function to(string $url): string
    {
        $origin = self::origin();

        if ($origin === null) {
            return $url;
        }

        $rebased = preg_replace('#^https?://[^/?\#]+#i', $origin, $url, 1);

        return is_string($rebased) ? $rebased : $url;
    }

    /**
     * e.g. "https://shop.example.com" or "http://vendor.localhost:8000"; null outside a store.
     */
    public static function origin(): ?string
    {
        $host = self::primaryHost();

        if ($host === null) {
            return null;
        }

        $request = request();
        $port = $request->getPort();
        $suffix = in_array($port, [80, 443, null], true) ? '' : ':'.$port;

        return $request->getScheme().'://'.$host.$suffix;
    }

    /**
     * Drops the cached primary host of a store (its domains changed).
     */
    public static function forget(int|string $tenantId): void
    {
        app('cache')->store()->forget('storefront:canonical-host:'.$tenantId);
        unset(self::$hosts[(string) $tenantId]);
    }

    private static function primaryHost(): ?string
    {
        $tenant = function_exists('tenant') ? tenant() : null;

        if ($tenant === null) {
            return null;
        }

        $key = (string) $tenant->getTenantKey();

        if (isset(self::$hosts[$key])) {
            return self::$hosts[$key];
        }

        try {
            // Plain store (not the tenancy-tagged one): a domain change in central context forgets the same key.
            $host = app('cache')->store()->remember('storefront:canonical-host:'.$key, self::TTL_SECONDS, static function () use ($key): ?string {
                $domain = Domain::query()
                    ->where('tenant_id', $key)
                    ->orderByDesc('is_primary')
                    ->orderBy('id')
                    ->first();

                if ($domain === null) {
                    return null;
                }

                return $domain->type === DomainType::Custom || str_contains($domain->domain, '.')
                    ? strtolower($domain->domain)
                    : TenantSlug::subdomainHost($domain->domain);
            });
        } catch (Throwable) {
            $host = null;
        }

        $host ??= request()->getHost();

        return self::$hosts[$key] = $host;
    }

    /**
     * Drops the per-request memo (tests / long-running workers).
     */
    public static function flush(): void
    {
        self::$hosts = [];
    }
}
