<?php

use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Storefront\Database\Seeders\ThemeCatalogSeeder;
use App\Shared\Money\Money;
use Illuminate\Support\Str;

require_once __DIR__.'/VendorCatalogHelpers.php';

/*
| B5 / B6 catalog views (Figma 12:12968 products, 12:13819 own products, 12:17880
| inventory, 12:14465 categories): count chips, header search, filters, the card chips,
| the inventory editor, the "request category change" card, plus the B3 follow-ups
| (dashboard New in "Add to store & create your Ad", brand form ?audience=).
*/

beforeEach(function (): void {
    [$this->tenant, $this->owner, $this->sa, $this->ae] = catalogStore('cv-'.Str::lower(Str::random(6)));
    $this->url = fn (string $path) => $this->tenantUrl($this->tenant, 'admin/'.$path);
    $this->as = fn ($staff = null) => $this->actingAsVendor($staff ?? $this->owner, $this->tenant);
});

it('renders the products page with count chips, header search and every filter', function (): void {
    $lamp = Product::factory()->create(['name' => ['en' => 'Desk Lamp', 'ar' => 'مصباح'], 'base_price' => Money::of('24.00')]);
    storeProduct($this->tenant, $lamp->id, ['stock' => 0]);

    ($this->as)()->get(($this->url)('catalog/products'))->assertOk()
        ->assertSee('data-quick-filters="store-products"', false)
        ->assertSee('data-filter-for="store-products"', false)
        ->assertSee('name="stock"', false)
        ->assertSee('name="sort"', false)
        ->assertSee(__('catalog::vendor.counts.out_of_stock'))
        ->assertSee('data-bulk-toggle', false)
        ->assertSee('data-export-for="store-products"', false);
});

it('renders the imported card with Already added, the cheaper-than-market band and the out of stock chip', function (): void {
    $lamp = Product::factory()->create(['name' => ['en' => 'Desk Lamp', 'ar' => 'مصباح'], 'base_price' => Money::of('24.00')]);
    storeProduct($this->tenant, $lamp->id, ['stock' => 0]);

    $card = ($this->as)()->getJson(($this->url)('catalog/products/data?draw=1&start=0&length=12'))->assertOk()->json('data.0.card');

    expect($card)->toContain(__('catalog::vendor.products.already_added'))
        ->toContain(__('catalog::vendor.products.cheaper_chip'))
        ->toContain(__('catalog::vendor.products.below_market_hint'))
        ->toContain(__('catalog::vendor.products.out_of_stock'))
        ->toContain('data-remote-modal="shipping-modal"');
});

it('shows the purple Create your Ad CTA only with ad access', function (): void {
    $lamp = Product::factory()->create(['base_price' => Money::of('24.00')]);
    storeProduct($this->tenant, $lamp->id);
    $data = fn () => ($this->as)()->getJson(($this->url)('catalog/products/data?draw=1&start=0&length=12'))->json('data.0.card');

    config(['ai.providers.openai.api_key' => null]);
    app()->forgetScopedInstances();
    expect($data())->not->toContain('data-ad-studio-open');

    config(['ai.providers.openai.api_key' => 'test-key']);
    app()->forgetScopedInstances();
    expect($data())->toContain('data-ad-studio-open')->toContain('vnd-card-cta-purple');
});

it('renders the inventory KPI stack, threshold note and the stock editor card', function (): void {
    $own = $this->tenant->run(fn () => StoreProduct::factory()->create(['stock' => 2, 'min_stock' => 5]));

    ($this->as)()->get(($this->url)('catalog/own-products/inventory'))->assertOk()
        ->assertSee(__('catalog::vendor.counts.products_hint'))
        ->assertSee(__('catalog::vendor.own.threshold_link'))
        ->assertSee('data-quick-filters="own-inventory"', false);

    $card = ($this->as)()->getJson(($this->url)('catalog/own-products/data?draw=1&start=0&length=12&view=inventory'))->json('data.0.card');

    expect($card)->toContain('data-inventory-card="'.$own->id.'"')
        ->toContain('data-manage-stock')
        ->toContain('name="min_stock"')
        ->toContain(__('catalog::vendor.own.low_stock'));
});

it('renders the selling categories card and hides the request button while one is pending', function (): void {
    $electronics = Category::factory()->create(['name' => ['en' => 'Electronics', 'ar' => 'إلكترونيات']]);
    $garden = Category::factory()->create(['name' => ['en' => 'Garden', 'ar' => 'حديقة']]);
    $this->tenant->update(['selling_category_ids' => [$electronics->id]]);

    ($this->as)()->get(($this->url)('catalog/categories'))->assertOk()
        ->assertSee(__('catalog::taxonomy.change_request.title'))
        ->assertSee('data-overlay-open="category-change-modal"', false)
        ->assertSee('id="category-change-form"', false);

    ($this->as)()->postJson(($this->url)('catalog/categories/change-request'), ['category_ids' => [$garden->id]])->assertOk();

    ($this->as)()->get(($this->url)('catalog/categories'))->assertOk()
        ->assertSee(__('catalog::taxonomy.change_request.pending'))
        ->assertSee(__('catalog::taxonomy.change_request.pending_add', ['names' => 'Garden']))
        ->assertDontSee('id="category-change-form"', false);
});

it('gives the dashboard New in cards the Add to store & create your Ad action with ad access', function (): void {
    $this->seed(ThemeCatalogSeeder::class);
    Product::factory()->create(['name' => ['en' => 'Fresh Kettle'], 'published_at' => now()->subDay()]);
    config(['ai.providers.openai.api_key' => 'test-key']);

    $html = ($this->as)()->get(($this->url)('dashboard'))->assertOk()->getContent();

    expect($html)->toContain('data-store-lookup-url=')
        ->toContain(e(__('catalog::opportunity_card.add_and_ad')))
        ->toContain('data-then-ad');
});

it('preselects the brand audience from ?audience= and keeps it with the request', function (): void {
    ($this->as)()->get(($this->url)('requests/brand/create?audience=network'))->assertOk()
        ->assertSee('value="network" class="ui-check mt-px" checked', false)
        ->assertDontSee('value="exclusive" class="ui-check mt-px" checked', false);

    ($this->as)()->postJson(($this->url)('requests/brand'), ['subject' => 'Megz Home', 'audience' => 'network', 'notes' => 'Logo attached.'])->assertCreated();
    ($this->as)()->postJson(($this->url)('requests/brand'), ['subject' => 'Megz Two', 'audience' => 'everyone'])->assertUnprocessable()->assertJsonValidationErrors('audience');
});
