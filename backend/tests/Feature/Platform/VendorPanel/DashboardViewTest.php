<?php

use App\Modules\Catalog\Models\Product;
use App\Modules\Storefront\Database\Seeders\ThemeCatalogSeeder;
use Illuminate\Support\Str;

require_once __DIR__.'/../../Catalog/Vendor/VendorCatalogHelpers.php';

/*
| B3 dashboard views (Figma 12:11267 / 12:18171): hero store health copy + chips, the
| "Complete your store now" CTA, the phone header title, opportunity cards with their
| insight, Build your brand / Order a product cards and the permission gates of each.
*/

beforeEach(function (): void {
    $this->seed(ThemeCatalogSeeder::class);
    [$this->tenant, $this->owner] = catalogStore('dvw-'.Str::lower(Str::random(6)));
    $this->hot = Product::factory()->create(['name' => ['en' => 'Hot Blender'], 'sold_count' => 40, 'published_at' => now()->subDays(3)]);
    $this->get = fn ($staff = null) => $this->actingAsVendor($staff ?? $this->owner, $this->tenant)->get($this->tenantUrl($this->tenant, 'admin/dashboard'));
});

it('renders the hero health copy, the store power chips and the phone header title', function (): void {
    ($this->get)()->assertOk()
        ->assertSee(__('platform::dashboard_home.hero.title'))
        ->assertSee(__('platform::dashboard_home.hero.chips.domain'))
        ->assertSee(__('platform::dashboard_home.hero.chips.inventory'))
        ->assertSee(__('platform::dashboard_home.hero.chips.profit'))
        ->assertSee(__('platform::dashboard_home.hero.complete_now'))
        ->assertSee('data-mobile-head', false)
        ->assertSee('data-health-chip="bottom"', false);
});

it('renders opportunity cards with their insight and the add & create ad flow', function (): void {
    $html = ($this->get)()->assertOk()->getContent();

    expect($html)->toContain('Hot Blender')
        ->toContain('data-opportunity="'.$this->hot->id.'"')
        ->toContain(__('catalog::vendor.opportunities.insight.score'))
        ->toContain(__('catalog::vendor.opportunities.insight.best_markets'))
        ->toContain(__('catalog::opportunity_card.markup'))
        ->toContain('data-dashboard-import')
        ->toContain('data-widget-url=');
});

it('shows the trending and flash sale options only for products already in the store', function (): void {
    $added = storeProduct($this->tenant, $this->hot->id);

    ($this->get)()->assertOk()
        ->assertSee(vendor_route('catalog.products.featured', ['product' => $added->id]), false)
        ->assertSee(__('catalog::opportunity_card.add_trending'));
});

it('shows Build your brand and Order a product only with their permissions', function (): void {
    ($this->get)()->assertOk()
        ->assertSee(__('platform::dashboard_home.brand.cta'))
        ->assertSee(__('platform::dashboard_home.order.cta'))
        ->assertSee('data-brand-option="network"', false);

    $staff = catalogStaff($this->tenant, ['dashboard.view']);

    ($this->get)($staff)->assertOk()
        ->assertDontSee(__('platform::dashboard_home.brand.cta'))
        ->assertDontSee(__('platform::dashboard_home.order.cta'))
        ->assertDontSee('data-performance', false);
});

it('renders the performance period links, loading error state and top lists', function (): void {
    ($this->get)()->assertOk()
        ->assertSee('data-period-link', false)
        ->assertSee('data-performance-error', false)
        ->assertSee(__('platform::dashboard_home.top.customers'))
        ->assertSee(__('platform::dashboard_home.top.empty_products'));
});

it('renders in arabic', function (): void {
    app()->setLocale('ar');

    $this->actingAsVendor($this->owner, $this->tenant)->get($this->tenantUrl($this->tenant, 'admin/dashboard?lang=ar'))->assertOk()
        ->assertSee(__('platform::dashboard_home.hero.complete_now', [], 'ar'));
});
