<?php

namespace App\Shared\Tenancy;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Contracts\Tenant;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;

/**
 * DomainTenantResolver whose cache holds the raw `tenants` / `domains` rows (plain arrays)
 * instead of serialized models: the cache only unserializes allow-listed classes
 * (config/cache.php `serializable_classes`), and rows rehydrate through Eloquent exactly
 * like a query result (casts, stancl's virtual `data` column). A hit costs no query; a miss
 * runs the normal lookup plus one read of the raw rows. Invalidation: TenantResolverCache.
 */
class CachedDomainTenantResolver extends DomainTenantResolver
{
    public function resolve(...$args): Tenant
    {
        if (! static::$shouldCache) {
            return $this->resolveWithoutCache(...$args);
        }

        $key = $this->getCacheKey(...$args);
        $cached = $this->cache->get($key);

        if (is_array($cached) && isset($cached['tenant']) && is_array($cached['tenant']) && is_array($cached['domains'] ?? null)) {
            $tenant = $this->hydrate($cached['tenant'], $cached['domains']);
            $this->resolved($tenant, ...$args);

            return $tenant;
        }

        $tenant = $this->resolveWithoutCache(...$args);

        if ($tenant instanceof Model) {
            $connection = $tenant->getConnection();
            $row = $connection->table($tenant->getTable())->where($tenant->getKeyName(), $tenant->getKey())->first();
            $domains = $connection->table($tenant->domains()->getRelated()->getTable())->where('tenant_id', $tenant->getKey())->orderBy('id')->get();

            if ($row !== null) {
                $this->cache->put($key, [
                    'tenant' => (array) $row,
                    'domains' => $domains->map(static fn (object $domain): array => (array) $domain)->all(),
                ], static::$cacheTTL);
            }
        }

        return $tenant;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $domains
     */
    private function hydrate(array $row, array $domains): Tenant
    {
        /** @var class-string<Model&Tenant> $model */
        $model = config('tenancy.tenant_model');
        /** @var Model&Tenant $tenant */
        $tenant = $model::hydrate([(object) $row])->first();
        /** @var class-string<Model> $domainModel */
        $domainModel = config('tenancy.domain_model');
        $tenant->setRelation('domains', $domainModel::hydrate(array_map(static fn (array $domain): object => (object) $domain, $domains)));

        return $tenant;
    }
}
