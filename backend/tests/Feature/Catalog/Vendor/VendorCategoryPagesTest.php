<?php

use App\Modules\Catalog\Enums\TenantChangeStatus;
use App\Modules\Catalog\Enums\TenantChangeType;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\Requests\TenantChangeRequest;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/VendorCatalogHelpers.php';

/*
| VEN-017 categories (Figma 12:14144, inner 12:14465): the inner page with its products and
| the "request category change" path — central categories outside selling_category_ids
| are asked for through a tenant change request (admin approval), never added directly.
*/

beforeEach(function (): void {
    Storage::fake('public');
    $this->electronics = Category::factory()->create(['name' => ['en' => 'Electronics', 'ar' => 'إلكترونيات']]);
    $this->garden = Category::factory()->create(['name' => ['en' => 'Garden', 'ar' => 'حديقة']]);
    [$this->tenant, $this->owner] = catalogStore('cats');
    $this->tenant->update(['selling_category_ids' => [$this->electronics->id]]);
    $this->url = fn (string $path = '') => $this->tenantUrl($this->tenant, 'admin/catalog/categories'.$path);
});

it('renders the inner page with the category products', function (): void {
    $watch = Product::factory()->inCategory($this->electronics)->create(['name' => ['en' => 'Trail Watch', 'ar' => 'ساعة']]);
    storeProduct($this->tenant, $watch->id);

    $this->actingAsVendor($this->owner, $this->tenant)->get(($this->url)("/central-{$this->electronics->id}/products"))
        ->assertOk()
        ->assertSee('Trail Watch');
});

it('passes the change-request block to the index view', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant)->get(($this->url)())
        ->assertOk()
        ->assertViewHas('categoryChange', fn (array $change): bool => $change['current'] === [$this->electronics->id => 'Electronics']
            && array_key_exists($this->garden->id, $change['options'])
            && ! array_key_exists($this->electronics->id, $change['options'])
            && $change['pending'] === null)
        ->assertViewHas('changeRequestUrl', fn (?string $url): bool => str_contains((string) $url, '/categories/change-request'));
});

it('submits a category change request and blocks a second one while pending', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant)->postJson(($this->url)('/change-request'), ['category_ids' => [$this->garden->id], 'reason' => 'We stock garden tools.'])
        ->assertOk()
        ->assertJsonPath('data.pending.add', ['Garden']);

    $request = TenantChangeRequest::query()->where('tenant_id', $this->tenant->id)->sole();
    expect($request->type)->toBe(TenantChangeType::Categories)
        ->and($request->status)->toBe(TenantChangeStatus::Pending)
        ->and($request->requested_ids)->toEqualCanonicalizing([$this->electronics->id, $this->garden->id])
        ->and($request->vendor_note)->toBe('We stock garden tools.')
        ->and($this->tenant->fresh()->selling_category_ids)->toBe([$this->electronics->id]);

    // While pending the options are empty, so any id fails validation.
    $this->actingAsVendor($this->owner, $this->tenant)->postJson(($this->url)('/change-request'), ['category_ids' => [$this->garden->id]])
        ->assertUnprocessable();
});

it('validates the categories and needs catalog.categories.manage', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant)->postJson(($this->url)('/change-request'), ['category_ids' => [$this->electronics->id]])
        ->assertUnprocessable()->assertJsonValidationErrors('category_ids.0');
    $this->actingAsVendor($this->owner, $this->tenant)->postJson(($this->url)('/change-request'), [])
        ->assertUnprocessable()->assertJsonValidationErrors('category_ids');

    $viewer = catalogStaff($this->tenant, ['catalog.categories.view']);
    $this->actingAsVendor($viewer, $this->tenant)->postJson(($this->url)('/change-request'), ['category_ids' => [$this->garden->id]])->assertForbidden();
    $this->actingAsVendor($viewer, $this->tenant)->get(($this->url)())->assertOk()->assertViewHas('changeRequestUrl', null);

    expect(TenantChangeRequest::query()->count())->toBe(0);
});
