<?php

namespace App\Modules\Catalog\Jobs;

use App\Modules\Catalog\Enums\AssignmentScope;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Support\NewProductsDigestBuffer;
use App\Modules\Catalog\Support\StoreSellingCategories;
use App\Modules\Platform\Enums\TenantStatus;
use App\Modules\Platform\Models\Tenant;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * The one digest job of the new products review (decision #181). It takes every product
 * offered since the last run and resolves the affected stores from CENTRAL data only
 * (assignment scope, explicit assignments, the stores' approved selling categories) — no
 * tenant database is opened here. Each affected store then gets one NotifyStoreOfNewProducts
 * job (one per store, whatever the number of products).
 *
 * Unique until it starts: while one is waiting, further publishes only add to the buffer.
 * Quiet window: it sends only once nothing was added for QUIET_SECONDS; while products keep
 * coming (a catalog import creating hundreds over several minutes, decision #197) it puts a
 * fresh copy back for the rest of the window instead, so the whole import still ends in one
 * notification per store — capped at MAX_WAIT_SECONDS so a never-ending stream still goes
 * out. Runs on the short `redis` connection (`notifications` queue): central reads only.
 */
class SendNewProductsDigest implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /** Quiet window before the digest goes out (debounce of bulk publishes). */
    public const QUIET_SECONDS = 120;

    /** Longest a digest waits for the quiet window (then it goes out anyway). */
    public const MAX_WAIT_SECONDS = 3600;

    public int $timeout = 60;

    public int $tries = 3;

    public int $uniqueFor = 900;

    public function __construct()
    {
        $this->onQueue('notifications');
    }

    public function handle(NewProductsDigestBuffer $buffer, StoreSellingCategories $selling): void
    {
        $quiet = $buffer->quietSeconds();
        // Only a real queued run waits (a sync / direct run would loop on itself).
        $queued = $this->job !== null && $this->job->getConnectionName() !== 'sync';

        if ($queued && $quiet !== null && $quiet < self::QUIET_SECONDS && ($buffer->waitingSeconds() ?? 0) < self::MAX_WAIT_SECONDS) {
            // Still receiving products: wait for the rest of the window (a new job, so the
            // attempts of this one are not used up).
            self::dispatch()->delay(now()->addSeconds(self::QUIET_SECONDS - $quiet));

            return;
        }

        $entries = $buffer->pull();

        if ($entries === []) {
            return;
        }

        $connection = (new Product)->getConnection();
        $products = Product::query()->published()->whereKey(array_keys($entries))->get(['id', 'assignment_scope'])->keyBy('id');

        if ($products->isEmpty()) {
            return;
        }

        $categories = [];
        $assigned = [];

        foreach ($connection->table('category_product')->whereIn('product_id', $products->keys()->all())->get(['product_id', 'category_id']) as $row) {
            $categories[(int) $row->product_id][] = (int) $row->category_id;
        }

        foreach ($connection->table('product_tenant_assignments')->whereIn('product_id', $products->keys()->all())->get(['product_id', 'tenant_id']) as $row) {
            $assigned[(int) $row->tenant_id][(int) $row->product_id] = true;
        }

        Tenant::query()
            ->where('status', TenantStatus::Active)
            ->chunkById(500, function ($tenants) use ($entries, $products, $categories, $assigned, $selling): void {
                foreach ($tenants as $tenant) {
                    /** @var Tenant $tenant */
                    $tenantId = (int) $tenant->getTenantKey();
                    $approved = StoreSellingCategories::approved($tenant);
                    $productIds = [];

                    foreach ($products as $product) {
                        /** @var Product $product */
                        $entry = $entries[$product->id];
                        $targeted = ($entry['all'] && ! in_array($tenantId, $entry['except'], true)) || in_array($tenantId, $entry['tenants'], true);

                        if (! $targeted) {
                            continue;
                        }

                        if (isset($assigned[$tenantId][$product->id])) {
                            $productIds[] = $product->id;

                            continue;
                        }

                        if ($product->assignment_scope !== AssignmentScope::All) {
                            continue;
                        }

                        $all = $categories[$product->id] ?? [];
                        $added = $entry['full'] ? [] : $entry['added_categories'];

                        if ($added === []) {
                            $reached = $selling->sellsAny($approved, $all);
                        } else {
                            // Only a category was added: new for stores that sell it and sold none of the others.
                            $reached = $approved !== []
                                && $selling->sellsAny($approved, $added)
                                && ! $selling->sellsAny($approved, array_values(array_diff($all, $added)));
                        }

                        if ($reached) {
                            $productIds[] = $product->id;
                        }
                    }

                    if ($productIds !== []) {
                        NotifyStoreOfNewProducts::dispatch($tenantId, $productIds);
                    }
                }
            });
    }
}
