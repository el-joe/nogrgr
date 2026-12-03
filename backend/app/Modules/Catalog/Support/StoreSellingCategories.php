<?php

namespace App\Modules\Catalog\Support;

use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Repositories\Contracts\CategoryRepositoryContract;
use App\Modules\Catalog\Services\StoreCategoryQuota;
use App\Modules\Platform\Models\Tenant;
use WeakMap;

/**
 * The central categories a store is approved to sell in (decision #181):
 * `tenants.selling_category_ids` (top-level categories, changed only through an approved
 * tenant change request) expanded with every sub-category. An empty list means the store
 * is offered NO central products (client rule, decision #197 amending #181 b): only the
 * products explicitly assigned to it still reach it. The storefront menu reads it the same
 * way (CategoryCatalog). A store whose plan grants "All categories" (decision #201) sells in
 * every active top-level category, new ones included, whatever its stored list holds.
 */
final class StoreSellingCategories
{
    /**
     * Per tenant instance: whether its plan grants all categories (a request / job sees one plan).
     *
     * @var WeakMap<Tenant, bool>|null
     */
    private static ?WeakMap $resolved = null;

    /**
     * @var array<int, int|null>|null
     */
    private ?array $parents = null;

    public function __construct(private readonly CategoryRepositoryContract $categories) {}

    /**
     * Approved category ids with all their descendants; [] = none (nothing offered by category).
     *
     * @return list<int>
     */
    public function expandedFor(?Tenant $tenant): array
    {
        return $this->expand(self::approved($tenant));
    }

    /**
     * Top-level ids (e.g. the snapshot taken at the store's catalog cut-off, decision #205)
     * with all their descendants.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function expandIds(array $ids): array
    {
        return $this->expand(array_values(array_filter($ids, static fn (int $id): bool => $id > 0)));
    }

    /**
     * @return list<int>
     */
    public static function approved(?Tenant $tenant): array
    {
        if (! $tenant instanceof Tenant) {
            return [];
        }

        self::$resolved ??= new WeakMap;

        return (self::$resolved[$tenant] ??= app(StoreCategoryQuota::class)->includesAll($tenant))
            ? app(CategoryRepositoryContract::class)->activeTopLevel()->map(static fn (Category $category): int => (int) $category->id)->values()->all()
            : self::stored($tenant);
    }

    /**
     * The approved list as stored on the tenant (selling_category_ids).
     *
     * @return list<int>
     */
    public static function stored(?Tenant $tenant): array
    {
        $ids = array_filter(array_map('intval', (array) ($tenant?->selling_category_ids ?? [])), static fn (int $id): bool => $id > 0);

        return array_values(array_unique($ids));
    }

    /**
     * Whether a store approved for `$approved` (top-level ids, [] = none) sells in at least
     * one of `$categoryIds` (any depth). A store without approved categories sells in none.
     *
     * @param  list<int>  $approved
     * @param  list<int>  $categoryIds
     */
    public function sellsAny(array $approved, array $categoryIds): bool
    {
        if ($approved === []) {
            return false;
        }

        $approved = array_flip($approved);

        foreach ($categoryIds as $id) {
            foreach ($this->chain((int) $id) as $ancestor) {
                if (isset($approved[$ancestor])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function expand(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $wanted = array_flip($ids);
        $expanded = $ids;

        foreach (array_keys($this->parents()) as $id) {
            foreach ($this->chain($id) as $ancestor) {
                if (isset($wanted[$ancestor])) {
                    $expanded[] = $id;

                    break;
                }
            }
        }

        return array_values(array_unique($expanded));
    }

    /**
     * The category and its ancestors, nearest first.
     *
     * @return list<int>
     */
    private function chain(int $id): array
    {
        $parents = $this->parents();
        $chain = [];
        $guard = 0;

        while ($guard++ < 12) {
            $chain[] = $id;
            $parent = $parents[$id] ?? null;

            if ($parent === null) {
                break;
            }

            $id = $parent;
        }

        return $chain;
    }

    /**
     * @return array<int, int|null>
     */
    private function parents(): array
    {
        return $this->parents ??= $this->categories->parentMap();
    }
}
