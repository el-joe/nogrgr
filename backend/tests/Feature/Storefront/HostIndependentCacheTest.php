<?php

use App\Modules\Catalog\Enums\MediaType;
use App\Modules\Storefront\DTOs\Catalog\IndexEntry;
use App\Modules\Storefront\Services\Catalog\ProductIndexer;
use App\Modules\Storefront\Services\Seo\StorefrontSeo;
use App\Modules\Storefront\Support\StoreCanonicalUrl;
use App\Shared\Media\AssetUrl;
use App\Shared\Media\ImageVariant;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../Commerce/StoreApiHelpers.php';

/*
| Decision #192: the shared product index cache holds store asset URLs host-independent
| (`/tenancy/assets/…`), so the request that warmed it (another port, scheme or host)
| never decides the host other visitors get; every page builds them for its own origin,
| and JSON-LD / og:image use the store's canonical origin.
*/

it('keeps store asset URLs root-relative for the cache and leaves other URLs alone', function (string $url, string $expected): void {
    expect(AssetUrl::portable($url))->toBe($expected);
})->with([
    'store asset on another port' => ['http://elora.localhost:8001/tenancy/assets/p/a-card.avif', '/tenancy/assets/p/a-card.avif'],
    'store asset on a custom domain over https' => ['https://shop.example.com/tenancy/assets/p/a.avif?v=2', '/tenancy/assets/p/a.avif?v=2'],
    '/storage on a host that is not the public disk' => ['https://files.example.com/storage/catalog/a.avif', 'https://files.example.com/storage/catalog/a.avif'],
    'external image' => ['https://cdn.example.com/a.jpg', 'https://cdn.example.com/a.jpg'],
    'already relative' => ['/tenancy/assets/p/a.avif', '/tenancy/assets/p/a.avif'],
]);

it('keeps central uploads of the app public disk root-relative too', function (): void {
    $base = rtrim((string) config('filesystems.disks.public.url'), '/');

    expect(AssetUrl::portable($base.'/catalog/demo/a-card.avif'))->toBe((string) parse_url($base, PHP_URL_PATH).'/catalog/demo/a-card.avif');
});

it('builds a cached relative URL on the given origin only', function (): void {
    expect(AssetUrl::absolute('/tenancy/assets/a.avif', 'https://shop.example.com'))->toBe('https://shop.example.com/tenancy/assets/a.avif')
        ->and(AssetUrl::absolute('https://cdn.example.com/a.jpg', 'https://shop.example.com'))->toBe('https://cdn.example.com/a.jpg')
        ->and(AssetUrl::absolute('//cdn.example.com/a.jpg', 'https://shop.example.com'))->toBe('//cdn.example.com/a.jpg')
        ->and(AssetUrl::absolute(null, 'https://shop.example.com'))->toBeNull()
        ->and(AssetUrl::rebase('http://elora.localhost:8001/tenancy/assets/a.avif', 'http://elora.localhost:8000'))->toBe('http://elora.localhost:8000/tenancy/assets/a.avif');
});

it('round-trips an index entry through the cache onto the reading origin, srcset included', function (): void {
    $entry = new IndexEntry(1, 'Lamp', 'lamp', null, 'http://elora.localhost:8001/tenancy/assets/p/a-card.avif', 'http://127.0.0.1:8001/tenancy/assets/p/b-card.avif', 1000, 1000, null, null, true, false, [], [], [], false, 0, 0.0, 0, 0, 0, 0);

    $cached = $entry->toCache();

    expect($cached['image'])->toBe('/tenancy/assets/p/a-card.avif')
        ->and($cached['image2'])->toBe('/tenancy/assets/p/b-card.avif')
        ->and(serialize($cached))->not->toContain('8001');

    $read = IndexEntry::fromCache($cached, 'https://shop.example.com');

    expect($read->image)->toBe('https://shop.example.com/tenancy/assets/p/a-card.avif')
        ->and($read->image2)->toBe('https://shop.example.com/tenancy/assets/p/b-card.avif')
        ->and(ImageVariant::cardSrcset($read->image))->toBe('https://shop.example.com/tenancy/assets/p/a-thumb.avif 240w, https://shop.example.com/tenancy/assets/p/a-card.avif 600w');
});

it('serves cards cached by a request on another port with the visitor host', function (): void {
    Notification::fake();
    Storage::fake('public');
    $shop = shopSetup();
    $shop->tenant->run(function () use ($shop): void {
        $shop->own->gallery()->create(['type' => MediaType::Image, 'disk' => 'public', 'path' => 'catalog/own/lamp.avif', 'mime_type' => 'image/avif', 'size' => 10, 'is_primary' => true, 'sort_order' => 0]);
        // Written without the product form (no event): reindex as the form's save would.
        app(ProductIndexer::class)->reindex([$shop->own->id]);
    });
    tenancy()->end();
    $session = ['storefront.country_id' => $shop->sa->id];
    $home = $this->tenantUrl($shop->tenant, '/');
    $otherPort = preg_replace('#^(http://[^/]+)/#', '$1:8001/', $home);

    // The first request (temporary server on :8001) warms the shared index cache.
    $warm = (string) $this->withSession($session)->get($otherPort)->assertOk()->getContent();
    expect($warm)->toContain(':8001/tenancy/assets/catalog/own/lamp-card.avif');

    $html = (string) $this->withSession($session)->get($home)->assertOk()->getContent();
    $origin = rtrim(preg_replace('#^(http://[^/]+)/.*$#', '$1', $home), '/');

    expect($html)->not->toContain(':8001/')
        ->toContain($origin.'/tenancy/assets/catalog/own/lamp-card.avif')
        ->toContain($origin.'/tenancy/assets/catalog/own/lamp-thumb.avif 240w');
});

it('puts store images of JSON-LD and og:image on the canonical origin', function (): void {
    Notification::fake();
    $shop = shopSetup();

    $shop->tenant->run(function (): void {
        $origin = StoreCanonicalUrl::origin();

        expect(StorefrontSeo::canonicalAsset('http://127.0.0.1:8001/tenancy/assets/p/a.avif'))->toBe($origin.'/tenancy/assets/p/a.avif')
            ->and(StorefrontSeo::canonicalAsset('https://cdn.example.com/a.jpg'))->toBe('https://cdn.example.com/a.jpg');
    });
});
