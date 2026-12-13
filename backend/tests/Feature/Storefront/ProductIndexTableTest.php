<?php

use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Services\Vendor\StoreCatalogReader;
use App\Modules\Storefront\DTOs\Catalog\ListingQuery;
use App\Modules\Storefront\Enums\ListingKind;
use App\Modules\Storefront\Enums\ListingSort;
use App\Modules\Storefront\Jobs\ReindexStoreProducts;
use App\Modules\Storefront\Services\Catalog\ProductIndex;
use App\Modules\Storefront\Services\Catalog\ProductListing;
use App\Modules\Storefront\Services\StorefrontContext;
use App\Modules\Storefront\Support\ProductIndexQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

require_once __DIR__.'/../Commerce/StoreApiHelpers.php';

/*
| Decision #224: the storefront product index is a tenant table written per product by
| ProductIndexer (queued chunks) and only read by requests; flash sales switch at read time.
*/

beforeEach(function (): void {
    Notification::fake();
    $this->shop = shopSetup();
    $this->read = function (callable $callback) {
        return $this->shop->tenant->run(function () use ($callback) {
            app()->forgetScopedInstances();
            app(StorefrontContext::class)->pinCountries($this->shop->sa->id, $this->shop->sa->id);

            return $callback(app(ProductIndex::class));
        });
    };
});

it('writes one row per selling country when a store product is saved, priced like the live product page', function (): void {
    $rows = $this->shop->tenant->run(fn () => DB::table('storefront_product_index')->where('store_product_id', $this->shop->catalog->id)->pluck('country_id')->map(fn ($id) => (int) $id)->sort()->values()->all());

    expect($rows)->toBe(collect([$this->shop->sa->id, $this->shop->ae->id])->sort()->values()->all());

    [$entry, $live] = ($this->read)(function (ProductIndex $index): array {
        $view = app(StoreCatalogReader::class)->view(StoreProduct::query()->findOrFail($this->shop->catalog->id));

        return [$index->entry($this->shop->catalog->id), $index->price($view, $this->shop->sa->id)];
    });

    expect($entry)->not->toBeNull()
        ->and($entry->price)->toBe($live['price'])
        ->and($entry->compare)->toBe($live['compare'])
        ->and($entry->inStock)->toBe($live['in_stock']);
});

it('drops the rows of a product the store deactivates', function (): void {
    $this->shop->tenant->run(fn () => StoreProduct::query()->findOrFail($this->shop->own->id)->forceFill(['is_active' => false])->save());

    expect(($this->read)(fn (ProductIndex $index) => $index->entry($this->shop->own->id)))->toBeNull()
        ->and(($this->read)(fn (ProductIndex $index) => $index->entry($this->shop->catalog->id)))->not->toBeNull();
});

it('switches a flash price off at read time once the sale ended, without a reindex', function (): void {
    $set = fn (string $endsAt) => $this->shop->tenant->run(fn () => DB::table('storefront_product_index')->where('store_product_id', $this->shop->own->id)->update([
        'flash_key' => 'vendor:9', 'flash_percentage' => 10, 'flash_starts_at' => now('UTC')->subHour(), 'flash_ends_at' => $endsAt,
        'flash_price' => 1, 'flash_regular' => 2, 'flash_compare' => 2, 'flash_discount' => 50,
    ]));

    $set(now('UTC')->addHour()->format('Y-m-d H:i:s'));
    $live = ($this->read)(fn (ProductIndex $index) => $index->entry($this->shop->own->id));
    expect($live->price)->toBe(1)->and($live->flash['key'])->toBe('vendor:9');

    $set(now('UTC')->subMinute()->format('Y-m-d H:i:s'));
    $ended = ($this->read)(fn (ProductIndex $index) => $index->entry($this->shop->own->id));
    expect($ended->flash)->toBeNull()->and($ended->price)->not->toBe(1);
});

it('lists, filters and sorts in SQL and shows an empty listing instead of building one', function (): void {
    $prices = ($this->read)(fn () => array_map(fn ($card) => $card->id, app(ProductListing::class)->listing(new ListingQuery(kind: ListingKind::NewIn, sort: ListingSort::PriceAsc))->cards));

    expect($prices)->toHaveCount(2);

    $this->shop->tenant->run(fn () => DB::table('storefront_product_index')->delete());
    $empty = ($this->read)(fn () => app(ProductListing::class)->listing(new ListingQuery(kind: ListingKind::NewIn, sort: ListingSort::PriceAsc)));

    expect($empty->total)->toBe(0)->and($empty->cards)->toBe([]);
});

it('queues changed products in chunks instead of one store-wide job', function (): void {
    Queue::fake();
    config(['queue.default' => 'redis']);

    ProductIndexQueue::dispatch((int) $this->shop->tenant->getTenantKey(), [$this->shop->catalog->id]);

    Queue::assertPushed(ReindexStoreProducts::class, fn (ReindexStoreProducts $job): bool => $job->ids === [$this->shop->catalog->id] && $job->queue === ProductIndexQueue::QUEUE);
});
