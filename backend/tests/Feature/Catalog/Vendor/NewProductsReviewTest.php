<?php

use App\Modules\Catalog\Enums\AssignmentScope;
use App\Modules\Catalog\Events\ProductOfferedToStores;
use App\Modules\Catalog\Jobs\NotifyStoreOfNewProducts;
use App\Modules\Catalog\Jobs\SendNewProductsDigest;
use App\Modules\Catalog\Listeners\NotifyStoresOfOfferedProduct;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductTenantAssignment;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Models\StoreProductRejection;
use App\Modules\Catalog\Notifications\StoreRequestNotification;
use App\Modules\Catalog\Support\NewProductsDigestBuffer;
use App\Modules\Catalog\Support\StoreSellingCategories;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/VendorCatalogHelpers.php';

/*
| Decision #181 — vendor review of new central products: pending is computed (offered,
| in the store's approved categories or assigned, no selection row, no rejection), approve
| = import, reject = one slim tenant row, restore = delete it; one digest notification
| per store however many products were published.
*/

beforeEach(function (): void {
    [$this->tenant, $this->owner] = catalogStore();
    $this->sold = Category::factory()->create();
    $this->soldChild = Category::factory()->create(['parent_id' => $this->sold->id]);
    $this->unsold = Category::factory()->create();
    $this->tenant->forceFill(['selling_category_ids' => [$this->sold->id]])->save();

    $this->inCategory = Product::factory()->create(['name' => ['en' => 'Sold Lamp']]);
    $this->inCategory->categories()->attach($this->sold->id);
    $this->inChild = Product::factory()->create(['name' => ['en' => 'Child Kettle']]);
    $this->inChild->categories()->attach($this->soldChild->id);
    $this->outside = Product::factory()->create(['name' => ['en' => 'Unsold Ring']]);
    $this->outside->categories()->attach($this->unsold->id);
    $this->assigned = Product::factory()->create(['name' => ['en' => 'Assigned Mug'], 'assignment_scope' => AssignmentScope::Selected]);
    $this->assigned->categories()->attach($this->unsold->id);
    ProductTenantAssignment::query()->create(['product_id' => $this->assigned->id, 'tenant_id' => $this->tenant->id]);

    $this->url = fn (string $path = '') => $this->tenantUrl($this->tenant, 'admin/catalog/products'.$path);
    $this->cards = function (string $tab = 'pending'): string {
        $json = $this->actingAsVendor($this->owner, $this->tenant)->getJson(($this->url)("/new/data?tab={$tab}&draw=1&start=0&length=48"))->assertOk()->json();

        return collect($json['data'])->pluck('card')->implode(' ');
    };
});

it('offers only products of the approved categories (with sub-categories) or assigned to the store', function (): void {
    expect(($this->cards)())
        ->toContain('Sold Lamp')->toContain('Child Kettle')->toContain('Assigned Mug')
        ->not->toContain('Unsold Ring');

    $this->actingAsVendor($this->owner, $this->tenant)->postJson(($this->url)('/new/import'), ['ids' => [$this->outside->id]])->assertUnprocessable();
    $this->actingAsVendor($this->owner, $this->tenant)->get(($this->url)("/new/{$this->outside->id}"))->assertNotFound();
    expect($this->tenant->run(fn () => StoreProduct::query()->count()))->toBe(0);
});

it('keeps a product imported earlier from a category the store is not approved for', function (): void {
    $kept = storeProduct($this->tenant, $this->outside->id);

    $this->actingAsVendor($this->owner, $this->tenant)->get(($this->url)('/new'))->assertOk();

    expect($this->tenant->run(fn () => StoreProduct::query()->whereKey($kept->id)->exists()))->toBeTrue();
});

it('writes nothing to the store while products only wait, then approves through the import path', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant)->get(($this->url)('/new'))->assertOk()->assertSee(__('catalog::vendor.new.tabs.pending'));

    expect($this->tenant->run(fn () => StoreProduct::query()->count() + StoreProductRejection::query()->count()))->toBe(0);

    $this->actingAsVendor($this->owner, $this->tenant)->postJson(($this->url)('/new/import'), ['ids' => [$this->inCategory->id]])
        ->assertOk()->assertJsonPath('data.imported', 1)->assertJsonPath('data.pending', 2);

    expect($this->tenant->run(fn () => StoreProduct::query()->pluck('central_product_id')->all()))->toBe([$this->inCategory->id])
        ->and(($this->cards)())->not->toContain('Sold Lamp');
});

