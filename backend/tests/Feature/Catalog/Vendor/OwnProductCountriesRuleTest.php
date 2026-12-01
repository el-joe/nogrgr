<?php

use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Localization\Models\Country;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/VendorCatalogHelpers.php';

/*
| Own product countries (BA §3.2, decision in docs/plan/decisions.md): "all countries"
| stores NULL (every current and future selling country), a list stores those ids (only
| the store's selling countries are accepted), and an empty list is refused — a product
| that should be visible nowhere is switched off (is_active) instead.
*/

beforeEach(function (): void {
    Storage::fake('public');
    [$this->tenant, $this->owner, $this->sa, $this->ae] = catalogStore();
    $this->url = $this->tenantUrl($this->tenant, 'admin/catalog/own-products');
    $this->payload = fn (array $countries) => array_merge([
        'name' => ['en' => 'Clay Bowl', 'ar' => 'وعاء فخار'],
        'summary' => ['en' => 'Clay bowl', 'ar' => 'وعاء'],
        'description' => ['en' => 'Hand thrown.'],
        'sku' => 'BOWL-'.fake()->unique()->numberBetween(1, 99999),
        'weight_grams' => 400,
        'category_ids' => [Category::factory()->create()->id],
        'price' => '30.00',
        'stock' => 4,
        'is_active' => 1,
        'manage_stock' => 1,
    ], $countries);
});

it('stores NULL for all countries', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant)->postJson($this->url, ($this->payload)(['all_countries' => 1, 'country_ids' => []]))->assertOk();

    expect($this->tenant->run(fn () => StoreProduct::query()->own()->latest('id')->first()->country_ids))->toBeNull();
});

it('stores the chosen selling countries', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant)->postJson($this->url, ($this->payload)(['country_ids' => [$this->ae->id]]))->assertOk();

    expect($this->tenant->run(fn () => StoreProduct::query()->own()->latest('id')->first()->country_ids))->toBe([$this->ae->id]);
});

it('refuses an empty list and countries the store does not sell in', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant)->postJson($this->url, ($this->payload)(['country_ids' => []]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['country_ids' => __('catalog::vendor.own.countries_required')]);

    $other = Country::query()->where('iso2', 'EG')->first() ?? Country::factory()->iso('EG')->create();
    $this->actingAsVendor($this->owner, $this->tenant)->postJson($this->url, ($this->payload)(['country_ids' => [$other->id]]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('country_ids.0');

    expect($this->tenant->run(fn () => StoreProduct::query()->own()->count()))->toBe(0);
});
