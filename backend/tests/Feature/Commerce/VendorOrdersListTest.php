<?php

use App\Shared\Money\Money;
use Illuminate\Support\Facades\Notification;

require_once __DIR__.'/FulfilmentHelpers.php';

/*
| VEN-020 order queue (Figma 12:15191, BA §3.2): validated filters, the "vendor owes
| platform" column (ORDER_FORMULAS §3: platform_profit − settlements paid, vendor-collected
| orders), the CSV report with settlement figures and the index view data.
*/

beforeEach(function (): void {
    Notification::fake();
    $this->shop = shopSetup();
    shopGateway($this->shop->tenant);
    $this->owner = $this->createVendorOwner($this->shop->tenant);
    // Store-collected (payment source tenant): 2 × $31.90 → vendor share $9.60, owes $54.20.
    $this->order = paidShopOrder($this->shop, shopCustomer($this->shop), [$this->shop->catalog->id => 2], 'order-key-list', 'tenant');
    $this->url = fn (string $path = '') => $this->tenantUrl($this->shop->tenant, 'admin/sales/orders'.$path);
    $this->actingAsVendor($this->owner, $this->shop->tenant);
});

it('serves the owed-to-platform column formatted from Money', function (): void {
    $row = $this->getJson(($this->url)('/data?draw=1&start=0&length=12'))->assertOk()->json('data.0');

    expect($row['commission'])->toContain('$9.60')
        ->and($row['owed'])->toContain('$54.20')
        ->and($row['value'])->toContain('$63.80');
});

it('validates the list filters', function (string $query, string $field): void {
    $this->getJson(($this->url)('/data?draw=1'.$query))->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'unknown status' => ['&status=lost', 'status'],
    'unknown payment' => ['&payment=maybe', 'payment'],
    'unknown kind' => ['&kind=other', 'kind'],
    'bad date' => ['&from=yesterday', 'from'],
    'to before from' => ['&from=2026-12-10&to=2026-12-01', 'to'],
    'gateway injection' => ['&gateway='.urlencode("x' or 1=1"), 'gateway'],
]);

it('filters by status, payment and placed date', function (): void {
    $count = fn (string $query): int => $this->getJson(($this->url)('/data?draw=1&start=0&length=12'.$query))->assertOk()->json('recordsFiltered');
    $today = now()->toDateString();

    expect($count('&payment=paid'))->toBe(1)
        ->and($count('&payment=refunded'))->toBe(0)
        ->and($count('&from='.$today.'&to='.$today))->toBe(1)
        ->and($count('&from='.now()->addDay()->toDateString()))->toBe(0);
});

it('exports the settlement figures and the owed amount', function (): void {
    $csv = $this->get(($this->url)('/export?payment=paid'))->assertOk()->streamedContent();
    $lines = array_values(array_filter(explode("\n", trim($csv))));

    expect(str_getcsv($lines[0]))->toBe(['order', 'customer', 'status', 'payment', 'gateway', 'total_usd', 'your_share_usd', 'platform_share_usd', 'owed_to_platform_usd', 'placed_at'])
        ->and(array_slice(str_getcsv($lines[1]), 5, 4))->toBe(['63.80', '9.60', '54.20', '54.20']);

    $this->get(($this->url)('/export?status=lost'), ['Accept' => 'application/json'])->assertUnprocessable();
});

it('passes the KPIs with the owed total and the endpoints to the index view', function (): void {
    $this->get(($this->url)())
        ->assertOk()
        ->assertViewHas('stats', fn (array $stats): bool => $stats['orders'] === 1 && $stats['owed'] instanceof Money && $stats['collected'] instanceof Money)
        ->assertViewHas('dataUrl')
        ->assertViewHas('exportUrl', fn (?string $url): bool => str_contains((string) $url, '/sales/orders/export'));
});

it('renders the Figma order queue: KPI art, owed note, queue head and filtered report link', function (): void {
    $this->get(($this->url)())
        ->assertOk()
        ->assertSee('data-art="kpi-orders"', false)
        ->assertSee(__('commerce::vendor_orders.queue'))
        ->assertSee('data-queue-count="vendor-orders"', false)
        ->assertSee('data-export-for="vendor-orders"', false)
        ->assertSee('vnd-owed', false)->assertSee('$54.20')
        ->assertSee('vendor-order-modal', false);
});

it('renders the status pill from OrderStatus tone() and label()', function (): void {
    $row = $this->getJson(($this->url)('/data?draw=1&start=0&length=12'))->assertOk()->json('data.0');

    expect($row['status'])->toContain('data-tone="'.$this->order->status->tone().'"')
        ->and($row['status'])->toContain($this->order->status->label());
});
