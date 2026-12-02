<?php

use App\Modules\Platform\Enums\StoreSettingKey;
use App\Modules\Platform\Repositories\Contracts\StoreSettingRepositoryContract;
use App\Shared\Support\StoreLayoutCache;
use App\Shared\Tenancy\TenantResolverCache;
use Illuminate\Support\Str;
use Stancl\Tenancy\Resolvers\DomainTenantResolver;

/*
| Decision #190: storefront caches are keyed by store and dropped by the writes that change
| them — layout entries per store (versioned keys), the store settings map, and the cached
| host → store lookup (tenant / domain saves, renamed hosts).
*/

it('keeps layout entries per store and drops only the bumped store', function (): void {
    $first = $this->createTenant('lc-'.Str::lower(Str::random(8)));
    $second = $this->createTenant('lc-'.Str::lower(Str::random(8)));

    $first->run(fn () => StoreLayoutCache::remember('probe', ['en'], fn (): string => 'first'));
    $second->run(fn () => StoreLayoutCache::remember('probe', ['en'], fn (): string => 'second'));

    expect($first->run(fn () => StoreLayoutCache::remember('probe', ['en'], fn (): string => 'rebuilt')))->toBe('first')
        ->and($second->run(fn () => StoreLayoutCache::remember('probe', ['en'], fn (): string => 'rebuilt')))->toBe('second')
        ->and($first->run(fn () => StoreLayoutCache::remember('probe', ['ar'], fn (): string => 'arabic')))->toBe('arabic');

    StoreLayoutCache::bump($first->id);

    expect($first->run(fn () => StoreLayoutCache::remember('probe', ['en'], fn (): string => 'rebuilt')))->toBe('rebuilt')
        ->and($second->run(fn () => StoreLayoutCache::remember('probe', ['en'], fn (): string => 'rebuilt')))->toBe('second');
});

it('reads store settings from one cached map that every write drops', function (): void {
    $store = $this->createTenant('ss-'.Str::lower(Str::random(8)));

    $store->run(function (): void {
        $settings = app(StoreSettingRepositoryContract::class);
        $settings->put(StoreSettingKey::PromoBar, ['enabled' => true]);

        expect($settings->get(StoreSettingKey::PromoBar))->toBe(['enabled' => true]);

        $settings->put(StoreSettingKey::PromoBar, ['enabled' => false]);

        expect(app(StoreSettingRepositoryContract::class)->get(StoreSettingKey::PromoBar))->toBe(['enabled' => false]);

        $settings->forget(StoreSettingKey::PromoBar);

        expect(app(StoreSettingRepositoryContract::class)->get(StoreSettingKey::PromoBar))->toBeNull();
    });
});

it('caches the host lookup and forgets it when the store or its domain changes', function (): void {
    $slug = 'rc-'.Str::lower(Str::random(8));
    $store = $this->createTenant($slug, ['name' => 'Before']);
    $resolver = app(DomainTenantResolver::class);

    expect($resolver->resolve($slug)->name)->toBe('Before')
        ->and(cache()->store()->get($resolver->getCacheKey($slug)))->toBeArray();

    $store->update(['name' => 'After']);

    expect(cache()->store()->get($resolver->getCacheKey($slug)))->toBeNull()
        ->and($resolver->resolve($slug)->name)->toBe('After');

    $renamed = $slug.'-new';
    $store->domains()->first()->update(['domain' => $renamed]);

    expect(cache()->store()->get($resolver->getCacheKey($slug)))->toBeNull()
        ->and($resolver->resolve($renamed)->getTenantKey())->toBe($store->getTenantKey())
        ->and(TenantResolverCache::TTL)->toBeGreaterThan(0);
});
