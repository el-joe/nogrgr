<?php

namespace App\Modules\Catalog\Services\Vendor;

use App\Modules\Catalog\DTOs\Vendor\StoreCategoryRow;
use App\Modules\Catalog\Enums\RecordStatus;
use App\Modules\Catalog\Enums\StoreProductSource;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\ProductBadge;
use App\Modules\Catalog\Models\StoreCategory;
use App\Modules\Catalog\Models\StoreProduct;
use App\Modules\Catalog\Repositories\Contracts\StoreBadgeRepositoryContract;
use App\Modules\Catalog\Repositories\Contracts\StoreCategoryRepositoryContract;
use App\Modules\Catalog\Repositories\Contracts\StoreProductRepositoryContract;
use App\Modules\Catalog\Services\CategoryService;
use App\Modules\Catalog\Support\StoreCategoryRef;
use Closure;

/**
 * Read side of the store taxonomy (decision #74) for the vendor pages and the storefront.
 *
 * Placement of a store product:
 *   central categories = `category_ids` when set, else the central product's categories;
 *   store categories   = `store_category_ids`;
 *   badges             = `badge_ids` when set, else the central product's badges.
 * A category lists its products in the store's order (`store_category_positions`), then
 * the global product sort. Central categories show when they hold a store product or the
 * store has a setting for them; store-own categories always show.
 */
class StoreTaxonomyReader
{
    /** @var array{rows: array<int, array{id: int, source: string, central_product_id: int|null, category_ids: array<array-key, mixed>|null, store_category_ids: array<array-key, mixed>|null, badge_ids: array<array-key, mixed>|null}>, categories: array<int, list<int>>, badges: array<int, list<int>>}|null */
    private ?array $snapshot = null;

    /** Request + store the snapshot was built for (controllers are reused across requests in tests / Octane). */
    private ?string $snapshotRequest = null;

    /** @var (Closure(): (string|null))|null cache key of the snapshot, null = read live (only the storefront sets it) */
    private ?Closure $snapshotKey = null;

    private int $snapshotTtl = 0;

    public function __construct(
        private readonly StoreProductRepositoryContract $products,
        private readonly StoreCategoryRepositoryContract $categories,
        private readonly StoreBadgeRepositoryContract $badgePositions,
        private readonly CategoryService $central,
    ) {}

    /** @var list<StoreCategoryRow>|null every category row of the snapshot's request */
    private ?array $categoryRows = null;

    /** @var array<string, array<int, int>>|null category ref => product positions, one query per request */
    private ?array $positions = null;

    /** @var array<int, array<int, int>>|null badge id => product positions, one query per request */
    private ?array $badgeOrder = null;

    /** @var array<int, array{category: Category, depth: int, path: string}>|null */
    private ?array $centralFlat = null;

    /** @var array<int, array{admin: list<int>, store: list<int>}>|null badge id => members, one pass over the snapshot */
    private ?array $badgeMembers = null;

    /** @var array<int, array{own_badges: list<int>|null, central_badges: list<int>, categories: list<int>, store_categories: list<int>}>|null */
    private ?array $placement = null;

    /**
     * Storefront only: the snapshot (store product placement + the central category and badge
     * maps) is read from the plain cache under the key `$key` returns (null = live). The vendor
     * pages never call this, and after a write (flush) the request reads live again.
     *
     * @param  Closure(): (string|null)  $key
     */
    public function cacheSnapshot(Closure $key, int $ttl): void
    {
        $this->snapshotKey = $key;
        $this->snapshotTtl = $ttl;
    }

    public function flush(): void
    {
        $this->snapshotKey = null;
        $this->badgeMembers = null;
        $this->placement = null;
        $this->centralFlat = null;
        $this->badgeOrder = null;
        $this->snapshot = null;
        $this->categoryRows = null;
        $this->positions = null;
        $this->badgeOrder = null;
    }

    /**
     * Every category of the store, merged and sorted (visible and hidden).
     *
     * @return list<StoreCategoryRow>
     */
    public function categories(bool $visibleOnly = false): array
    {
        $this->snapshot();
        $rows = $this->categoryRows ??= $this->buildCategories();

        return $visibleOnly ? array_values(array_filter($rows, static fn (StoreCategoryRow $row): bool => $row->visible)) : $rows;
    }

