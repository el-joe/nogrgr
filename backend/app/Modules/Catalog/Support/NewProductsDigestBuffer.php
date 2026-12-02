<?php

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Events\ProductOfferedToStores;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * Collects the central products offered to stores since the last digest (decision #181):
 * one small central cache entry, product id => who newly sees it. The digest job pulls it
 * in one go, so publishing 200 products costs 200 tiny cache writes and ONE job — never a
 * job or a row per product per store.
 *
 * @phpstan-type DigestEntry array{all: bool, tenants: list<int>, except: list<int>, full: bool, added_categories: list<int>}
 */
final class NewProductsDigestBuffer
{
    private const KEY = 'catalog:new-products-digest:buffer';

    private const LOCK = 'catalog:new-products-digest:lock';

    private const TTL_SECONDS = 86400;

    /** Products kept per digest; more than this and the digest still says "many". */
    private const MAX_PRODUCTS = 5000;

    public function add(ProductOfferedToStores $event): void
    {
        $this->locked(function () use ($event): void {
            /** @var array<int, DigestEntry> $entries */
            $entries = (array) Cache::get(self::KEY, []);

            if (! isset($entries[$event->productId]) && count($entries) >= self::MAX_PRODUCTS) {
                return;
            }

            $entry = $entries[$event->productId] ?? ['all' => false, 'tenants' => [], 'except' => [], 'full' => false, 'added_categories' => []];
            $except = array_map('intval', $event->exceptTenantIds);

            if ($event->allStores) {
                // "Everyone except" only narrows while every event of the product said so.
                $entry['except'] = $entry['all'] ? array_values(array_intersect($entry['except'], $except)) : $except;
                $entry['all'] = true;
            }

            $entry['tenants'] = array_values(array_unique([...$entry['tenants'], ...array_map('intval', $event->tenantIds)]));

            // A full offer (publish / assignment) wins over "only a category was added".
            if ($event->addedCategoryIds === []) {
                $entry['full'] = true;
            } else {
                $entry['added_categories'] = array_values(array_unique([...$entry['added_categories'], ...array_map('intval', $event->addedCategoryIds)]));
            }

            $entries[$event->productId] = $entry;

            Cache::put(self::KEY, $entries, self::TTL_SECONDS);
        });
    }

    /**
     * Takes everything collected so far and empties the buffer.
     *
     * @return array<int, DigestEntry>
     */
    public function pull(): array
    {
        /** @var array<int, DigestEntry> $entries */
        $entries = $this->locked(static fn (): array => (array) Cache::pull(self::KEY, []));

        return $entries;
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    private function locked(callable $callback): mixed
    {
        try {
            return Cache::lock(self::LOCK, 10)->block(5, $callback);
        } catch (LockTimeoutException) {
            return $callback();
        }
    }
}
