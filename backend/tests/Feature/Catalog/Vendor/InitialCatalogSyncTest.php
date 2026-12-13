<?php

use App\Modules\Catalog\DTOs\Requests\TenantChangeSubmissionData;
use App\Modules\Catalog\Enums\AssignmentScope;
use App\Modules\Catalog\Enums\StoreProductChange;
use App\Modules\Catalog\Enums\TenantChangeType;
use App\Modules\Catalog\Events\Store\StoreProductsChanged;
use App\Modules\Catalog\Jobs\SyncInitialStoreCatalog;
use App\Modules\Catalog\Jobs\SyncStoreSellingCategories;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductTenantAssignment;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Models\StoreProductRejection;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRepositoryContract;
use App\Modules\Catalog\Services\Requests\TenantChangeService;
use App\Modules\Catalog\Services\Vendor\InitialCatalogSyncService;
use App\Modules\Identity\Models\Admin;
use App\Modules\Platform\Events\TenantProvisioned;
use App\Modules\Platform\Models\Tenant;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/VendorCatalogHelpers.php';

/*
| Decision #205 — the catalog that exists when a store opens joins it directly (initial
| sync, same selection rows as Approve); New products lists only what is offered after the
| store's cut-off; the backfill command does the same for existing stores.
*/

beforeEach(function (): void {
    [$this->tenant, $this->owner] = catalogStore();
    $this->sold = Category::factory()->create();
    $this->later = Category::factory()->create();
    $this->tenant->forceFill(['selling_category_ids' => [$this->sold->id]])->save();

    $this->old = Product::factory()->create(['published_at' => now()->subDays(3)]);
    $this->old->categories()->attach($this->sold->id);
    $this->oldOther = Product::factory()->create(['published_at' => now()->subDays(3)]);
    $this->oldOther->categories()->attach($this->later->id);
    $this->draft = Product::factory()->draft()->create();
    $this->draft->categories()->attach($this->sold->id);

    $this->pendingIds = fn (): array => $this->tenant->run(fn (): array => app(StoreProductRepositoryContract::class)
        ->newCentral((int) $this->tenant->id)->pluck('products.id')->map(fn ($id): int => (int) $id)->all());
    $this->storeIds = fn (): array => $this->tenant->run(fn (): array => StoreProduct::query()->orderBy('central_product_id')
        ->pluck('central_product_id')->map(fn ($id): int => (int) $id)->all());
});

it('imports every offered published product as an active selection and sets the cut-off, without notifications', function (): void {
    Notification::fake();
    Event::fake([StoreProductsChanged::class]);

    $result = app(InitialCatalogSyncService::class)->sync($this->tenant);

    expect($result->imported)->toBe(1)
        ->and(($this->storeIds)())->toBe([$this->old->id])
        ->and($this->tenant->run(fn () => StoreProduct::query()->first()->is_active))->toBeTrue()
        ->and($this->tenant->fresh()->catalog_synced_at)->not->toBeNull()
        ->and($this->tenant->fresh()->catalog_sync_category_ids)->toBe([$this->sold->id])
        ->and(($this->pendingIds)())->toBe([]);

    Event::assertDispatchedTimes(StoreProductsChanged::class, 1);
    Notification::assertNothingSent();
});

it('is idempotent and never re-adds a rejected product', function (): void {
    $second = Product::factory()->create(['published_at' => now()->subDay()]);
    $second->categories()->attach($this->sold->id);
    $this->tenant->run(fn () => StoreProductRejection::query()->create(['central_product_id' => $second->id, 'rejected_at' => now()]));

    $sync = app(InitialCatalogSyncService::class);
    $first = $sync->sync($this->tenant);
    $cutoff = $this->tenant->fresh()->catalog_synced_at;
    $again = $sync->sync($this->tenant->fresh());

    expect($first->imported)->toBe(1)
        ->and($again->imported)->toBe(0)
        ->and($again->rejectedKept)->toBe(1)
        ->and(($this->storeIds)())->toBe([$this->old->id])
        ->and($this->tenant->fresh()->catalog_synced_at->equalTo($cutoff))->toBeTrue();
});

it('lists only products published after the cut-off as new', function (): void {
    app(InitialCatalogSyncService::class)->sync($this->tenant);
    $this->travel(1)->minutes();

    $fresh = Product::factory()->create(['published_at' => now()]);
    $fresh->categories()->attach($this->sold->id);
    $this->tenant->refresh();

    expect(($this->pendingIds)())->toBe([$fresh->id]);

    // A removed old product is not "new" again, but can still be added by id.
    $this->tenant->run(fn () => StoreProduct::query()->where('central_product_id', $this->old->id)->delete());
    expect(($this->pendingIds)())->toBe([$fresh->id]);
});

