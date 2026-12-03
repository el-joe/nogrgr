<?php

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Events\ProductOfferedToStores;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * Collects the central products offered to stores since the last digest (decision #181):
 * one small central cache entry, product id => who newly sees it. The digest job pulls it
 * in one go, so publishing 200 products costs 200 tiny cache writes and ONE job — never a
 * job or a row per product per store. The common case (a new product open to every store,
 * e.g. every product a catalog import creates, decision #197) is stored as the bare id
 * (`id => 1`), so a 500-product import stays a few kilobytes. The first / last write times
 * let the digest job wait for a real quiet window (SendNewProductsDigest).
 *
 * @phpstan-type DigestEntry array{all: bool, tenants: list<int>, except: list<int>, full: bool, added_categories: list<int>}
 */
final class NewProductsDigestBuffer
{
    private const KEY = 'catalog:new-products-digest:buffer';

    private const LOCK = 'catalog:new-products-digest:lock';

    private const FIRST_AT = 'catalog:new-products-digest:first-at';

    private const LAST_AT = 'catalog:new-products-digest:last-at';

    /** Compact form of "new for every store" (no exceptions, no category-only offer). */
    private const EVERY_STORE = 1;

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

            $entry = self::expand($entries[$event->productId] ?? null);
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

            $entries[$event->productId] = self::compact($entry);
            $now = now()->getTimestamp();

            Cache::put(self::KEY, $entries, self::TTL_SECONDS);
            Cache::add(self::FIRST_AT, $now, self::TTL_SECONDS);
            Cache::put(self::LAST_AT, $now, self::TTL_SECONDS);
        });
    }

    /**
     * Seconds since the last product was added (null = nothing buffered).
     */
    public function quietSeconds(): ?int
    {
        $last = Cache::get(self::LAST_AT);

        return is_numeric($last) ? max(0, now()->getTimestamp() - (int) $last) : null;
    }

    /**
     * Seconds since the first product of the waiting digest was added (null = none).
     */
    public function waitingSeconds(): ?int
    {
        $first = Cache::get(self::FIRST_AT);

        return is_numeric($first) ? max(0, now()->getTimestamp() - (int) $first) : null;
    }

    /**
     * Takes everything collected so far and empties the buffer.
     *
     * @return array<int, DigestEntry>
     */
    public function pull(): array
    {
        /** @var array<int, DigestEntry> $entries */
        $entries = $this->locked(static function (): array {
            Cache::forget(self::FIRST_AT);
            Cache::forget(self::LAST_AT);

            return (array) Cache::pull(self::KEY, []);
        });

        return array_map(self::expand(...), $entries);
    }

    /**
     * @param  DigestEntry|int|null  $entry
     * @return DigestEntry
     */
    private static function expand(array|int|null $entry): array
    {
        if ($entry === self::EVERY_STORE) {
            return ['all' => true, 'tenants' => [], 'except' => [], 'full' => true, 'added_categories' => []];
        }

        return is_array($entry) ? $entry : ['all' => false, 'tenants' => [], 'except' => [], 'full' => false, 'added_categories' => []];
    }

    /**
     * @param  DigestEntry  $entry
     * @return DigestEntry|int
     */
    private static function compact(array $entry): array|int
    {
        return $entry['all'] && $entry['full'] && $entry['tenants'] === [] && $entry['except'] === [] && $entry['added_categories'] === []
            ? self::EVERY_STORE
            : $entry;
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
