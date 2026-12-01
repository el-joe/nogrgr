<?php

use App\Modules\Catalog\DTOs\Requests\RequestReplyData;
use App\Modules\Catalog\Enums\MessageSender;
use App\Modules\Catalog\Enums\TenantChangeStatus;
use App\Modules\Catalog\Enums\TenantChangeType;
use App\Modules\Catalog\Models\Requests\BrandRequest;
use App\Modules\Catalog\Models\Requests\ManufacturingRequest;
use App\Modules\Catalog\Models\Requests\ProductRequest;
use App\Modules\Catalog\Models\Requests\TenantChangeRequest;
use App\Modules\Catalog\Services\Requests\RequestThreadService;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/VendorCatalogHelpers.php';

/*
| VEN-050 requests hub (Figma 12:15910, plan B8): a permission on every vendor.requests.*
| route (the old system had none on manufacturing / brand), the "Admin Notes" column =
| latest platform reply (internal admin_notes never leave the admin panel), meta for the
| mobile cards, "download report" on every kind, the store changes tab + its data, and
| other stores' ids → 404 on every kind.
*/

beforeEach(function (): void {
    Storage::fake('central');
    Notification::fake();
    [$this->tenant, $this->owner] = catalogStore();
    [$this->other] = catalogStore('beta');
    $this->url = fn (string $path = '') => $this->tenantUrl($this->tenant, 'admin/requests'.$path);
    $this->as = fn () => $this->actingAsVendor($this->owner, $this->tenant);
});

it('puts a vendor permission on every requests route', function (): void {
    $routes = collect(Router::getRoutes()->getRoutes())
        ->filter(static fn (Route $route): bool => str_starts_with((string) $route->getName(), 'vendor.requests.'));

    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        $permission = collect($route->gatherMiddleware())->first(static fn (mixed $middleware): bool => is_string($middleware) && (str_starts_with($middleware, 'permission:') || str_contains($middleware, 'PermissionMiddleware:')) && str_ends_with($middleware, ',vendor'));

        expect($permission)->not->toBeNull('route '.$route->getName().' has no vendor permission');
    }
});

it('shows the latest platform reply as admin notes and never the internal notes', function (): void {
    $request = ManufacturingRequest::factory()->create(['tenant_id' => $this->tenant->id, 'product_name' => 'Steel bottle', 'quantity' => 500, 'admin_notes' => 'INTERNAL margin 40%']);
    app(RequestThreadService::class)->post($request, new RequestReplyData(MessageSender::Admin, 'Sara', 'First quote ready.'));
    app(RequestThreadService::class)->post($request, new RequestReplyData(MessageSender::Admin, 'Sara', 'Samples ship Monday.'));

    $row = ($this->as)()->getJson(($this->url)('/manufacturing/data?draw=1&start=0&length=10'))->assertOk()->json('data.0');

    expect($row['reply'])->toBe('Samples ship Monday.')
        ->and($row['meta']['reply'])->toBe('Samples ship Monday.')
        ->and($row['meta']['quantity'])->toBe(500)
        ->and($row['meta']['reference'])->toBe($request->reference())
        ->and($row['meta']['show_url'])->toContain('/requests/manufacturing/'.$request->id)
        ->and(json_encode($row))->not->toContain('INTERNAL');
});

it('downloads a report for every kind, limited to the store', function (string $kind, string $factory, string $field): void {
    $factory::factory()->create(['tenant_id' => $this->tenant->id, $field => 'Own '.$kind]);
    $factory::factory()->create(['tenant_id' => $this->other->id, $field => 'Foreign '.$kind]);

    $csv = ($this->as)()->get(($this->url)('/'.$kind.'/export'))->assertOk()->streamedContent();

    expect($csv)->toContain('Own '.$kind)->not->toContain('Foreign '.$kind)->toContain(__('catalog::vendor_requests.export.reply'));
})->with([
    'product' => ['product', ProductRequest::class, 'title'],
    'manufacturing' => ['manufacturing', ManufacturingRequest::class, 'product_name'],
    'brand' => ['brand', BrandRequest::class, 'brand_name'],
]);

it('passes the endpoints and the store changes tab to the index view', function (): void {
    TenantChangeRequest::factory()->create(['tenant_id' => $this->tenant->id, 'type' => TenantChangeType::Categories, 'status' => TenantChangeStatus::Pending]);

    ($this->as)()->get(($this->url)('/brand'))
        ->assertOk()
        ->assertViewHas('exportUrl', fn (string $url): bool => str_contains($url, '/requests/brand/export'))
        ->assertViewHas('createUrl', fn (?string $url): bool => str_contains((string) $url, '/requests/brand/create'))
        ->assertViewHas('tabs', fn (array $tabs): bool => $tabs['tenant-changes']['count'] === 1
            && str_contains($tabs['tenant-changes']['data_url'], '/requests/tenant-changes/data'));
});

it('lists the store changes of the store only and guards them', function (): void {
    TenantChangeRequest::factory()->create(['tenant_id' => $this->tenant->id, 'type' => TenantChangeType::Countries, 'status' => TenantChangeStatus::Rejected, 'admin_note' => 'Shipping not ready.']);
    TenantChangeRequest::factory()->create(['tenant_id' => $this->other->id, 'type' => TenantChangeType::Countries]);

    $json = ($this->as)()->getJson(($this->url)('/tenant-changes/data?draw=1&start=0&length=10'))->assertOk()->json();
    expect($json['recordsFiltered'])->toBe(1)
        ->and($json['data'][0]['status'])->toBe('rejected')
        ->and($json['data'][0]['admin_note'])->toBe('Shipping not ready.');

    ($this->as)()->getJson(($this->url)('/tenant-changes/data?draw=1&status=nope'))->assertUnprocessable();

    $staff = catalogStaff($this->tenant, ['requests.products.view']);
    $this->actingAsVendor($staff, $this->tenant)->getJson(($this->url)('/tenant-changes/data?draw=1'))->assertForbidden();
});

it('answers 404 for another store\'s request of every kind', function (string $kind, string $factory): void {
    $foreign = $factory::factory()->create(['tenant_id' => $this->other->id]);

    ($this->as)()->get(($this->url)("/{$kind}/{$foreign->id}"))->assertNotFound();
    ($this->as)()->getJson(($this->url)("/{$kind}/{$foreign->id}/messages"))->assertNotFound();
    ($this->as)()->postJson(($this->url)("/{$kind}/{$foreign->id}/reply"), ['body' => 'Hello'])->assertNotFound();

    if ($kind === 'manufacturing') {
        ($this->as)()->postJson(($this->url)("/{$kind}/{$foreign->id}/cancel"))->assertNotFound();
    }

    if ($kind === 'brand') {
        ($this->as)()->deleteJson(($this->url)("/{$kind}/{$foreign->id}"))->assertNotFound();
    }

    expect($factory::withoutTenantScope()->whereKey($foreign->id)->exists())->toBeTrue();
})->with([
    'product' => ['product', ProductRequest::class],
    'manufacturing' => ['manufacturing', ManufacturingRequest::class],
    'brand' => ['brand', BrandRequest::class],
]);
