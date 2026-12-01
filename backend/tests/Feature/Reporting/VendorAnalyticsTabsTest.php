<?php

use App\Modules\Identity\Models\VendorStaff;
use App\Modules\Reporting\DTOs\ReportFilterData;
use App\Modules\Reporting\Enums\VendorAnalyticsTab;
use App\Modules\Reporting\Services\VendorAnalytics\ClvAnalytics;
use App\Modules\Reporting\Services\VendorAnalytics\OrdersAnalytics;
use App\Modules\Reporting\Services\VendorAnalyticsService;
use App\Modules\Reporting\Support\StatusBreakdown;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

require_once __DIR__.'/ReportingHelpers.php';

/*
| B4 Vendor › Analytics (Figma 12:16223 / 12:16815): orders vs paid orders chart, status
| table with footer, CLV "what to watch", the JSON summary endpoint with the period preset,
| and the 60 s per-store summary cache.
*/

beforeEach(function (): void {
    $this->travelTo('2026-11-26 12:00:00');
    $this->tenant = $this->createTenant('abt-'.Str::lower(Str::random(6)));
    $this->url = fn (string $path) => $this->tenantUrl($this->tenant, 'admin/'.$path);

    // Customer 1: two paid orders (100 + 60) · customer 2: one unpaid shipped order (50) ·
    // one cancelled (booked out) · another store's order (never counted).
    reportFact($this->tenant, ['customer_id' => 1, 'grand_total' => 10000, 'placed_at' => now()->subDays(3), 'paid_at' => now()->subDays(3)]);
    reportFact($this->tenant, ['customer_id' => 1, 'grand_total' => 6000, 'placed_at' => now()->subDays(3), 'paid_at' => now()->subDays(3)]);
    reportFact($this->tenant, ['customer_id' => 2, 'customer_name' => 'Sara Omar', 'status' => 'shipped', 'payment_status' => 'cod', 'grand_total' => 5000, 'placed_at' => now()->subDay(), 'paid_at' => null]);
    reportFact($this->tenant, ['customer_id' => 3, 'status' => 'cancelled', 'grand_total' => 3000, 'placed_at' => now()->subDay(), 'paid_at' => null]);
    reportFact(reportTenant('Other Store'), ['grand_total' => 99900, 'placed_at' => now()->subDay()]);
});

it('computes status shares largest first and drops empty statuses', function (): void {
    $breakdown = StatusBreakdown::of(['delivered' => 2, 'shipped' => 1, 'cancelled' => 1, 'refunded' => 0]);

    expect($breakdown['total'])->toBe(4)
        ->and(array_column($breakdown['rows'], 'key'))->toBe(['delivered', 'shipped', 'cancelled'])
        ->and(array_column($breakdown['rows'], 'percent'))->toBe([50.0, 25.0, 25.0])
        ->and($breakdown['rows'][2]['tone'])->toBe('danger')
        ->and(StatusBreakdown::of([])['rows'])->toBe([]);
});

it('adds orders vs paid orders and the status table to the orders tab', function (): void {
    $summary = app(OrdersAnalytics::class)->summary(new ReportFilterData(tenantId: $this->tenant->id));
    $chart = collect($summary->charts)->firstWhere('id', 'orders_vs_paid');

    expect(array_sum($chart['series'][0]['data']))->toBe(3)
        ->and(array_sum($chart['series'][1]['data']))->toBe(2)
        ->and($summary->breakdown['total'])->toBe(4)
        ->and(array_column($summary->breakdown['rows'], 'count'))->toBe([2, 1, 1])
        ->and($summary->breakdown['footer'])->toContain('4');
});

it('lists what to watch on the CLV tab', function (): void {
    $insights = collect(app(ClvAnalytics::class)->summary(new ReportFilterData(tenantId: $this->tenant->id))->insights)->keyBy('key');

    expect($insights['top_customer']['value'])->toBe('Ahmed Ali')
        ->and($insights['top_spend']['value'])->toBe('$160.00')
        // 160 of 210 lifetime spend; 1 of 2 buyers ordered twice.
        ->and($insights['top_spend']['detail'])->toContain('76.2')
        ->and($insights['repeat_rate']['value'])->toContain('50');
});

it('serves the tab summary as JSON for a period preset', function (): void {
    $this->actingAsVendor($this->createVendorOwner($this->tenant, ['email' => 'own-'.Str::lower(Str::random(6)).'@megz.test']), $this->tenant);

    $this->getJson(($this->url)('analytics/orders/summary?period=7d'))->assertOk()
        ->assertJsonPath('data.period.from', '2026-11-20')
        ->assertJsonPath('data.period.to', '2026-11-26')
        ->assertJsonPath('data.period.preset', '7d')
        ->assertJsonPath('data.summary.kpis.0.raw', 21000)
        ->assertJsonPath('data.summary.breakdown.total', 4);

    $this->getJson(($this->url)('analytics/clv/summary'))->assertOk()->assertJsonCount(3, 'data.summary.insights');
    $this->getJson(($this->url)('analytics/returns/summary'))->assertNotFound();
    $this->getJson(($this->url)('analytics/orders/summary?period=5y'))->assertUnprocessable();
});

it('forbids the summary without analytics.view', function (): void {
    $staff = $this->tenant->run(function () {
        $staff = VendorStaff::factory()->create();
        $staff->givePermissionTo(['dashboard.view', 'orders.view']);

        return $staff;
    });
    $this->actingAsVendor($staff, $this->tenant);

    $this->getJson(($this->url)('analytics/orders/summary'))->assertForbidden();
});

it('caches a tab summary for 60 seconds per store', function (): void {
    $filters = new ReportFilterData(tenantId: $this->tenant->id);
    $service = app(VendorAnalyticsService::class);

    expect($service->summary(VendorAnalyticsTab::Orders, $filters)->kpis[0]['raw'])->toBe(21000)
        ->and(Cache::has(VendorAnalyticsService::summaryKey(VendorAnalyticsTab::Orders, $filters)))->toBeTrue();

    reportFact($this->tenant, ['grand_total' => 1000, 'placed_at' => now()->subDay()]);
    expect($service->summary(VendorAnalyticsTab::Orders, $filters)->kpis[0]['raw'])->toBe(21000);

    $this->travel(61)->seconds();
    expect($service->summary(VendorAnalyticsTab::Orders, $filters)->kpis[0]['raw'])->toBe(22000);
});
