<?php

use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Platform\Enums\StoreSettingKey;
use App\Modules\Platform\Repositories\Contracts\StoreSettingRepositoryContract;
use App\Shared\Money\Money;

require_once __DIR__.'/VendorCatalogHelpers.php';

/*
| VEN-016b inventory (Figma 12:17880): inline stock / min stock / manage stock edit,
| low-stock filter (stock ≤ min_stock, else the Settings › Notifications threshold),
| KPI counts, permission and cross-tenant isolation.
*/

beforeEach(function (): void {
    [$this->tenant, $this->owner] = catalogStore();
    $this->url = fn (string $path = '') => $this->tenantUrl($this->tenant, 'admin/catalog/own-products'.$path);
    $this->own = fn (array $attributes) => $this->tenant->run(fn () => StoreProduct::factory()->create(['price' => Money::of('10.00')] + $attributes));
});

it('edits stock, min stock and manage stock and reports the low-stock state', function (): void {
    $product = ($this->own)(['stock' => 20, 'min_stock' => 0]);

    $this->actingAsVendor($this->owner, $this->tenant)->patchJson(($this->url)("/{$product->id}/stock"), ['min_stock' => 25])
        ->assertOk()
        ->assertJsonPath('data.stock', 20)
        ->assertJsonPath('data.min_stock', 25)
        ->assertJsonPath('data.low_stock', true);

    $this->actingAsVendor($this->owner, $this->tenant)->patchJson(($this->url)("/{$product->id}/stock"), ['stock' => 30, 'manage_stock' => 0])
        ->assertOk()
        ->assertJsonPath('data.stock', 30)
        ->assertJsonPath('data.manage_stock', false)
        ->assertJsonPath('data.low_stock', false);

    $fresh = $this->tenant->run(fn () => $product->fresh());
    expect($fresh->min_stock)->toBe(25)->and($fresh->manage_stock)->toBeFalse()->and($fresh->stock)->toBe(30);
});

it('validates the inventory row', function (): void {
    $product = ($this->own)(['stock' => 5]);

    $this->actingAsVendor($this->owner, $this->tenant)->patchJson(($this->url)("/{$product->id}/stock"), [])
        ->assertUnprocessable()->assertJsonValidationErrors('stock');
    $this->actingAsVendor($this->owner, $this->tenant)->patchJson(($this->url)("/{$product->id}/stock"), ['min_stock' => -1, 'manage_stock' => 'maybe'])
        ->assertUnprocessable()->assertJsonValidationErrors(['min_stock', 'manage_stock']);
});

it('needs catalog.own-products.manage and isolates stores', function (): void {
    $product = ($this->own)(['stock' => 5]);

    $viewer = catalogStaff($this->tenant, ['catalog.own-products.view']);
    $this->actingAsVendor($viewer, $this->tenant)->patchJson(($this->url)("/{$product->id}/stock"), ['stock' => 1])->assertForbidden();

    [$beta, $betaOwner] = catalogStore('beta');
    $this->actingAsVendor($betaOwner, $beta)
        ->patchJson($this->tenantUrl($beta, "admin/catalog/own-products/{$product->id}/stock"), ['stock' => 1])
        ->assertNotFound();

    expect($this->tenant->run(fn () => $product->fresh()->stock))->toBe(5);
});

it('filters low stock with the store threshold and passes the inventory KPIs', function (): void {
    $this->tenant->run(fn () => app(StoreSettingRepositoryContract::class)->put(StoreSettingKey::LowStockThreshold, 3));
    $low = ($this->own)(['stock' => 3, 'min_stock' => 0]);
    $byMin = ($this->own)(['stock' => 9, 'min_stock' => 10, 'is_featured' => true]);
    ($this->own)(['stock' => 4, 'min_stock' => 0]);
    ($this->own)(['stock' => 0, 'is_active' => false]);

    $ids = collect($this->actingAsVendor($this->owner, $this->tenant)
        ->getJson(($this->url)('/data?draw=1&start=0&length=12&view=inventory&stock=low_stock'))
        ->assertOk()
        ->json('data'))->pluck('id')->sort()->values()->all();

    expect($ids)->toEqual(collect([$low->id, $byMin->id])->sort()->values()->all());

    $this->actingAsVendor($this->owner, $this->tenant)->get(($this->url)('/inventory'))
        ->assertOk()
        ->assertViewHas('counts', ['total' => 4, 'active' => 3, 'featured' => 1, 'low_stock' => 2, 'out_of_stock' => 1])
        ->assertViewHas('lowStockThreshold', 3);
});