    /**
     * @return list<StoreCategoryRow>
     */
    private function buildCategories(): array
    {
        $members = $this->memberships();
        $settings = $this->categories->centralSettings();
        $rows = [];

        foreach ($this->centralCategories() as $id => $node) {
            $category = $node['category'];
            $ref = StoreCategoryRef::central($id);

            if ($category->status !== RecordStatus::Active || (! isset($members[$ref->key()]) && ! isset($settings[$id]))) {
                continue;
            }

            $setting = $settings[$id] ?? null;
            $rows[] = new StoreCategoryRow(
                ref: $ref,
                name: (string) $category->name,
                path: $node['path'],
                imageUrl: $category->thumbnailUrl(),
                visible: ! ($setting !== null && $setting->is_hidden),
                featured: false,
                sortOrder: $setting?->sort_order,
                productIds: $this->ordered($ref, $members[$ref->key()] ?? []),
                central: $category,
            );
        }

        $own = $this->categories->allOrdered()->keyBy('id');

        foreach ($own as $category) {
            /** @var StoreCategory $category */
            $ref = StoreCategoryRef::store($category->id);
            $rows[] = new StoreCategoryRow(
                ref: $ref,
                name: (string) $category->name,
                path: $this->ownPath($category, $own->all()),
                imageUrl: $category->imageUrl(),
                visible: $category->is_active,
                featured: $category->is_featured,
                sortOrder: $category->sort_order,
                productIds: $this->ordered($ref, $members[$ref->key()] ?? []),
                own: $category,
            );
        }

        usort($rows, static fn (StoreCategoryRow $a, StoreCategoryRow $b): int => [$a->sortOrder ?? PHP_INT_MAX, $a->isOwn() ? 1 : 0, $a->path] <=> [$b->sortOrder ?? PHP_INT_MAX, $b->isOwn() ? 1 : 0, $b->path]);

        return $rows;
    }

    public function find(StoreCategoryRef $ref): ?StoreCategoryRow
    {
        foreach ($this->categories() as $row) {
            if ($row->ref->key() === $ref->key()) {
                return $row;
            }
        }

        if ($ref->isCentral()) {
            $node = $this->centralCategories()[$ref->id] ?? null;

            if ($node !== null && $node['category']->status === RecordStatus::Active) {
                return new StoreCategoryRow($ref, (string) $node['category']->name, $node['path'], $node['category']->thumbnailUrl(), true, false, null, [], central: $node['category']);
            }
        }

        return null;
    }

    /**
     * Effective central category ids of a store product.
     *
     * @return list<int>
     */
    public function centralCategoryIds(StoreProduct $product): array
    {
        if ($product->category_ids !== null) {
            return array_values(array_map('intval', $product->category_ids));
        }

        return $product->source === StoreProductSource::Central ? ($this->snapshot()['categories'][(int) $product->central_product_id] ?? []) : [];
    }

    /**
     * Effective badge ids of a store product.
     *
     * @return list<int>
     */
    public function badgeIds(StoreProduct $product): array
    {
        if ($product->badge_ids !== null) {
            return array_values(array_map('intval', $product->badge_ids));
        }

        return $product->source === StoreProductSource::Central ? ($this->snapshot()['badges'][(int) $product->central_product_id] ?? []) : [];
    }

    /**
     * The platform's badge ids of a store product (what it inherits while `badge_ids` is null).
     *
     * @return list<int>
     */
    public function centralBadgeIds(StoreProduct $product): array
    {
        return $product->source === StoreProductSource::Central ? ($this->snapshot()['badges'][(int) $product->central_product_id] ?? []) : [];
    }

    /**
     * Products the platform put on the badge that the store hides in its storefront
     * (QA-DEC-005): the store owns their placement (`badge_ids`) and left this badge out.
     *
     * @return list<int>
     */
    public function badgeHidden(ProductBadge $badge): array
    {
        $hidden = [];

        foreach ($this->placement() as $id => $row) {
            if ($row['own_badges'] !== null
                && in_array($badge->id, $row['central_badges'], true)
                && ! in_array($badge->id, $row['own_badges'], true)) {
                $hidden[] = $id;
            }
        }

        return $hidden;
    }

    /**
     * Products on a badge: "admin" = inherited from the platform's badge list (read-only,
     * platform order), "store" = placed by the store (store order).
     *
     * @return array{admin: list<int>, store: list<int>}
     */
    public function badgeMembers(ProductBadge $badge): array
    {
        // Every badge's members in one pass (snapshot order); a storefront home asks for several badges.
        if ($this->badgeMembers === null) {
            $members = [];

            foreach ($this->placement() as $id => $row) {
                $side = $row['own_badges'] === null ? 'admin' : 'store';

                foreach (array_unique($row['own_badges'] ?? $row['central_badges']) as $badgeId) {
                    $members[$badgeId][$side][] = $id;
                }
            }

            $this->badgeMembers = $members;
        }

        $this->badgeOrder ??= $this->badgePositions->allPositions();
        $positions = $this->badgeOrder[(int) $badge->id] ?? [];
        $members = $this->badgeMembers[(int) $badge->id] ?? [];

        return ['admin' => $members['admin'] ?? [], 'store' => $this->sortByPositions($members['store'] ?? [], $positions)];
    }

