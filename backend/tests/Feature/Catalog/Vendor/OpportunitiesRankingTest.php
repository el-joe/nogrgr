<?php

use App\Modules\Catalog\Enums\CompetitionLevel;
use App\Modules\Catalog\Enums\OpportunityHeat;
use App\Modules\Catalog\Enums\OpportunityTrend;
use App\Modules\Catalog\Enums\StoreProductSource;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Services\Vendor\OpportunityInsightService;
use App\Modules\Commerce\Enums\OrderKind;
use App\Modules\Commerce\Enums\OrderStatus;
use App\Modules\Commerce\Enums\PaymentStatus;
use App\Modules\Commerce\Models\Order;
use App\Modules\Commerce\Models\OrderItem;
use App\Modules\Identity\Models\VendorStaff;
use App\Modules\Localization\Models\Country;
use App\Shared\Money\Money;
use Illuminate\Support\Str;

require_once __DIR__.'/VendorCatalogHelpers.php';

/*
| B4 Today's chances (BA §3.2, Figma 12:12050): margin ranking (cost < basis only),
| velocity buckets 0–30 / 30–60 days from the store's booked orders, category saturation,
| your cost / suggested price through Commerce\Pricing, and the insight JSON per row.
*/

/**
 * A booked (or other status) store order with one line of a central product.
 */
function opportunityOrder(int $centralId, int $daysAgo, OrderStatus $status = OrderStatus::Delivered): void
{
    $order = Order::query()->create([
        'uuid' => (string) Str::uuid(),
        'number' => 'T'.Str::upper(Str::random(10)),
        'checkout_group' => (string) Str::uuid(),
        'kind' => OrderKind::Catalog,
        'status' => $status,
        'payment_status' => PaymentStatus::Paid,
        'currency' => 'USD',
        'items_grand_total' => 1500,
        'grand_total' => 1500,
        'totals' => [],
        'placed_at' => now()->subDays($daysAgo),
    ]);

    OrderItem::query()->create([
        'order_id' => $order->id, 'line_key' => 'central:'.$centralId.':0', 'store_product_id' => 0,
        'product_source' => StoreProductSource::Central, 'product_id' => $centralId, 'variant_key' => 0, 'name' => 'Line',
        'quantity' => 1, 'cost' => 1000, 'profit_amount' => 500, 'price' => 1500, 'sub_total' => 1500,
        'fixed_shipping' => 0, 'discount' => 0, 'tax' => 0, 'shipping_fee' => 0, 'grand_total' => 1500,
    ]);
}

beforeEach(function (): void {
    $this->travelTo('2026-11-26 12:00:00');
    // Store default markup 20 % (profit_percent_bps 2000).
    [$this->tenant, $this->owner] = catalogStore('opp-'.Str::lower(Str::random(6)));
    $this->url = fn (string $path = '') => $this->tenantUrl($this->tenant, 'admin/catalog'.$path);

    $this->gadgets = Category::factory()->create();
    // Lamp: basis 100, platform cost 40 → margin 60 %. Fan: basis 100 (on sale), cost 75 → 25 %.
    $this->lamp = Product::factory()->create(['name' => ['en' => 'Trending Lamp'], 'base_price' => Money::ofMinor(10000), 'cost_price' => Money::ofMinor(4000)]);
    $this->fan = Product::factory()->create(['name' => ['en' => 'Desk Fan'], 'base_price' => Money::ofMinor(15000), 'sale_price' => Money::ofMinor(10000), 'cost_price' => Money::ofMinor(7500), 'sold_count' => 500]);
    // Sold at or below cost, or without a cost: never an opportunity.
    Product::factory()->create(['name' => ['en' => 'Loss Kettle'], 'base_price' => Money::ofMinor(5000), 'cost_price' => Money::ofMinor(5000)]);
    Product::factory()->create(['name' => ['en' => 'Unknown Cost Mug']]);

    $this->lamp->categories()->attach($this->gadgets->id);
    $this->fan->categories()->attach($this->gadgets->id);
    Product::factory()->count(2)->create()->each(fn (Product $peer) => $peer->categories()->attach($this->gadgets->id));
    approveCatalogFor($this->tenant);
});

it('ranks only products sold above cost, by margin', function (): void {
    $names = $this->tenant->run(fn () => app(OpportunityInsightService::class)->ranked()->get()->map(fn (Product $product): string => (string) $product->name)->all());

    expect($names)->toBe(['Trending Lamp', 'Desk Fan']);
});

