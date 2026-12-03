<?php

use App\Modules\Catalog\Enums\StoreProductChange;
use App\Modules\Catalog\Events\Store\StoreProductsChanged;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Catalog\Models\StoreProduct;
use App\Shared\Money\Money;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/VendorCatalogHelpers.php';

/*
| VEN-010a price list modal (decision #206): product table + one table per variant, each with
| the selling countries and the "Default (no country)" fallback row; live preview through the
| pricing preview route (POST, sheet=1); save of the changed rows (PUT price-list).
| Cost price = cost basis, Sale price = cost + profit, Customer price = sale + fixed shipping.
*/

beforeEach(function (): void {
    [$this->tenant, $this->owner, $this->sa, $this->ae] = catalogStore();
    $this->central = Product::factory()->create([
        'base_price' => Money::of('24.00'),
        'fixed_shipping_costs' => [(string) $this->sa->id => 120, (string) $this->ae->id => 0],
    ]);
    $this->black = ProductVariant::factory()->create(['product_id' => $this->central->id, 'title' => ['en' => 'Black'], 'price' => Money::of('26.00'), 'position' => 0]);
    $this->product = storeProduct($this->tenant, $this->central->id);
    $this->url = fn (string $path = '') => $this->tenantUrl($this->tenant, 'admin/catalog/products/'.$this->product->id.$path);
});

it('renders the product and variant tables with the fallback row and the PM column names', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant)->get(($this->url)('/price-list'))
        ->assertOk()
        ->assertSee('data-price-sheet', false)
        ->assertSee(__('catalog::vendor.price_list.product_prices'))
        ->assertSee(__('catalog::vendor.price_list.variant_prices'))
        ->assertSee(__('catalog::vendor.price_list.default_row'))
        ->assertSee(__('catalog::vendor.price_list.fallback'))
        ->assertSeeInOrder([
            __('catalog::vendor.price_list.cost_price'),
            __('catalog::vendor.price_list.profit'),
            __('catalog::vendor.price_list.sale_price'),
            __('catalog::vendor.price_list.fixed_shipping'),
            __('catalog::vendor.price_list.customer_price'),
        ])
        ->assertSee('data-section="'.$this->black->id.'"', false)
        ->assertSee('$31.20'); // Black SA: 26.00 + 20 % (5.20) = 31.20 sale … + 1.20 = 32.40 customer
});

it('previews unsaved rows of a variant as a full sheet without writing them', function (): void {
    $sections = $this->actingAsVendor($this->owner, $this->tenant)
        ->postJson(($this->url)('/pricing/preview'), [
            'sheet' => 1,
            'pricing' => [(string) $this->black->id => [(string) $this->sa->id => ['profit_type' => 'percentage', 'profit_value' => 30]]],
        ])
        ->assertOk()
        ->json('data.sections');

    $black = collect($sections)->firstWhere('key', (string) $this->black->id);
    $sa = collect($black['rows'])->firstWhere('key', (string) $this->sa->id);
    $default = collect($black['rows'])->firstWhere('key', 'default');

    // 26.00 × 30 % = 7.80 → sale 33.80, + 1.20 fixed shipping = 35.00.
    expect($sa)->toMatchArray(['cost' => '$26.00', 'profit' => '$7.80', 'sale' => '$33.80', 'shipping' => '$1.20', 'customer' => '$35.00'])
        ->and($default)->toMatchArray(['sale' => '$31.20', 'shipping' => '$0.00', 'customer' => '$31.20'])
        ->and(collect($sections)->firstWhere('key', 'product')['rows'])->toHaveCount(3);

    expect($this->tenant->run(fn () => StoreProduct::query()->find($this->product->id)->variant_markup))->toBeNull();
});

it('saves only the sent rows per product / variant and country', function (): void {
    Event::fake([StoreProductsChanged::class]);

    $this->actingAsVendor($this->owner, $this->tenant)
        ->putJson(($this->url)('/price-list'), ['pricing' => [
            'product' => ['default' => ['profit_type' => 'fixed', 'profit_value' => 2]],
            (string) $this->black->id => [(string) $this->ae->id => ['profit_type' => 'percentage', 'profit_value' => 30]],
            '999999' => ['default' => ['profit_type' => 'fixed', 'profit_value' => 9]], // not a variant of this product
        ]])
        ->assertOk()
        ->assertJsonPath('message', __('catalog::vendor.price_list.saved'));

    $fresh = $this->tenant->run(fn () => StoreProduct::query()->find($this->product->id));

    expect($fresh->markup)->toBe(['default' => ['profit_type' => 'fixed', 'profit_value' => 2]])
        ->and($fresh->variant_markup)->toBe([(string) $this->black->id => [(string) $this->ae->id => ['profit_type' => 'percentage', 'profit_value' => 30]]]);

    Event::assertDispatched(StoreProductsChanged::class, fn (StoreProductsChanged $event): bool => $event->change === StoreProductChange::Prices);
});

it('rejects invalid profits and a percentage above 1000 %', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant)
        ->putJson(($this->url)('/price-list'), ['pricing' => [
            'product' => [
                (string) $this->sa->id => ['profit_type' => 'percentage', 'profit_value' => 1500],
                (string) $this->ae->id => ['profit_type' => 'fixed', 'profit_value' => -1],
                'default' => ['profit_type' => 'bogus', 'profit_value' => 1],
            ],
        ]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            "pricing.product.{$this->sa->id}.profit_value",
            "pricing.product.{$this->ae->id}.profit_value",
            'pricing.product.default.profit_type',
        ]);

    expect($this->tenant->run(fn () => StoreProduct::query()->find($this->product->id)->markup))->toBeNull();
});

it('requires the manage permission to save', function (): void {
    $staff = catalogStaff($this->tenant, ['catalog.products.view']);

    $this->actingAsVendor($staff, $this->tenant)->get(($this->url)('/price-list'))->assertOk()->assertSee('data-readonly', false);
    $this->actingAsVendor($staff, $this->tenant)
        ->putJson(($this->url)('/price-list'), ['pricing' => ['product' => ['default' => ['profit_type' => 'fixed', 'profit_value' => 2]]]])
        ->assertForbidden();
});
