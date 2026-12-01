<?php

use App\Modules\Catalog\Enums\StoreProductSource;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Identity\Models\VendorStaff;
use App\Modules\Platform\DTOs\Dashboard\StoreHealthData;
use App\Modules\Platform\Models\Tenant;
use App\Modules\Reporting\DTOs\VendorPerformanceData;
use App\Modules\Reporting\Enums\DashboardPeriod;
use App\Modules\Reporting\Services\VendorDashboardPerformanceService;
use App\Modules\Storefront\Database\Seeders\ThemeCatalogSeeder;
use Illuminate\Support\Str;

require_once __DIR__.'/../../Catalog/Vendor/VendorCatalogHelpers.php';
require_once __DIR__.'/../../Reporting/ReportingHelpers.php';

/*
| B3 Vendor dashboard (Figma 12:11267): hero store health (active products, low stock,
| domain / payment chips, profit), performance top customers / products and profit
| split, product requests card, and the per-widget JSON endpoint (permissions, 404).
*/

function dashboardStaff(Tenant $tenant, array $permissions): VendorStaff
{
    return $tenant->run(function () use ($permissions): VendorStaff {
        $staff = VendorStaff::factory()->create();
        $staff->givePermissionTo(['dashboard.view', ...$permissions]);

        return $staff;
    });
}

beforeEach(function (): void {
    $this->travelTo('2026-11-26 12:00:00');
    $this->seed(ThemeCatalogSeeder::class);
    [$this->tenant, $this->owner] = catalogStore('dpg-'.Str::lower(Str::random(6)));
    $this->url = fn (string $path = '') => $this->tenantUrl($this->tenant, 'admin/dashboard'.$path);
});

it('renders for a new store with empty figures and every widget url', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant)->get(($this->url)())->assertOk()
        ->assertViewHas('health', fn (StoreHealthData $health): bool => $health->activeProducts === 0 && $health->lowStock === 0 && $health->profit === '$0.00')
        ->assertViewHas('performance', fn (VendorPerformanceData $data): bool => $data->topCustomers === [] && $data->topProducts === [] && $data->profit['total_raw'] === 0)
        ->assertViewHas('widgetUrls', fn (array $urls): bool => array_keys($urls) === ['health', 'performance', 'owed', 'opportunities', 'new_in', 'storefront', 'requests']);
});

it('counts active products and own products low on stock', function (): void {
    $central = Product::factory()->create();
    storeProduct($this->tenant, $central->id);
    storeProduct($this->tenant, Product::factory()->create()->id, ['is_active' => false]);
    $own = fn (array $attributes) => $this->tenant->run(fn () => StoreProduct::query()->create(array_merge([
        'source' => StoreProductSource::Own, 'is_active' => true, 'manage_stock' => true, 'imported_at' => now(),
    ], $attributes)));
    $own(['stock' => 2, 'min_stock' => 0]);   // ≤ store threshold 5 → low
    $own(['stock' => 8, 'min_stock' => 10]);  // ≤ its own min stock → low
    $own(['stock' => 30, 'min_stock' => 0]);  // fine
    $own(['stock' => 1, 'manage_stock' => false]); // stock not managed → never low

    $this->actingAsVendor($this->owner, $this->tenant)->get(($this->url)())->assertOk()
        ->assertViewHas('health', fn (StoreHealthData $health): bool => $health->totalProducts === 6 && $health->activeProducts === 5 && $health->lowStock === 2 && ! $health->inventoryHealthy());
});

it('ranks top customers and products and splits the profit of paid orders', function (): void {
    reportFact($this->tenant, ['customer_id' => 1, 'customer_name' => 'Ahmed Ali', 'grand_total' => 10000, 'vendor_profit' => 2000, 'kind' => 'catalog']);
    reportFact($this->tenant, ['customer_id' => 2, 'customer_name' => 'Sara Omar', 'grand_total' => 30000, 'vendor_profit' => 9000, 'kind' => 'own']);
    // Unpaid (COD) and cancelled orders earn no profit yet.
    reportFact($this->tenant, ['customer_id' => 3, 'status' => 'shipped', 'grand_total' => 5000, 'vendor_profit' => 1000, 'paid_at' => null]);
    reportFact($this->tenant, ['customer_id' => 4, 'status' => 'cancelled', 'grand_total' => 5000, 'vendor_profit' => 1000]);

    $data = app(VendorDashboardPerformanceService::class)->summary($this->tenant->id, DashboardPeriod::Days30);

    expect(array_column($data->topCustomers, 'name'))->toBe(['Sara Omar', 'Ahmed Ali', 'Ahmed Ali'])
        ->and($data->topCustomers[0]['spent'])->toBe('$300.00')
        ->and($data->profit)->toBe(['catalog' => '$20.00', 'own' => '$90.00', 'total' => '$110.00', 'total_raw' => 11000]);
});

it('serves each widget as JSON and enforces its permission', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant)->getJson(($this->url)('/widgets/performance?period=7d'))->assertOk()
        ->assertJsonPath('data.widget', 'performance')
        ->assertJsonPath('data.data.period', '7d')
        ->assertJsonPath('data.data.top_customers', []);
    $this->actingAsVendor($this->owner, $this->tenant)->getJson(($this->url)('/widgets/health'))->assertOk()->assertJsonPath('data.data.active_products', 0);
    $this->actingAsVendor($this->owner, $this->tenant)->getJson(($this->url)('/widgets/requests'))->assertOk()->assertJsonPath('data.data.in_progress', 0);
    $this->actingAsVendor($this->owner, $this->tenant)->getJson(($this->url)('/widgets/opportunities'))->assertOk()->assertJsonPath('data.data', []);
    $this->actingAsVendor($this->owner, $this->tenant)->getJson(($this->url)('/widgets/unknown'))->assertNotFound();
    $this->actingAsVendor($this->owner, $this->tenant)->getJson(($this->url)('/widgets/performance?period=2y'))->assertUnprocessable();

    $staff = dashboardStaff($this->tenant, []);
    $this->actingAsVendor($staff, $this->tenant)->getJson(($this->url)('/widgets/health'))->assertOk()->assertJsonPath('data.data.profit', null);
    foreach (['performance', 'owed', 'opportunities', 'new_in', 'storefront', 'requests'] as $widget) {
        $this->actingAsVendor($staff, $this->tenant)->getJson(($this->url)('/widgets/'.$widget))->assertForbidden();
    }
});