it('rejects pending products into the rejected tab and restores them', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant)->postJson(($this->url)('/new/reject'), ['ids' => [$this->inCategory->id, $this->inChild->id]])
        ->assertOk()->assertJsonPath('data.rejected', 2)->assertJsonPath('data.pending', 1);

    expect(($this->cards)())->not->toContain('Sold Lamp')->not->toContain('Child Kettle')->toContain('Assigned Mug')
        ->and(($this->cards)('rejected'))->toContain('Sold Lamp')->toContain('Child Kettle')->not->toContain('Assigned Mug')
        ->and($this->tenant->run(fn () => StoreProduct::query()->count()))->toBe(0);

    // "Add all" never brings a rejected product in.
    $this->actingAsVendor($this->owner, $this->tenant)->postJson(($this->url)('/new/import'), ['all' => 1])->assertOk()->assertJsonPath('data.imported', 1);
    expect($this->tenant->run(fn () => StoreProduct::query()->pluck('central_product_id')->all()))->toBe([$this->assigned->id]);

    $this->actingAsVendor($this->owner, $this->tenant)->postJson(($this->url)('/new/restore'), ['ids' => [$this->inCategory->id]])
        ->assertOk()->assertJsonPath('data.restored', 1)->assertJsonPath('data.pending', 1);

    expect(($this->cards)())->toContain('Sold Lamp')
        ->and(($this->cards)('rejected'))->toContain('Child Kettle')->not->toContain('Sold Lamp');
});

it('refuses to reject what is not pending and guards every action by permission', function (): void {
    $this->actingAsVendor($this->owner, $this->tenant)->postJson(($this->url)('/new/reject'), ['ids' => [$this->outside->id]])->assertUnprocessable();
    $this->actingAsVendor($this->owner, $this->tenant)->postJson(($this->url)('/new/restore'), ['ids' => [$this->inCategory->id]])->assertUnprocessable();
    $this->actingAsVendor($this->owner, $this->tenant)->postJson(($this->url)('/new/reject'), [])->assertUnprocessable()->assertJsonValidationErrors('ids');

    $viewer = catalogStaff($this->tenant, ['catalog.products.view']);
    $this->actingAsVendor($viewer, $this->tenant)->postJson(($this->url)('/new/reject'), ['ids' => [$this->inCategory->id]])->assertForbidden();
    $this->actingAsVendor($viewer, $this->tenant)->postJson(($this->url)('/new/restore'), ['ids' => [$this->inCategory->id]])->assertForbidden();
    $this->actingAsVendor($viewer, $this->tenant)->get(($this->url)('/new'))->assertForbidden();

    expect($this->tenant->run(fn () => StoreProductRejection::query()->count()))->toBe(0);
});

it('buffers every offered product into one digest job and one notification job per affected store', function (): void {
    Queue::fake();
    [$elsewhere] = catalogStore('beta');
    $elsewhere->forceFill(['selling_category_ids' => [$this->unsold->id]])->save();

    $listener = app(NotifyStoresOfOfferedProduct::class);

    foreach ([$this->inCategory, $this->inChild, $this->outside] as $product) {
        $listener->handle(new ProductOfferedToStores($product->id, allStores: true));
    }

    Queue::assertPushed(SendNewProductsDigest::class);

    app()->call([new SendNewProductsDigest, 'handle']);

    Queue::assertPushed(NotifyStoreOfNewProducts::class, 2);
    Queue::assertPushed(NotifyStoreOfNewProducts::class, fn (NotifyStoreOfNewProducts $job): bool => $job->tenantId === $this->tenant->id
        && collect($job->productIds)->sort()->values()->all() === collect([$this->inCategory->id, $this->inChild->id])->sort()->values()->all());
    Queue::assertPushed(NotifyStoreOfNewProducts::class, fn (NotifyStoreOfNewProducts $job): bool => $job->tenantId === $elsewhere->id && $job->productIds === [$this->outside->id]);
    expect(app(NewProductsDigestBuffer::class)->pull())->toBe([]);
});