it('syncs the store products both ways when its selling categories change (decision #222)', function (): void {
    $both = Product::factory()->create(['published_at' => now()->subDays(3)]);
    $both->categories()->attach([$this->sold->id, $this->later->id]);
    $assigned = Product::factory()->create(['published_at' => now()->subDays(3), 'assignment_scope' => AssignmentScope::Selected]);
    $assigned->categories()->attach($this->sold->id);
    ProductTenantAssignment::query()->create(['product_id' => $assigned->id, 'tenant_id' => $this->tenant->id]);
    $this->tenant->refresh();
    app(InitialCatalogSyncService::class)->sync($this->tenant);
    $own = $this->tenant->run(fn () => StoreProduct::factory()->create()->id);
    Event::fake([StoreProductsChanged::class]);

    // Swap "sold" for "later" (any writer; the sync queue runs the job inline).
    $this->tenant->refresh()->forceFill(['selling_category_ids' => [$this->later->id]])->save();

    $ids = [$this->oldOther->id, $both->id, $assigned->id];
    sort($ids);
    expect(($this->storeIds)())->toBe([0, ...$ids])
        ->and($this->tenant->run(fn (): bool => StoreProduct::query()->whereKey($own)->exists()))->toBeTrue();
    Event::assertDispatched(StoreProductsChanged::class, fn (StoreProductsChanged $event): bool => $event->change === StoreProductChange::Removed && $event->centralProductIds === [$this->old->id]);
    Event::assertDispatched(StoreProductsChanged::class, fn (StoreProductsChanged $event): bool => $event->change === StoreProductChange::Imported);
});

it('imports the products of categories gained through an approved change request', function (): void {
    app(InitialCatalogSyncService::class)->sync($this->tenant);
    Queue::fake();

    $changes = app(TenantChangeService::class);
    $request = $changes->submit(new TenantChangeSubmissionData(
        tenantId: (int) $this->tenant->id,
        type: TenantChangeType::Categories,
        requestedIds: [$this->sold->id, $this->later->id],
        vendorNote: null,
        submittedBy: null,
    ));
    $changes->approve($request, Admin::factory()->create(), null);

    $job = Queue::pushed(SyncStoreSellingCategories::class)->sole();
    expect($job->categoryIds)->toBe([$this->later->id])->and($job->removedIds)->toBe([]);

    $job->handle(app(InitialCatalogSyncService::class));
    $this->tenant->refresh();

    expect(($this->storeIds)())->toBe([$this->old->id, $this->oldOther->id])
        ->and(($this->pendingIds)())->toBe([]);
});

it('treats a product assigned to the store after the cut-off as new', function (): void {
    app(InitialCatalogSyncService::class)->sync($this->tenant);
    $this->travel(1)->minutes();

    $assigned = Product::factory()->create(['published_at' => now()->subDays(5), 'assignment_scope' => AssignmentScope::Selected]);
    $assigned->categories()->attach($this->later->id);
    ProductTenantAssignment::query()->create(['product_id' => $assigned->id, 'tenant_id' => $this->tenant->id]);
    $this->tenant->refresh();

    expect(($this->pendingIds)())->toBe([$assigned->id]);
});

it('queues the initial sync on the provisioning queue when a store is provisioned', function (): void {
    Queue::fake();

    event(new TenantProvisioned($this->tenant));

    Queue::assertPushedOn('provisioning', SyncInitialStoreCatalog::class, fn (SyncInitialStoreCatalog $job): bool => $job->tenantId === (int) $this->tenant->id);
});

it('backfills existing stores with the products published before they opened', function (): void {
    $this->tenant->forceFill(['created_at' => now()->subDays(2)])->save();
    $after = Product::factory()->create(['published_at' => now()->subDay()]);
    $after->categories()->attach($this->sold->id);

    $this->artisan('catalog:initial-sync', ['tenant' => $this->tenant->slug, '--dry-run' => true])->assertSuccessful();
    expect(($this->storeIds)())->toBe([])->and($this->tenant->fresh()->catalog_synced_at)->toBeNull();

    $this->artisan('catalog:initial-sync', ['--all' => true])->assertSuccessful();

    expect(($this->storeIds)())->toBe([$this->old->id])
        ->and($this->tenant->fresh()->catalog_synced_at->toDateTimeString())->toBe($this->tenant->created_at->toDateTimeString());

    $this->tenant->refresh();
    expect(($this->pendingIds)())->toBe([$after->id]);

    $this->artisan('catalog:initial-sync')->assertExitCode(2);
});