it('builds velocity, saturation, prices and score for each card', function (): void {
    $insight = $this->tenant->run(function () {
        // Lamp: 0–30 days → 5 booked orders (+1 cancelled, +1 awaiting payment, ignored); 30–60 days → 2; older → ignored.
        foreach ([1, 3, 10, 20, 29] as $days) {
            opportunityOrder($this->lamp->id, $days);
        }
        opportunityOrder($this->lamp->id, 2, OrderStatus::Cancelled);
        opportunityOrder($this->lamp->id, 2, OrderStatus::PendingPayment);
        opportunityOrder($this->lamp->id, 31);
        opportunityOrder($this->lamp->id, 59);
        opportunityOrder($this->lamp->id, 70);

        return app(OpportunityInsightService::class)->insights([$this->lamp->fresh('categories')])[$this->lamp->id];
    });

    expect($insight->recentOrders)->toBe(5)
        ->and($insight->priorOrders)->toBe(2)
        ->and($insight->trend)->toBe(OpportunityTrend::Rising)
        ->and($insight->heat)->toBe(OpportunityHeat::Hot)
        // 3 other offered products share the primary category → medium competition.
        ->and($insight->categoryPeers)->toBe(3)
        ->and($insight->competition)->toBe(CompetitionLevel::Medium)
        ->and($insight->marginPercent)->toBe(60.0)
        ->and($insight->belowMarket)->toBe(['low' => 51, 'high' => 69])
        // Your cost 100.00, store markup 20 % → suggested 120.00, profit 20.00 (16.7 %).
        ->and($insight->yourCost->minor)->toBe(10000)
        ->and($insight->suggestedPrice->minor)->toBe(12000)
        ->and($insight->estimatedProfit->minor)->toBe(2000)
        ->and($insight->estimatedProfitPercent)->toBe(16.7)
        // 0.5 × 60 + 0.3 × 100 + 0.2 × 55 = 71
        ->and($insight->score)->toBe(71)
        ->and($insight->markets)->toHaveCount(2)
        ->and($insight->isAdded())->toBeFalse();
});

it('serves the insight with every row and marks added products', function (): void {
    storeProduct($this->tenant, $this->fan->id);

    $rows = $this->actingAsVendor($this->owner, $this->tenant)
        ->getJson(($this->url)('/opportunities/data?draw=1&start=0&length=12'))->assertOk()->json('data');

    expect(array_column($rows, 'id'))->toBe([$this->lamp->id, $this->fan->id])
        ->and($rows[0]['insight']['score'])->toBeInt()
        ->and($rows[0]['insight']['competition']['value'])->toBe('medium')
        ->and($rows[0]['insight']['your_cost_minor'])->toBe(10000)
        ->and($rows[0]['insight']['added'])->toBeFalse()
        ->and($rows[1]['insight']['added'])->toBeTrue()
        ->and($rows[1]['insight']['store_product_id'])->toBeInt();
});

it('filters today\'s chances by one of the store\'s selling countries on the server', function (): void {
    $countries = $this->tenant->selling_country_ids;
    $ae = (int) end($countries);
    $other = Country::factory()->create();

    $rows = $this->actingAsVendor($this->owner, $this->tenant)
        ->getJson(($this->url)("/opportunities/data?draw=1&start=0&length=1&country={$ae}"))->assertOk();

    // Every central product sells in every store country (#115): all chances stay, paged on
    // the server, and each card leads its markets with the chosen country.
    expect($rows->json('recordsFiltered'))->toBe(2)
        ->and($rows->json('data'))->toHaveCount(1)
        ->and($rows->json('data.0.insight.markets.0.id'))->toBe($ae);

    $this->actingAsVendor($this->owner, $this->tenant)
        ->getJson(($this->url)("/opportunities/data?draw=1&country={$other->id}"))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('country');

    $this->actingAsVendor($this->owner, $this->tenant)
        ->getJson(($this->url)('/opportunities/data?draw=1&country=abc'))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('country');
});

it('keeps today\'s chances behind catalog.products.view', function (): void {
    $staff = $this->tenant->run(function () {
        $staff = VendorStaff::factory()->create();
        $staff->givePermissionTo(['dashboard.view']);

        return $staff;
    });

    $this->actingAsVendor($staff, $this->tenant)->getJson(($this->url)('/opportunities/data?draw=1'))->assertForbidden();
});
