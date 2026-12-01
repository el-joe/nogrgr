<?php

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\Vendor\StoreProductImageSearchService;
use App\Shared\Money\Money;
use Illuminate\Http\UploadedFile;

require_once __DIR__.'/VendorCatalogHelpers.php';

/*
| VEN-010 products list (Figma 12:12968, BA §3.2): stock filter (in / low / out, low =
| ≤ min_stock else the store threshold), sort, image search (image_ids ranked), the
| structured `meta` column (door price, cheaper-than-market band) and the index view data.
*/

beforeEach(function (): void {
    [$this->tenant, $this->owner, $this->sa, $this->ae] = catalogStore();
    $central = fn (string $name) => Product::factory()->create(['name' => ['en' => $name, 'ar' => $name], 'base_price' => Money::of('24.00')]);
    $this->plenty = storeProduct($this->tenant, $central('Plenty Lamp')->id, ['stock' => 50, 'sold_count' => 1]);
    $this->low = storeProduct($this->tenant, $central('Low Lamp')->id, ['stock' => 2, 'sold_count' => 9]);
    $this->minLow = storeProduct($this->tenant, $central('Min Lamp')->id, ['stock' => 8, 'min_stock' => 10, 'sold_count' => 4]);
    $this->out = storeProduct($this->tenant, $central('Out Lamp')->id, ['stock' => 0]);
    $this->untracked = storeProduct($this->tenant, $central('Free Lamp')->id, ['stock' => null]);
    $this->data = fn (string $query) => $this->actingAsVendor($this->owner, $this->tenant)
        ->getJson($this->tenantUrl($this->tenant, 'admin/catalog/products/data?draw=1&start=0&length=24&'.$query))
        ->assertOk()
        ->json('data');
});

it('filters by stock with the min stock first and the store threshold (default 5) second', function (): void {
    $ids = fn (string $stock): array => collect(($this->data)('stock='.$stock))->pluck('id')->sort()->values()->all();

    expect($ids('low_stock'))->toEqual(collect([$this->low->id, $this->minLow->id])->sort()->values()->all())
        ->and($ids('out_of_stock'))->toEqual([$this->out->id])
        ->and($ids('in_stock'))->toEqual(collect([$this->plenty->id, $this->low->id, $this->minLow->id, $this->untracked->id])->sort()->values()->all());

    $this->actingAsVendor($this->owner, $this->tenant)
        ->getJson($this->tenantUrl($this->tenant, 'admin/catalog/products/data?draw=1&stock=nope'))
        ->assertUnprocessable();
});

it('sorts by best selling and keeps the image search ranking', function (): void {
    expect(collect(($this->data)('sort=best_selling'))->pluck('id')->take(3)->all())
        ->toBe([$this->low->id, $this->minLow->id, $this->plenty->id]);

    expect(collect(($this->data)('image_ids[]='.$this->out->id.'&image_ids[]='.$this->plenty->id))->pluck('id')->all())
        ->toBe([$this->out->id, $this->plenty->id]);

    // A matched id of another store never leaks: the listing stays tenant scoped.
    expect(($this->data)('image_ids[]=999999'))->toBe([]);
});

it('serves the card meta: door price through Commerce\Pricing, cheaper-than-market band, stock flags', function (): void {
    $row = collect(($this->data)('search[value]=Min Lamp'))->first();

    // AE: 24.00 + 20 % default markup (4.80), no fixed shipping → margin 4.80 / 28.80 = 16.7 %.
    expect($row['meta']['door_price'])->toBe('$28.80')
        ->and($row['meta']['margin_percent'])->toBe(16.7)
        ->and($row['meta']['below_market'])->toBe(['low' => 14, 'high' => 20])
        ->and($row['meta']['low_stock'])->toBeTrue()
        ->and($row['meta']['is_active'])->toBeTrue()
        ->and($row['meta']['edit_url'])->toContain('/catalog/products/'.$this->minLow->id.'/edit');
});

it('passes KPI counts and filter options to the index view', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant)->get($this->tenantUrl($this->tenant, 'admin/catalog/products'))
        ->assertOk()
        ->assertViewHas('counts', ['total' => 5, 'active' => 5, 'featured' => 0, 'low_stock' => 2, 'out_of_stock' => 1])
        ->assertViewHas('stockOptions', fn (array $options): bool => array_keys($options) === ['in_stock', 'low_stock', 'out_of_stock'])
        ->assertViewHas('sortOptions', fn (array $options): bool => array_key_first($options) === 'manual');
});

it('searches by photo among the store products and answers quota / provider errors', function (): void {
    $url = $this->tenantUrl($this->tenant, 'admin/catalog/products/image-search');
    $photo = fn () => UploadedFile::fake()->image('lamp.jpg', 64, 64);

    $this->actingAsVendor($this->owner, $this->tenant)->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('image');

    $search = Mockery::mock(StoreProductImageSearchService::class);
    $search->shouldReceive('available')->andReturn(true);
    $search->shouldReceive('search')->once()->andReturn([$this->low->id => 91, $this->plenty->id => 40]);
    app()->instance(StoreProductImageSearchService::class, $search);

    $this->actingAsVendor($this->owner, $this->tenant)->post($url, ['image' => $photo()], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.ids', [$this->low->id, $this->plenty->id])
        ->assertJsonPath('data.matches.'.$this->low->id, 91);

    $off = Mockery::mock(StoreProductImageSearchService::class);
    $off->shouldReceive('available')->andReturn(false);
    app()->instance(StoreProductImageSearchService::class, $off);

    $this->actingAsVendor($this->owner, $this->tenant)->post($url, ['image' => $photo()], ['Accept' => 'application/json'])->assertStatus(503);
});

it('needs catalog.products.view for the image search', function (): void {
    $staff = catalogStaff($this->tenant, []);

    $this->actingAsVendor($staff, $this->tenant)
        ->post($this->tenantUrl($this->tenant, 'admin/catalog/products/image-search'), ['image' => UploadedFile::fake()->image('a.jpg')], ['Accept' => 'application/json'])
        ->assertForbidden();
});