it('shows the vendor an empty New products page after the sync', function (): void {
    app(InitialCatalogSyncService::class)->sync($this->tenant);

    $this->actingAsVendor($this->owner, $this->tenant)
        ->getJson($this->tenantUrl($this->tenant, 'admin/catalog/products/new/data?tab=pending&draw=1&start=0&length=12'))
        ->assertOk()->assertJsonPath('recordsTotal', 0);
});

/*
| Decision #222 amended 2026-12-14 (client report: an added category brought neither its
| sub-categories nor their products): every level below a gained category joins the store,
| a sub-category picked alone brings its own subtree, and the repair command fills selling
| categories whose sync never ran without bringing back what the vendor removed or rejected.
*/
function sellingCategoryTree(): array
{
    $top = Category::factory()->create();
    $child = Category::factory()->create(['parent_id' => $top->id]);
    $grandchild = Category::factory()->create(['parent_id' => $child->id]);
    $sibling = Category::factory()->create(['parent_id' => $top->id]);
    $products = [];

    foreach (['child' => $child, 'grandchild' => $grandchild, 'sibling' => $sibling] as $key => $category) {
        $products[$key] = Product::factory()->create(['published_at' => now()->subDays(3)]);
        $products[$key]->categories()->attach($category->id);
    }

    return [$top, $child, $grandchild, $sibling, $products];
}

it('imports every level below a gained top-level category, products placed only in sub-categories included', function (): void {
    app(InitialCatalogSyncService::class)->sync($this->tenant);
    [$top, , , , $products] = sellingCategoryTree();

    $this->tenant->refresh()->forceFill(['selling_category_ids' => [$this->sold->id, $top->id]])->save();

    $ids = [$this->old->id, $products['child']->id, $products['grandchild']->id, $products['sibling']->id];
    sort($ids);
    expect(($this->storeIds)())->toBe($ids);
});

it('imports the whole subtree of a sub-category picked alone, and nothing of its siblings', function (): void {
    app(InitialCatalogSyncService::class)->sync($this->tenant);
    [, $child, , , $products] = sellingCategoryTree();

    $this->tenant->refresh()->forceFill(['selling_category_ids' => [$this->sold->id, $child->id]])->save();

    $ids = [$this->old->id, $products['child']->id, $products['grandchild']->id];
    sort($ids);
    expect(($this->storeIds)())->toBe($ids);
});

it('syncs a gained category even when the store never had its initial sync', function (): void {
    [$top, , , , $products] = sellingCategoryTree();
    expect($this->tenant->catalog_synced_at)->toBeNull();

    $this->tenant->refresh()->forceFill(['selling_category_ids' => [$this->sold->id, $top->id]])->save();

    expect(($this->storeIds)())->toContain($products['grandchild']->id, $products['sibling']->id);
});

it('queues the selling categories sync on the default queue, not behind long jobs', function (): void {
    app(InitialCatalogSyncService::class)->sync($this->tenant);
    Queue::fake();

    $this->tenant->refresh()->forceFill(['selling_category_ids' => [$this->sold->id, $this->later->id]])->save();

    Queue::assertPushed(SyncStoreSellingCategories::class, fn (SyncStoreSellingCategories $job): bool => $job->connection === null && $job->queue === null);
});

it('repairs selling categories whose products never reached the store, idempotently and without re-adding removed or rejected products', function (): void {
    app(InitialCatalogSyncService::class)->sync($this->tenant);
    [$top, $child, , , $products] = sellingCategoryTree();
    $removed = Product::factory()->create(['published_at' => now()->subDays(3)]);
    $removed->categories()->attach($child->id);
    $rejected = Product::factory()->create(['published_at' => now()->subDays(3)]);
    $rejected->categories()->attach($top->id);
    $this->tenant->run(fn () => StoreProductRejection::query()->create(['central_product_id' => $rejected->id, 'rejected_at' => now()]));
    // The vendor already holds a product of the child category, then removed another one of it.
    storeProduct($this->tenant, $products['child']->id);

    // The gained-category sync never ran (lost job / store without its first sync).
    Tenant::withoutEvents(fn () => $this->tenant->refresh()->forceFill(['selling_category_ids' => [$this->sold->id, $top->id]])->save());

    $this->artisan('catalog:resync-selling-categories', ['--tenant' => [$this->tenant->slug], '--dry-run' => true])->assertSuccessful();
    expect(($this->storeIds)())->toBe([$this->old->id, $products['child']->id]);

    $this->artisan('catalog:resync-selling-categories', ['--tenant' => [(string) $this->tenant->id]])->assertSuccessful();

    $ids = [$this->old->id, $products['child']->id, $products['grandchild']->id, $products['sibling']->id];
    sort($ids);
    expect(($this->storeIds)())->toBe($ids);

    $this->artisan('catalog:resync-selling-categories')->assertSuccessful();
    expect(($this->storeIds)())->toBe($ids);
});
