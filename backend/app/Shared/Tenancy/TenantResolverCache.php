<?php

namespace App\Shared\Tenancy;

use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Contracts\Domain;
use Stancl\Tenancy\Contracts\Tenant;
use Stancl\Tenancy\Events\DomainDeleted;
use Stancl\Tenancy\Events\DomainSaved;
use Stancl\Tenancy\Events\TenantDeleted;
use Stancl\Tenancy\Events\TenantSaved;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;

/**
 * Cached host → store lookup (decision #190): CachedDomainTenantResolver keeps the store's raw
 * tenant + domain rows in the default cache store for TTL seconds, keyed by the host /
 * sub-domain label, so a storefront request skips the two central queries. Any tenant or
 * domain save / delete drops every key of that tenant, plus the previous host when a domain
 * was renamed, so a suspended store, a new custom domain or a plan change apply at once. The
 * TTL only bounds writes that bypass Eloquent (raw SQL, the legacy import).
 */
final class TenantResolverCache
{
    public const TTL = 3600;

    public static function enable(): void
    {
        app()->bind(DomainTenantResolver::class, CachedDomainTenantResolver::class);
        DomainTenantResolver::$shouldCache = true;
        DomainTenantResolver::$cacheTTL = self::TTL;
        DomainTenantResolver::$cacheStore = null;

        Event::listen([TenantSaved::class, TenantDeleted::class], static function (TenantSaved|TenantDeleted $event): void {
            self::forgetTenant($event->tenant);
        });

        Event::listen([DomainSaved::class, DomainDeleted::class], static function (DomainSaved|DomainDeleted $event): void {
            self::forgetDomain($event->domain);
        });
    }

    public static function forgetTenant(Tenant $tenant): void
    {
        app(DomainTenantResolver::class)->invalidateCache($tenant);
    }

    public static function forgetDomain(Domain $domain): void
    {
        $resolver = app(DomainTenantResolver::class);

        foreach (array_unique(array_filter([(string) $domain->getAttribute('domain'), (string) $domain->getOriginal('domain')])) as $host) {
            app('cache')->store(DomainTenantResolver::$cacheStore)->forget($resolver->getCacheKey($host));
        }

        $tenant = $domain->getAttribute('tenant_id') !== null ? tenancy()->find($domain->getAttribute('tenant_id')) : null;

        if ($tenant !== null) {
            self::forgetTenant($tenant);
        }
    }
}