it('tells the store staff once with the number of products really pending', function (): void {
    Notification::fake();
    storeProduct($this->tenant, $this->inChild->id);

    app()->call([new NotifyStoreOfNewProducts($this->tenant->id, [$this->inCategory->id, $this->inChild->id, $this->outside->id]), 'handle']);

    Notification::assertSentTimes(StoreRequestNotification::class, 1);
    Notification::assertSentTo($this->owner, StoreRequestNotification::class, fn (StoreRequestNotification $notification): bool => $notification->eventName === 'new_products'
        && $notification->parameters['count'] === 1
        && $notification->vendorRoute === 'catalog.products.new');
    expect(__('catalog::requests.notifications.new_products.title'))->not->toBe('catalog::requests.notifications.new_products.title');
});

it('offers a store without approved categories only what is assigned to it and says why (decision #197)', function (): void {
    $this->tenant->forceFill(['selling_category_ids' => null])->save();
    storeProduct($this->tenant, $this->outside->id);

    expect(($this->cards)())->toContain('Assigned Mug')->not->toContain('Sold Lamp')->not->toContain('Child Kettle');
    $this->actingAsVendor($this->owner, $this->tenant)->postJson(($this->url)('/new/import'), ['ids' => [$this->inCategory->id]])->assertUnprocessable();

    $this->actingAsVendor($this->owner, $this->tenant)->get(($this->url)('/new'))->assertOk()
        ->assertSee(__('catalog::vendor.new.no_categories_title'))
        ->assertSee($this->tenantUrl($this->tenant, 'admin/catalog/categories').'#category-change-title', false);

    // A product imported earlier stays in the store untouched (#181 f).
    expect($this->tenant->run(fn () => StoreProduct::query()->where('central_product_id', $this->outside->id)->exists()))->toBeTrue();

    $this->tenant->forceFill(['selling_category_ids' => [$this->sold->id]])->save();
    $this->actingAsVendor($this->owner, $this->tenant)->get(($this->url)('/new'))->assertOk()->assertDontSee(__('catalog::vendor.new.no_categories_title'));
});

it('leaves a store without approved categories out of the digest unless a product is assigned to it', function (): void {
    Queue::fake();
    [$bare] = catalogStore('bare');

    $listener = app(NotifyStoresOfOfferedProduct::class);
    $listener->handle(new ProductOfferedToStores($this->inCategory->id, allStores: true));
    app()->call([new SendNewProductsDigest, 'handle']);

    Queue::assertPushed(NotifyStoreOfNewProducts::class, fn (NotifyStoreOfNewProducts $job): bool => $job->tenantId === $this->tenant->id);
    Queue::assertNotPushed(NotifyStoreOfNewProducts::class, fn (NotifyStoreOfNewProducts $job): bool => $job->tenantId === $bare->id);
});

it('keeps the digest buffer to bare ids for new products open to every store and waits for a quiet window', function (): void {
    Queue::fake();
    $buffer = app(NewProductsDigestBuffer::class);
    $listener = app(NotifyStoresOfOfferedProduct::class);

    foreach ([$this->inCategory, $this->inChild] as $product) {
        $listener->handle(new ProductOfferedToStores($product->id, allStores: true));
    }

    expect(Cache::get('catalog:new-products-digest:buffer'))->toBe([$this->inCategory->id => 1, $this->inChild->id => 1]);

    // Queued while products still arrive: it puts itself back and sends nothing yet.
    (new SendNewProductsDigest)->withFakeQueueInteractions()->handle($buffer, app(StoreSellingCategories::class));
    Queue::assertNotPushed(NotifyStoreOfNewProducts::class);
    expect($buffer->quietSeconds())->not->toBeNull();

    // After the quiet window: one notification job for the store with both products.
    $this->travel(SendNewProductsDigest::QUIET_SECONDS + 1)->seconds();
    (new SendNewProductsDigest)->withFakeQueueInteractions()->handle($buffer, app(StoreSellingCategories::class));
    Queue::assertPushed(NotifyStoreOfNewProducts::class, fn (NotifyStoreOfNewProducts $job): bool => $job->tenantId === $this->tenant->id && count($job->productIds) === 2);
    expect($buffer->pull())->toBe([]);
});