    /**
     * badge id => number of store products on it.
     *
     * @return array<int, int>
     */
    public function badgeCounts(): array
    {
        $counts = [];

        foreach ($this->placement() as $row) {
            foreach ($row['own_badges'] ?? $row['central_badges'] as $badgeId) {
                $counts[$badgeId] = ($counts[$badgeId] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /**
     * Store products in a category, in category order.
     *
     * @return list<int>
     */
    public function productIds(StoreCategoryRef $ref): array
    {
        return $this->ordered($ref, $this->memberships()[$ref->key()] ?? []);
    }

    /**
     * category ref key => store product ids (global product order).
     *
     * @return array<string, list<int>>
     */
    private function memberships(): array
    {
        $members = [];

        foreach ($this->placement() as $productId => $row) {
            foreach ($row['categories'] as $id) {
                $members[StoreCategoryRef::central($id)->key()][] = $productId;
            }

            foreach ($row['store_categories'] as $id) {
                $members[StoreCategoryRef::store($id)->key()][] = $productId;
            }
        }

        return $members;
    }

    /**
     * Placement of every snapshot row as plain arrays (badges, central and store categories),
     * read from the models once per request: the category tree, badge lists and counts loop over
     * every store product several times, and Eloquent attribute casts dominated those loops.
     *
     * @return array<int, array{own_badges: list<int>|null, central_badges: list<int>, categories: list<int>, store_categories: list<int>}>
     */
    private function placement(): array
    {
        $snapshot = $this->snapshot();

        if ($this->placement !== null) {
            return $this->placement;
        }

        $placement = [];

        foreach ($snapshot['rows'] as $id => $row) {
            $central = $row['source'] === StoreProductSource::Central->value ? (int) $row['central_product_id'] : null;

            $placement[$id] = [
                'own_badges' => $row['badge_ids'] !== null ? array_values(array_map('intval', $row['badge_ids'])) : null,
                'central_badges' => $central !== null ? ($snapshot['badges'][$central] ?? []) : [],
                'categories' => $row['category_ids'] !== null ? array_values(array_map('intval', $row['category_ids'])) : ($central !== null ? ($snapshot['categories'][$central] ?? []) : []),
                'store_categories' => array_map('intval', $row['store_category_ids'] ?? []),
            ];
        }

        return $this->placement = $placement;
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function ordered(StoreCategoryRef $ref, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $this->snapshot();
        $this->positions ??= $this->categories->allPositions();

        return $this->sortByPositions($ids, $this->positions[$ref->key()] ?? []);
    }

    /**
     * Positioned ids first (by position), the others keep their order.
     *
     * @param  list<int>  $ids
     * @param  array<int, int>  $positions
     * @return list<int>
     */
    private function sortByPositions(array $ids, array $positions): array
    {
        $index = array_flip($ids);
        usort($ids, static fn (int $a, int $b): int => [$positions[$a] ?? PHP_INT_MAX, $index[$a]] <=> [$positions[$b] ?? PHP_INT_MAX, $index[$b]]);

        return $ids;
    }

    /**
     * @param  array<int, StoreCategory>  $all
     */
    private function ownPath(StoreCategory $category, array $all): string
    {
        $names = [(string) $category->name];
        $seen = [$category->id];
        $parentId = $category->parent_id;

        while ($parentId !== null && isset($all[$parentId]) && ! in_array($parentId, $seen, true)) {
            $seen[] = $parentId;
            array_unshift($names, (string) $all[$parentId]->name);
            $parentId = $all[$parentId]->parent_id;
        }

        return implode(' › ', $names);
    }

    /**
     * Central categories flattened (no product counts: the vendor pages count store products
     * themselves), once per snapshot.
     *
     * @return array<int, array{category: Category, depth: int, path: string}>
     */
    private function centralCategories(): array
    {
        $this->snapshot();

        return $this->centralFlat ??= $this->central->flatten(false);
    }

    /**
     * @return array{rows: array<int, StoreProduct>, categories: array<int, list<int>>, badges: array<int, list<int>>}
     */
    private function snapshot(): array
    {
        // One snapshot per request AND store: the reader is scoped, and a console loop over stores keeps one request.
        $request = spl_object_id(app('request')).':'.(tenancy()->initialized ? tenant()?->getTenantKey() : 'central');

        if ($this->snapshot !== null && $this->snapshotRequest === $request) {
            return $this->snapshot;
        }

        $this->snapshotRequest = $request;
        $this->categoryRows = null;
        $this->positions = null;
        $this->badgeOrder = null;
        $this->centralFlat = null;
        $this->badgeMembers = null;
        $this->placement = null;

        $load = function (): array {
            // Plain rows, not models: every storefront page reads the placement of every store product.
            $rows = $this->products->placementData();
            $centralIds = [];

            foreach ($rows as $row) {
                if ($row['source'] === StoreProductSource::Central->value && $row['central_product_id'] !== null) {
                    $centralIds[] = $row['central_product_id'];
                }
            }

            return [
                'rows' => $rows,
                'categories' => $this->products->centralCategoryMap($centralIds),
                'badges' => $this->products->centralBadgeMap($centralIds),
            ];
        };
        $key = $this->snapshotKey !== null ? ($this->snapshotKey)() : null;

        return $this->snapshot = $key === null ? $load() : app('cache')->store()->remember($key, $this->snapshotTtl, $load);
    }
}
