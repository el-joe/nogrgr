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
            && str_contains($tabs['tenant-changes']['href'], '/requests/tenant-changes')
            && str_contains($tabs['tenant-changes']['data_url'], '/requests/tenant-changes/data'));
});

it('renders the Figma hub list: admin notes column, report link and add request for every kind', function (string $kind): void {
    ($this->as)()->get(($this->url)('/'.$kind))
        ->assertOk()
        ->assertSee(__('catalog::vendor_requests.columns.reply'))
        ->assertSee(__('catalog::vendor_requests.list.title'))
        ->assertSee('/requests/'.$kind.'/export', false)
        ->assertSee('/requests/'.$kind.'/create', false)
        ->assertSee(__('catalog::vendor_requests.new.'.$kind));
})->with(['product', 'manufacturing', 'brand']);

it('hides add request without the manage permission but keeps the report', function (): void {
    $staff = catalogStaff($this->tenant, ['requests.manufacturing.view']);

    $this->actingAsVendor($staff, $this->tenant)->get(($this->url)('/manufacturing'))
        ->assertOk()
        ->assertViewHas('createUrl', fn (?string $url): bool => $url === null)
        ->assertSee('/requests/manufacturing/export', false)
        ->assertDontSee('/requests/manufacturing/create', false);
});

it('renders the manufacturing form with the product picker, reference link and files', function (): void {
    ($this->as)()->get(($this->url)('/manufacturing/create'))
        ->assertOk()
        ->assertSee('data-product-picker', false)
        ->assertSee('/requests/manufacturing/products', false)
        ->assertSee('name="url"', false)
        ->assertSee('name="files[]"', false)
        ->assertSee(__('catalog::vendor_requests.create.back'));
});

it('renders the product request modal form with the target markets check list', function (): void {
    ($this->as)()->get(($this->url)('/product/create'), ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()
        ->assertSee('data-market-picker', false)
        ->assertSee('name="country_ids[]"', false);
});

it('shows the store changes page with its cards and guards it', function (): void {
    TenantChangeRequest::factory()->create(['tenant_id' => $this->tenant->id, 'type' => TenantChangeType::Countries, 'status' => TenantChangeStatus::Approved]);
    TenantChangeRequest::factory()->create(['tenant_id' => $this->tenant->id, 'type' => TenantChangeType::Categories, 'status' => TenantChangeStatus::Pending]);
    TenantChangeRequest::factory()->create(['tenant_id' => $this->other->id, 'type' => TenantChangeType::Countries]);

    ($this->as)()->get(($this->url)('/tenant-changes'))
        ->assertOk()
        ->assertViewIs('catalog::vendor.requests.tenant-changes')
        ->assertViewHas('stats', ['total' => 2, 'pending' => 1, 'approved' => 1])
        ->assertViewHas('dataUrl', fn (string $url): bool => str_contains($url, '/requests/tenant-changes/data'))
        ->assertSee(__('catalog::vendor_requests.changes.title'));

    expect(Router::getRoutes()->getByName('vendor.requests.tenant-changes.index')?->gatherMiddleware())
        ->toContain('permission:requests.tenant-changes.view,vendor');

    $staff = catalogStaff($this->tenant, ['requests.products.view']);
    $this->actingAsVendor($staff, $this->tenant)->get(($this->url)('/tenant-changes'))->assertForbidden();
});

it('sends the store changes rows with their table cells', function (): void {
    TenantChangeRequest::factory()->create(['tenant_id' => $this->tenant->id, 'type' => TenantChangeType::Countries, 'status' => TenantChangeStatus::Pending, 'admin_note' => null]);

    $row = ($this->as)()->getJson(($this->url)('/tenant-changes/data?draw=1&start=0&length=10'))->assertOk()->json('data.0');

    expect($row['status_cell'])->toContain('data-status="pending"')
        ->and($row['note_cell'])->toBe(__('catalog::vendor_requests.changes.no_note'))
        ->and($row['change_cell'])->toContain(TenantChangeType::Countries->label())
        ->and($row['date_cell'])->toContain('<time');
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
